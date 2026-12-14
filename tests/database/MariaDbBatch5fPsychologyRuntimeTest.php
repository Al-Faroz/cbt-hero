<?php

use App\Services\PsychologyAnswerService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * @internal
 */
final class MariaDbBatch5fPsychologyRuntimeTest extends CIUnitTestCase
{
    public function testLikertAndMostLeastResponsesAreValidatedAndScoredByRole(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect('tests');
        // Keep committed fixture data for the multi-transaction end-to-end lifecycle.

        try {
            $suffix = bin2hex(random_bytes(6));
            $db->table('kegiatan')->insert([
                'nama' => 'Batch 5F Runtime ' . $suffix,
                'jenis' => 'PSIKOLOGIS',
                'tahun_pelajaran' => '2026/2027',
                'semester' => 'GANJIL',
                'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();

            $db->table('psych_instrument')->insert([
                'kegiatan_id' => $kegiatanId,
                'nama' => 'Psychology Runtime ' . $suffix,
                'status' => 'DRAFT',
                'scoring_model' => 'MATRIX',
            ]);
            $instrumentId = (int) $db->insertID();

            $db->table('psych_dimension')->insert([
                'psych_instrument_id' => $instrumentId,
                'code' => 'DIM_' . strtoupper(substr($suffix, 0, 6)),
                'name' => 'Dimension Runtime',
            ]);
            $dimensionId = (int) $db->insertID();

            $db->table('psych_item')->insert([
                'psych_instrument_id' => $instrumentId,
                'stable_key' => 'MOST_' . $suffix,
            ]);
            $mostItemId = (int) $db->insertID();
            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $mostItemId,
                'revision_no' => 1,
                'item_type' => 'MOST_LEAST',
                'content_html' => '<p>Pilih pernyataan.</p>',
            ]);
            $mostRevisionId = (int) $db->insertID();

            $db->table('psych_option')->insertBatch([
                ['psych_item_revision_id' => $mostRevisionId, 'option_key' => 'A', 'content_html' => 'Pernyataan A', 'sort_order' => 1],
                ['psych_item_revision_id' => $mostRevisionId, 'option_key' => 'B', 'content_html' => 'Pernyataan B', 'sort_order' => 2],
                ['psych_item_revision_id' => $mostRevisionId, 'option_key' => 'C', 'content_html' => 'Pernyataan C', 'sort_order' => 3],
            ]);
            $optionRows = $db->table('psych_option')->where('psych_item_revision_id', $mostRevisionId)->get()->getResultArray();
            $optionIds = array_column($optionRows, 'id', 'option_key');
            $db->table('psych_scoring_matrix')->insertBatch([
                ['psych_item_revision_id' => $mostRevisionId, 'psych_option_id' => $optionIds['A'], 'psych_dimension_id' => $dimensionId, 'response_role' => 'MOST', 'points' => 2.0],
                ['psych_item_revision_id' => $mostRevisionId, 'psych_option_id' => $optionIds['A'], 'psych_dimension_id' => $dimensionId, 'response_role' => 'LEAST', 'points' => -1.0],
                ['psych_item_revision_id' => $mostRevisionId, 'psych_option_id' => $optionIds['B'], 'psych_dimension_id' => $dimensionId, 'response_role' => 'MOST', 'points' => 1.0],
                ['psych_item_revision_id' => $mostRevisionId, 'psych_option_id' => $optionIds['B'], 'psych_dimension_id' => $dimensionId, 'response_role' => 'LEAST', 'points' => 0.5],
                ['psych_item_revision_id' => $mostRevisionId, 'psych_option_id' => $optionIds['C'], 'psych_dimension_id' => $dimensionId, 'response_role' => 'MOST', 'points' => 0.0],
                ['psych_item_revision_id' => $mostRevisionId, 'psych_option_id' => $optionIds['C'], 'psych_dimension_id' => $dimensionId, 'response_role' => 'LEAST', 'points' => 2.0],
            ]);

            $service = new PsychologyAnswerService();
            $mostItem = [
                'psych_item_revision_id' => $mostRevisionId,
                'metadata_json' => json_encode(['response_mode' => 'MOST_LEAST', 'scoring_model' => 'MATRIX']),
            ];
            $valid = $service->validate($db, $mostItem, ['most' => 'A', 'least' => 'B']);
            $this->assertTrue($valid['ok']);
            $this->assertSame(['most' => 'A', 'least' => 'B'], $valid['payload']);
            $this->assertEquals(2.5, $valid['auto_score']);

            $matrixContract = new ReflectionMethod(PsychologyAnswerService::class, 'matrixContractIsScorable');
            $this->assertTrue($matrixContract->invoke($service, $db, $mostItem));
            $db->table('psych_scoring_matrix')
                ->where('psych_item_revision_id', $mostRevisionId)
                ->where('psych_option_id', $optionIds['A'])
                ->where('response_role', 'MOST')
                ->update(['points' => -0.5]);
            $this->assertFalse($matrixContract->invoke($service, $db, $mostItem));
            $db->table('psych_scoring_matrix')
                ->where('psych_item_revision_id', $mostRevisionId)
                ->where('psych_option_id', $optionIds['A'])
                ->where('response_role', 'MOST')
                ->update(['points' => 2.0]);

            $snapshotService = new \App\Services\PsychologyScoringService();
            $snapshotMethod = new ReflectionMethod(\App\Services\PsychologyScoringService::class, 'scoreMostLeastSnapshot');
            $snapshotMethod->setAccessible(true);
            $snapshotRow = [
                'item_id' => $mostItemId,
                'psych_item_revision_id' => $mostRevisionId,
                'reverse_scoring' => 0,
            ];
            $snapshot = $snapshotMethod->invoke($snapshotService, $db, $snapshotRow, ['most' => 'A', 'least' => 'B'], 2.5);
            $this->assertEquals(2.5, $snapshot[0]);

            $db->table('psych_scoring_matrix')
                ->where('psych_item_revision_id', $mostRevisionId)
                ->where('psych_option_id', $optionIds['A'])
                ->where('response_role', 'MOST')
                ->update(['points' => -0.5]);
            try {
                $snapshotMethod->invoke($snapshotService, $db, $snapshotRow, ['most' => 'A', 'least' => 'B'], 2.5);
                $this->fail('Negative points on MOST must be rejected by Result Snapshot scoring.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Invalid MOST_LEAST scoring matrix', $exception->getMessage());
            } finally {
                $db->table('psych_scoring_matrix')
                    ->where('psych_item_revision_id', $mostRevisionId)
                    ->where('psych_option_id', $optionIds['A'])
                    ->where('response_role', 'MOST')
                    ->update(['points' => 2.0]);
            }

            $sameOption = $service->validate($db, $mostItem, ['most' => 'A', 'least' => 'A']);
            $this->assertFalse($sameOption['ok']);

            $unknownOption = $service->validate($db, $mostItem, ['most' => 'A', 'least' => 'UNKNOWN']);
            $this->assertFalse($unknownOption['ok']);

            $partial = $service->validate($db, $mostItem, ['most' => 'A', 'least' => null]);
            $this->assertTrue($partial['ok']);
            $this->assertSame('AUTO_ZERO', $partial['scoring_state']);
            $this->assertSame(0.0, $partial['auto_score']);

            $db->table('psych_item')->insert([
                'psych_instrument_id' => $instrumentId,
                'stable_key' => 'LIKERT_' . $suffix,
            ]);
            $likertItemId = (int) $db->insertID();
            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $likertItemId,
                'revision_no' => 1,
                'item_type' => 'LIKERT',
                'content_html' => '<p>Saya menyelesaikan tugas tepat waktu.</p>',
            ]);
            $likertRevisionId = (int) $db->insertID();
            $db->table('psych_option')->insert([
                'psych_item_revision_id' => $likertRevisionId,
                'option_key' => 'SETUJU',
                'content_html' => 'Setuju',
                'sort_order' => 1,
            ]);
            $likertOptionId = (int) $db->insertID();
            $db->table('psych_scoring_matrix')->insert([
                'psych_item_revision_id' => $likertRevisionId,
                'psych_option_id' => $likertOptionId,
                'psych_dimension_id' => $dimensionId,
                'response_role' => 'SELECT',
                'points' => 3.0,
            ]);
            $likert = $service->validate($db, [
                'psych_item_revision_id' => $likertRevisionId,
                'metadata_json' => json_encode(['response_mode' => 'LIKERT', 'scoring_model' => 'MATRIX']),
            ], ['selected' => 'SETUJU']);
            $this->assertTrue($likert['ok']);
            $this->assertEquals(3.0, $likert['auto_score']);

            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId,
                'version_no' => 1,
                'version_label' => 'v1',
                'status' => 'READY',
                'scoring_model' => 'MATRIX',
                'fingerprint' => str_repeat('b', 64),
            ]);
            $versionId = (int) $db->insertID();
            $db->table('psych_version_dimension')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_dimension_id' => $dimensionId,
                'sort_order' => 1,
            ]);

            $db->table('rombel')->insert([
                'tingkat' => 7,
                'kode_rombel' => 'T' . strtoupper(substr($suffix, 0, 5)),
                'display_name' => 'Test ' . $suffix,
            ]);
            $rombelId = (int) $db->insertID();
            $db->table('peserta')->insert([
                'nisn' => 'N' . strtoupper(substr($suffix, 0, 10)),
                'nama' => 'Peserta ' . $suffix,
                'jenis_kelamin' => 'L',
                'rombel_id' => $rombelId,
            ]);
            $pesertaId = (int) $db->insertID();
            $db->table('peserta_kegiatan')->insert([
                'kegiatan_id' => $kegiatanId,
                'peserta_id' => $pesertaId,
                'nisn_snapshot' => 'N' . strtoupper(substr($suffix, 0, 10)),
                'nama_snapshot' => 'Peserta ' . $suffix,
                'jenis_kelamin_snapshot' => 'L',
                'rombel_snapshot' => 'Test ' . $suffix,
            ]);
            $pesertaKegiatanId = (int) $db->insertID();
            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId,
                'psych_instrument_id' => $instrumentId,
                'psych_instrument_version_id' => $versionId,
                'mulai_at' => '2026-12-12 08:00:00',
                'batas_mulai_at' => '2026-12-12 09:00:00',
                'durasi_seconds' => 3600,
            ]);
            $jadwalId = (int) $db->insertID();
            $db->table('prepared_assignment')->insert([
                'generated_for_jadwal_id' => $jadwalId,
                'psych_instrument_version_id' => $versionId,
                'peserta_kegiatan_id' => $pesertaKegiatanId,
                'source_version' => 'psych-v1',
                'fingerprint' => str_repeat('b', 64),
                'status' => 'READY',
            ]);
            $assignmentId = (int) $db->insertID();
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $assignmentId,
                'sequence_no' => 1,
                'psych_item_id' => $mostItemId,
                'psych_item_revision_id' => $mostRevisionId,
                'metadata_json' => json_encode([
                    'domain' => 'PSYCHOLOGY',
                    'section_type' => 'OBJECTIVE',
                    'response_mode' => 'MOST_LEAST',
                    'scoring_model' => 'MATRIX',
                    'max_point' => 3,
                    'dimension_map' => [['psych_dimension_id' => $dimensionId, 'weight_percent' => 100]],
                ]),
            ]);
            $assignmentItemId = (int) $db->insertID();
            $db->table('attempt')->insert([
                'peserta_id' => $pesertaId,
                'peserta_kegiatan_id' => $pesertaKegiatanId,
                'jadwal_id' => $jadwalId,
                'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $assignmentId,
                'start_at' => '2026-12-12 08:00:00',
                'deadline_at' => '2026-12-12 09:00:00',
                'duration_seconds_snapshot' => 3600,
                'nama_snapshot' => 'Peserta ' . $suffix,
                'rombel_snapshot' => 'Test ' . $suffix,
            ]);
            $attemptId = (int) $db->insertID();
            $db->table('attempt_response')->insert([
                'attempt_id' => $attemptId,
                'prepared_assignment_item_id' => $assignmentItemId,
                'answer_payload' => json_encode(['most' => 'A', 'least' => 'B']),
                'auto_score' => 2.5,
                'effective_score' => 2.5,
                'scoring_state' => 'AUTO',
            ]);

            $attempt = ['id' => $attemptId, 'prepared_assignment_id' => $assignmentId];
            $snapshot = (new \App\Services\PsychologyScoringService())->snapshot($db, $attempt);
            $this->assertSame('COMPLETE', $snapshot['scoring_status']);
            $this->assertEquals(2.5, $snapshot['final_score']);
            $this->assertEquals(2.5, $snapshot['dimensions'][0]['raw_score']);

            $db->table('psych_instrument_version')->where('id', $versionId)->update(['scoring_model' => 'MANUAL']);
            $db->table('attempt_response')->where('attempt_id', $attemptId)->update([
                'effective_score' => null,
                'manual_score' => null,
                'scoring_state' => 'PENDING_MANUAL',
            ]);
            $pendingSnapshot = (new \App\Services\PsychologyScoringService())->snapshot($db, $attempt);
            $this->assertSame('IN_PROCESS', $pendingSnapshot['scoring_status']);
            $this->assertNull($pendingSnapshot['final_score']);

            $db->table('attempt_response')->where('attempt_id', $attemptId)->update([
                'effective_score' => 1.5,
                'manual_score' => 1.5,
                'scoring_state' => 'MANUAL',
            ]);
            $manualSnapshot = (new \App\Services\PsychologyScoringService())->snapshot($db, $attempt);
            $this->assertSame('COMPLETE', $manualSnapshot['scoring_status']);
            $this->assertEquals(1.5, $manualSnapshot['final_score']);
            $this->assertEquals(1.5, $manualSnapshot['dimensions'][0]['raw_score']);

            $db->table('psych_instrument_version')->where('id', $versionId)->update([
                'status' => 'READY',
                'locked_at' => null,
                'scoring_model' => 'MATRIX',
            ]);
            $db->table('peserta')->where('id', $pesertaId)->update([
                'username' => 'psych_' . $suffix,
                'password_hash' => password_hash('ci-test-password', PASSWORD_DEFAULT),
                'credential_status' => 'READY',
            ]);
            $db->table('peserta_kegiatan')->where('id', $pesertaKegiatanId)->update([
                'nomor_peserta' => 'PSY-' . strtoupper(substr($suffix, 0, 8)),
            ]);
            $db->table('psych_section')->insert([
                'psych_instrument_version_id' => $versionId,
                'section_key' => 'MOST_LEAST',
                'name' => 'Forced Choice',
                'section_type' => 'OBJECTIVE',
                'response_mode' => 'MOST_LEAST',
                'sort_order' => 1,
            ]);
            $sectionId = (int) $db->insertID();
            $db->table('psych_version_item')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_section_id' => $sectionId,
                'psych_item_id' => $mostItemId,
                'psych_item_revision_id' => $mostRevisionId,
                'sequence_no' => 1,
                'max_point' => 3,
            ]);
            $versionItemId = (int) $db->insertID();
            $db->table('psych_version_item_dimension')->insert([
                'psych_version_item_id' => $versionItemId,
                'psych_dimension_id' => $dimensionId,
                'weight_percent' => 100,
            ]);
            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId,
                'psych_instrument_id' => $instrumentId,
                'psych_instrument_version_id' => $versionId,
                'mulai_at' => '2026-12-12 10:00:00',
                'batas_mulai_at' => '2026-12-12 11:00:00',
                'durasi_seconds' => 3600,
            ]);
            $preparationJadwalId = (int) $db->insertID();
            // Schedule time/access must be final before Preparation fingerprints it.
            $now = time();
            $db->table('jadwal')->where('id', $preparationJadwalId)->update([
                'mulai_at' => date('Y-m-d H:i:s', $now - 60),
                'batas_mulai_at' => date('Y-m-d H:i:s', $now + 3600),
                'access_state' => 'BUKA',
            ]);
            $preparation = (new \App\Services\PsychologyPreparationService())->prepare(
                $preparationJadwalId,
                ['scope' => 'ALL', 'force_rebuild' => false],
                'prep-' . $suffix,
                []
            );
            $this->assertTrue($preparation['ok']);
            $this->assertSame(1, $preparation['data']['ready']);
            $this->assertTrue($preparation['data']['assignments_ready']);
            $readyAssignment = (new \App\Services\PsychologyPreparationService())
                ->readyAssignmentForStart($preparationJadwalId, $pesertaKegiatanId);
            $this->assertNotNull($readyAssignment);
            $this->assertSame($versionId, (int) $readyAssignment['psych_instrument_version_id']);
            $preparedItem = $db->table('prepared_assignment_item')
                ->where('prepared_assignment_id', (int) $readyAssignment['id'])->get()->getRowArray();
            $preparedMetadata = json_decode((string) $preparedItem['metadata_json'], true);
            $this->assertSame('MOST_LEAST', $preparedMetadata['runtime_question_type']);
            $this->assertSame($versionId, (int) $readyAssignment['psych_instrument_version_id']);

            $clientUuid = 'psych-client-' . substr($suffix, 0, 8);

            // Exercise the real participant START path instead of inserting an
            // Attempt directly. This proves the immutable Psychology Preparation
            // assignment is the one consumed by the shared Attempt lifecycle.
            $started = (new \App\Services\AttemptStartService())->start(
                $pesertaId,
                $preparationJadwalId,
                ['agreement' => true, 'client_uuid' => $clientUuid, 'token' => ''],
                'psych-start-' . $suffix
            );
            $this->assertTrue($started['ok'], $started['message'] ?? 'Psychology START failed.');
            $runtimeAttemptId = (int) $started['data']['attempt_id'];
            $generation = (int) $started['data']['client_generation'];

            $bootstrap = (new \App\Services\AttemptBootstrapService())->bootstrap(
                $pesertaId,
                $runtimeAttemptId,
                $clientUuid,
                $generation
            );
            $this->assertTrue($bootstrap['ok']);
            $this->assertSame(1, $bootstrap['data']['package']['item_count']);
            $this->assertSame('MOST_LEAST', $bootstrap['data']['package']['items'][0]['question_type']);
            $this->assertCount(3, $bootstrap['data']['package']['items'][0]['options']);

            // Answer Sync must persist the exact MOST_LEAST payload and ACK it.
            $sync = (new \App\Services\AnswerSyncService())->sync(
                $pesertaId,
                $runtimeAttemptId,
                [
                    'base_server_revision' => 0,
                    'mutations' => [[
                        'mutation_id' => 'psych-sync-' . $suffix,
                        'item_id' => (int) $preparedItem['id'],
                        'client_revision' => 1,
                        'is_flagged' => false,
                        'answer_payload' => ['most' => 'A', 'least' => 'B'],
                        'answered_at_client' => date(DATE_ATOM),
                        'client_elapsed_ms' => 1200,
                    ]],
                ],
                $clientUuid,
                $generation
            );
            $this->assertTrue($sync['ok'], json_encode($sync, JSON_UNESCAPED_UNICODE));
            $this->assertTrue($sync['data']['acks'][0]['accepted']);
            $this->assertSame(1, (int) $sync['data']['server_sync_revision']);
            $storedResponse = $db->table('attempt_response')
                ->where('attempt_id', $runtimeAttemptId)
                ->where('prepared_assignment_item_id', (int) $preparedItem['id'])
                ->get()->getRowArray();
            $this->assertSame(
                ['most' => 'A', 'least' => 'B'],
                json_decode((string) $storedResponse['answer_payload'], true)
            );

            // Participant completion must not expose Psychology scores.
            $finished = (new \App\Services\AttemptFinalizeService())->finalize(
                $pesertaId,
                $runtimeAttemptId,
                ['finish_reason' => 'SUBMIT', 'last_server_revision' => 1],
                'psych-finish-' . $suffix,
                $clientUuid,
                $generation
            );
            $this->assertTrue($finished['ok']);
            $this->assertSame('FINISHED', $finished['data']['attempt_status']);
            $this->assertFalse($finished['data']['show_result']);
            $this->assertNull($finished['data']['final_score']);

            // Persist real manager principals because result operations/audit rows
            // carry foreign keys to manager_users.
            $db->table('manager_users')->insert([
                'username' => 'psych_admin_' . strtolower($suffix),
                'nama' => 'Psychology E2E Admin ' . $suffix,
                'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'role' => 'ADMIN',
                'status' => 'ACTIVE',
            ]);
            $adminUserId = (int) $db->insertID();
            $db->table('manager_users')->insert([
                'username' => 'psych_operator_' . strtolower($suffix),
                'nama' => 'Psychology E2E Operator ' . $suffix,
                'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'role' => 'OPERATOR',
                'status' => 'ACTIVE',
            ]);
            $operatorUserId = (int) $db->insertID();

            // Manager finalization creates the immutable official result pointer.
            $managerActor = ['user_id' => $adminUserId, 'role' => 'ADMIN', 'ip' => '127.0.0.1', 'agent' => 'CI Psychology E2E'];
            $finalized = (new \App\Services\ResultFinalizationService())->finalize(
                $preparationJadwalId,
                'psych-result-finalize-' . $suffix,
                $managerActor
            );
            $this->assertTrue($finalized['ok'], $finalized['message'] ?? 'Psychology result finalization failed.');
            $this->assertTrue($finalized['data']['final']);

            $pointer = $db->table('official_result_pointer')
                ->where('root_jadwal_id', $preparationJadwalId)
                ->where('attempt_id', $runtimeAttemptId)->get()->getRowArray();
            $this->assertNotNull($pointer);
            $officialSnapshot = $db->table('result_snapshot')
                ->where('id', (int) $pointer['result_snapshot_id'])->get()->getRowArray();
            $this->assertSame('PSYCHOLOGY', $officialSnapshot['result_type']);
            $this->assertSame('COMPLETE', $officialSnapshot['scoring_status']);
            $this->assertSame('1', (string) $officialSnapshot['is_final']);

            $resultService = new \App\Services\PsychologyResultService();
            $resultList = $resultService->index($preparationJadwalId, $managerActor);
            $this->assertTrue($resultList['ok']);
            $this->assertCount(1, $resultList['data']['items']);
            $this->assertSame(1, $resultList['data']['summary']['complete_count']);
            $this->assertSame(0, $resultList['data']['summary']['pending_count']);

            $resultDetail = $resultService->detail((int) $pointer['result_snapshot_id'], $managerActor);
            $this->assertTrue($resultDetail['ok']);
            $this->assertSame('PSYCHOLOGY', $resultDetail['data']['result']['result_type']);

            $csv = $resultService->exportCsv($preparationJadwalId, $managerActor);
            $this->assertTrue($csv['ok']);
            $this->assertStringContainsString('Nomor Peserta', $csv['data']['csv']);
            $xlsx = $resultService->exportXlsx($preparationJadwalId, $managerActor);
            $this->assertTrue($xlsx['ok']);
            $this->assertNotSame('', $xlsx['data']['content']);
            $print = $resultService->printable($preparationJadwalId, $managerActor);
            $this->assertTrue($print['ok']);

            // Operator may see aggregate results, but not identifiable rows,
            // response detail, export, or finalization privileges.
            $operatorActor = ['user_id' => $operatorUserId, 'role' => 'OPERATOR', 'ip' => '127.0.0.1', 'agent' => 'CI Psychology E2E'];
            $operatorList = $resultService->index($preparationJadwalId, $operatorActor);
            $this->assertTrue($operatorList['ok']);
            $this->assertSame([], $operatorList['data']['items']);
            $this->assertTrue($operatorList['data']['items_restricted']);
            $this->assertSame(1, $operatorList['data']['summary']['complete_count']);
            $operatorDetail = $resultService->detail((int) $pointer['result_snapshot_id'], $operatorActor);
            $this->assertFalse($operatorDetail['ok']);
            $this->assertSame('FORBIDDEN', $operatorDetail['code']);
            $operatorExport = $resultService->exportCsv($preparationJadwalId, $operatorActor);
            $this->assertFalse($operatorExport['ok']);
            $this->assertSame('FORBIDDEN', $operatorExport['code']);
            $operatorAudit = $resultService->auditHistory($preparationJadwalId, $operatorActor);
            $this->assertFalse($operatorAudit['ok']);
            $this->assertSame('FORBIDDEN', $operatorAudit['code']);
            $operatorPending = $resultService->pendingScoring($preparationJadwalId, $operatorActor);
            $this->assertFalse($operatorPending['ok']);
            $this->assertSame('FORBIDDEN', $operatorPending['code']);
            $operatorFinalize = (new \App\Services\ResultFinalizationService())->finalize(
                $preparationJadwalId,
                'psych-operator-finalize-' . $suffix,
                $operatorActor
            );
            $this->assertFalse($operatorFinalize['ok']);
            $this->assertSame('FORBIDDEN', $operatorFinalize['code']);
        } finally {
            // Disposable MariaDB CI database; committed fixture rows use unique suffixes.
        }
    }
    public function testVersionAwareWordTemplateUsesDraftSectionsDimensionsAndPlannedCounts(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect();
        $db->transBegin();
        $path = tempnam(sys_get_temp_dir(), 'psych-template-runtime-');
        try {
            $suffix = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
            $db->table('kegiatan')->insert([
                'nama' => 'Template Runtime ' . $suffix,
                'jenis' => 'PSIKOLOGIS',
                'tahun_pelajaran' => '2026/2027',
                'semester' => 'GENAP',
                'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();
            $db->table('psych_instrument')->insert([
                'kegiatan_id' => $kegiatanId,
                'nama' => 'Instrumen Template ' . $suffix,
                'category' => 'PERSONALITY',
                'status' => 'DRAFT',
                'scoring_model' => 'MATRIX',
            ]);
            $instrumentId = (int) $db->insertID();
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId,
                'version_no' => 1,
                'version_label' => 'v1',
                'status' => 'DRAFT',
                'scoring_model' => 'MATRIX',
            ]);
            $versionId = (int) $db->insertID();
            $db->table('psych_dimension')->insert([
                'psych_instrument_id' => $instrumentId,
                'code' => 'DIM_' . $suffix,
                'name' => 'Dimensi Template ' . $suffix,
            ]);
            $dimensionId = (int) $db->insertID();
            $db->table('psych_version_dimension')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_dimension_id' => $dimensionId,
                'sort_order' => 1,
            ]);
            $db->table('psych_section')->insertBatch([
                [
                    'psych_instrument_version_id' => $versionId,
                    'section_key' => 'SECTION_' . $suffix,
                    'name' => 'Bagian Template ' . $suffix,
                    'section_type' => 'OBJECTIVE',
                    'response_mode' => 'LIKERT',
                    'sort_order' => 1,
                    'metadata_json' => json_encode(['planned_item_count' => 2]),
                ],
                [
                    'psych_instrument_version_id' => $versionId,
                    'section_key' => 'MOST_LEAST_' . $suffix,
                    'name' => 'Bagian MOST_LEAST ' . $suffix,
                    'section_type' => 'OBJECTIVE',
                    'response_mode' => 'MOST_LEAST',
                    'sort_order' => 2,
                    'metadata_json' => json_encode(['planned_item_count' => 1]),
                ],
            ]);

            $service = new \App\Services\PsychologyInstrumentService();
            $unconfirmed = $service->preflight($versionId);
            self::assertFalse($unconfirmed['data']['pass']);
            self::assertStringContainsString('Pilih dan simpan model penskoran', implode(' | ', $unconfirmed['data']['errors']));

            $blockedTemplate = (new \App\Services\PsychologyImportService())->templateForVersion($versionId);
            self::assertFalse($blockedTemplate['ok']);
            self::assertSame('SCORING_MODEL_NOT_CONFIRMED', $blockedTemplate['code']);

            $configured = $service->saveScoringConfig($versionId, ['scoring_model' => 'MATRIX'], ['user_id' => 0]);
            self::assertTrue($configured['ok'], json_encode($configured, JSON_UNESCAPED_UNICODE));

            $result = (new \App\Services\PsychologyImportService())->templateForVersion($versionId);
            self::assertTrue($result['ok']);
            self::assertSame('template_import_instrumen_psikologi_v1.docx', $result['data']['filename']);
            self::assertNotFalse(file_put_contents($path, $result['data']['content']));
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path) === true);
            try {
                $xml = $zip->getFromName('word/document.xml');
                self::assertIsString($xml);
                self::assertStringContainsString('w:orient="landscape"', $xml);
                self::assertStringContainsString('Dimensi Template ' . $suffix, $xml);
                self::assertStringContainsString('Bagian Template ' . $suffix, $xml);
                self::assertStringContainsString('Poin LEAST boleh negatif dan dijumlahkan langsung', $xml);
                self::assertStringContainsString('Peran (MOST / LEAST / IGNORE)', $xml);
                self::assertStringContainsString('Bobot (%)', $xml);
                self::assertGreaterThanOrEqual(7, substr_count($xml, '<w:tbl>'));
                $parser = new ReflectionMethod(\App\Services\PsychologyImportService::class, 'parseDocx');
                $parser->setAccessible(true);
                $rows = $parser->invoke(new \App\Services\PsychologyImportService(), $zip);
                self::assertCount(3, $rows);
                self::assertSame('SECTION_' . $suffix, $rows[0]['payload']['section_key']);
                self::assertSame('LIKERT', $rows[0]['payload']['item_type']);
                self::assertSame('1', $rows[0]['payload']['sequence_no']);
                self::assertSame('2', $rows[1]['payload']['sequence_no']);
                self::assertSame('MOST_LEAST_' . $suffix, $rows[2]['payload']['section_key']);
                self::assertSame('MOST_LEAST', $rows[2]['payload']['item_type']);
                self::assertSame('3', $rows[2]['payload']['sequence_no']);
            } finally {
                $zip->close();
            }

            $db->table('psych_instrument_version')->where('id', $versionId)
                ->update(['locked_at' => date('Y-m-d H:i:s')]);
            $locked = (new \App\Services\PsychologyImportService())->templateForVersion($versionId);
            self::assertFalse($locked['ok']);
            self::assertSame(423, $locked['status']);
        } finally {
            $db->transRollback();
            if (is_string($path) && is_file($path)) @unlink($path);
        }
    }

    public function testDocxEmbeddedImageIsImportedAsQuestionMediaAndCanBeCleaned(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC', true);
        self::assertIsString($png);
        $headers = ['Bagian','Kode Item','Tipe Respons','Urutan','Skor Maksimum','Pernyataan','Pilihan Jawaban','Pedoman Skor','Alokasi Dimensi'];
        $values = ['A','ITEM_MEDIA','TEXT','1','1','Pernyataan bergambar','','','DIM_TEST|100'];
        $xmlRows = '';
        foreach ([$headers, $values] as $rowIndex => $row) {
            $cells = '';
            foreach ($row as $cellIndex => $cell) {
                $content = '<w:p><w:r><w:t>' . htmlspecialchars($cell, ENT_XML1) . '</w:t></w:r></w:p>';
                if ($rowIndex === 1 && $cellIndex === 5) {
                    $content .= '<w:p><w:r><w:drawing><wp:inline><a:graphic><a:graphicData><pic:pic>'
                        . '<pic:blipFill><a:blip r:embed="rId1"/></pic:blipFill>'
                        . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
                }
                $cells .= '<w:tc>' . $content . '</w:tc>';
            }
            $xmlRows .= '<w:tr>' . $cells . '</w:tr>';
        }
        $document = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<w:body><w:tbl>' . $xmlRows . '</w:tbl></w:body></w:document>';
        $relationships = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>'
            . '</Relationships>';
        $path = tempnam(sys_get_temp_dir(), 'psych-docx-media-');
        self::assertNotFalse($path);
        $db = Database::connect();
        $jobId = 0;
        $assetId = 0;
        $storedPath = null;
        $versionId = 0;
        $instrumentId = 0;
        $kegiatanId = 0;
        try {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('word/document.xml', $document);
            $zip->addFromString('word/_rels/document.xml.rels', $relationships);
            $zip->addFromString('word/media/image1.png', $png);
            $zip->close();

            $suffix = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
            $db->table('kegiatan')->insert([
                'nama' => 'Media Upload ' . $suffix, 'jenis' => 'PSIKOLOGIS',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GENAP', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();
            $db->table('psych_instrument')->insert([
                'kegiatan_id' => $kegiatanId, 'nama' => 'Media Upload ' . $suffix,
                'category' => 'PERSONALITY', 'status' => 'DRAFT', 'scoring_model' => 'MANUAL',
            ]);
            $instrumentId = (int) $db->insertID();
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId, 'version_no' => 1,
                'version_label' => 'v1', 'status' => 'DRAFT', 'scoring_model' => 'MANUAL',
            ]);
            $versionId = (int) $db->insertID();
            $db->table('psych_dimension')->insert([
                'psych_instrument_id' => $instrumentId, 'code' => 'DIM_TEST',
                'name' => 'Dimensi Media Test',
            ]);
            $dimensionId = (int) $db->insertID();
            $db->table('psych_version_dimension')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_dimension_id' => $dimensionId, 'sort_order' => 1,
            ]);
            $db->table('psych_section')->insert([
                'psych_instrument_version_id' => $versionId, 'section_key' => 'A',
                'name' => 'Bagian Teks', 'section_type' => 'WRITTEN',
                'response_mode' => 'TEXT', 'sort_order' => 1,
                'metadata_json' => json_encode(['planned_item_count' => 1]),
            ]);

            $blockedUpload = (new \App\Services\PsychologyImportService())->upload(
                $versionId, null, ['user_id' => 0]
            );
            self::assertFalse($blockedUpload['ok']);
            self::assertSame('SCORING_MODEL_NOT_CONFIRMED', $blockedUpload['code']);

            $configured = (new \App\Services\PsychologyInstrumentService())->saveScoringConfig(
                $versionId, ['scoring_model' => 'MANUAL'], ['user_id' => 0]
            );
            self::assertTrue($configured['ok'], json_encode($configured, JSON_UNESCAPED_UNICODE));

            $uploaded = new class(
                $path,
                'fixture.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                filesize($path),
                UPLOAD_ERR_OK
            ) extends \CodeIgniter\HTTP\Files\UploadedFile {
                public function isValid(): bool
                {
                    return true;
                }
            };
            self::assertTrue($uploaded->isValid());
            self::assertSame('fixture.docx', $uploaded->getClientName());
            self::assertGreaterThanOrEqual(100, $uploaded->getSize());
            self::assertLessThanOrEqual(5 * 1024 * 1024, $uploaded->getSize());
            $result = (new \App\Services\PsychologyImportService())->upload(
                $versionId,
                $uploaded,
                ['user_id' => 0, 'ip' => '127.0.0.1', 'agent' => 'phpunit']
            );
            $latestJob = $db->table('psych_import_jobs')
                ->where('psych_instrument_version_id', $versionId)->orderBy('id', 'DESC')->get()->getRowArray();
            $jobId = (int) ($latestJob['id'] ?? 0);
            if ($jobId > 0) {
                $staged = $db->table('psych_import_staging_items')
                    ->where('psych_import_job_id', $jobId)->get()->getRowArray();
                if (is_array($staged)) {
                    $payload = json_decode((string) $staged['payload_json'], true);
                    if (is_array($payload)
                        && preg_match('/\[\[media:(\d+)\]\]/', (string) ($payload['content_html'] ?? ''), $match)) {
                        $assetId = (int) $match[1];
                    }
                }
            }
            self::assertTrue($result['ok'], json_encode($result, JSON_UNESCAPED_UNICODE));
            self::assertGreaterThan(0, $jobId);
            $duplicateUpload = (new \App\Services\PsychologyImportService())->upload(
                $versionId, $uploaded, ['user_id' => 0, 'ip' => '127.0.0.1', 'agent' => 'phpunit']
            );
            self::assertFalse($duplicateUpload['ok']);
            self::assertSame('IMPORT_STAGING_EXISTS', $duplicateUpload['code']);
            $lockedModel = (new \App\Services\PsychologyInstrumentService())->saveScoringConfig(
                $versionId, ['scoring_model' => 'MATRIX'], ['user_id' => 0]
            );
            self::assertFalse($lockedModel['ok']);
            self::assertSame('SCORING_MODEL_LOCKED', $lockedModel['code']);
            self::assertGreaterThan(0, $assetId);

            $asset = $db->table('media_assets')->where('id', $assetId)->get()->getRowArray();
            self::assertIsArray($asset);
            self::assertSame('image/png', $asset['mime_type']);
            $storedPath = WRITEPATH . 'uploads/' . $asset['file_path'];
            self::assertFileExists($storedPath);

            (new \App\Services\QuestionMediaService())->discardImport($assetId);
            self::assertFileExists($storedPath);
            self::assertNotNull($db->table('media_assets')->where('id', $assetId)->get()->getRowArray());

            $db->table('psych_import_staging_items')->where('psych_import_job_id', $jobId)->delete();
            $db->table('psych_import_jobs')->where('id', $jobId)->delete();
            $jobId = 0;
            (new \App\Services\QuestionMediaService())->discardImport($assetId);
            self::assertFileDoesNotExist($storedPath);
            self::assertNull($db->table('media_assets')->where('id', $assetId)->get()->getRowArray());
            $assetId = 0;
        } finally {
            if ($jobId > 0) {
                $db->table('psych_import_staging_items')->where('psych_import_job_id', $jobId)->delete();
                $db->table('psych_import_jobs')->where('id', $jobId)->delete();
            }
            if ($versionId > 0) {
                $db->table('psych_section')->where('psych_instrument_version_id', $versionId)->delete();
                $db->table('psych_version_dimension')->where('psych_instrument_version_id', $versionId)->delete();
                $db->table('psych_import_jobs')->where('psych_instrument_version_id', $versionId)->delete();
                $db->table('psych_instrument_version')->where('id', $versionId)->delete();
            }
            if ($instrumentId > 0) {
                $db->table('psych_dimension')->where('psych_instrument_id', $instrumentId)->delete();
                $db->table('psych_instrument')->where('id', $instrumentId)->delete();
            }
            if ($kegiatanId > 0) $db->table('kegiatan')->where('id', $kegiatanId)->delete();
            if ($assetId > 0) {
                try { (new \App\Services\QuestionMediaService())->discardImport($assetId); } catch (Throwable $e) {}
            }
            if (is_string($path) && is_file($path)) @unlink($path);
        }
    }

    public function testMostLeastNegativeLeastPointsPassInstrumentPreflight(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $suffix = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
            $db->table('kegiatan')->insert([
                'nama' => 'MOST_LEAST Preflight ' . $suffix,
                'jenis' => 'PSIKOLOGIS',
                'tahun_pelajaran' => '2026/2027',
                'semester' => 'GENAP',
                'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();
            $db->table('psych_instrument')->insert([
                'kegiatan_id' => $kegiatanId,
                'nama' => 'MOST_LEAST Negative LEAST ' . $suffix,
                'category' => 'PERSONALITY',
                'status' => 'DRAFT',
                'scoring_model' => 'MATRIX',
            ]);
            $instrumentId = (int) $db->insertID();
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId,
                'version_no' => 1,
                'version_label' => 'v1',
                'status' => 'DRAFT',
                'scoring_model' => 'MATRIX',
            ]);
            $versionId = (int) $db->insertID();
            $db->table('psych_dimension')->insertBatch([
                ['psych_instrument_id' => $instrumentId, 'code' => 'DIM_A_' . $suffix, 'name' => 'Dimensi A MOST_LEAST ' . $suffix],
                ['psych_instrument_id' => $instrumentId, 'code' => 'DIM_B_' . $suffix, 'name' => 'Dimensi B MOST_LEAST ' . $suffix],
            ]);
            $dimensionIds = array_map('intval', array_column(
                $db->table('psych_dimension')->select('id')->where('psych_instrument_id', $instrumentId)->orderBy('id', 'ASC')->get()->getResultArray(),
                'id'
            ));
            [$dimensionAId, $dimensionBId] = $dimensionIds;
            $db->table('psych_version_dimension')->insertBatch([
                ['psych_instrument_version_id' => $versionId, 'psych_dimension_id' => $dimensionAId, 'sort_order' => 1],
                ['psych_instrument_version_id' => $versionId, 'psych_dimension_id' => $dimensionBId, 'sort_order' => 2],
            ]);
            $db->table('psych_section')->insert([
                'psych_instrument_version_id' => $versionId,
                'section_key' => 'MOST_LEAST_' . $suffix,
                'name' => 'Bagian MOST_LEAST',
                'section_type' => 'OBJECTIVE',
                'response_mode' => 'MOST_LEAST',
                'sort_order' => 1,
                'metadata_json' => json_encode(['planned_item_count' => 1]),
            ]);
            $sectionId = (int) $db->insertID();

            $service = new \App\Services\PsychologyInstrumentService();
            $blockedItem = $service->createItem($versionId, [
                'section_id' => $sectionId,
                'stable_key' => 'ITEM_GUARD_' . $suffix,
                'item_type' => 'MOST_LEAST',
                'content_html' => '<p>Uji guard konfirmasi model.</p>',
                'sequence_no' => 1,
                'max_point' => 1,
                'reverse_scoring' => false,
                'options' => [
                    ['option_key' => 'A', 'content_html' => 'Pernyataan A'],
                    ['option_key' => 'B', 'content_html' => 'Pernyataan B'],
                ],
                'score_map' => [],
                'dimension_map' => [],
            ], ['user_id' => 0]);
            self::assertFalse($blockedItem['ok']);
            self::assertSame('SCORING_MODEL_NOT_CONFIRMED', $blockedItem['code']);

            $configured = $service->saveScoringConfig($versionId, ['scoring_model' => 'MATRIX'], ['user_id' => 0]);
            self::assertTrue($configured['ok'], json_encode($configured, JSON_UNESCAPED_UNICODE));

            $created = $service->createItem($versionId, [
                'section_id' => $sectionId,
                'stable_key' => 'ITEM_' . $suffix,
                'item_type' => 'MOST_LEAST',
                'content_html' => '<p>Pilih pernyataan yang paling dan tidak paling sesuai.</p>',
                'sequence_no' => 1,
                'max_point' => 1,
                'reverse_scoring' => false,
                'options' => [
                    ['option_key' => 'A', 'content_html' => 'Pernyataan A'],
                    ['option_key' => 'B', 'content_html' => 'Pernyataan B'],
                ],
                'score_map' => [
                    ['option_key' => 'A', 'dimension_id' => $dimensionAId, 'response_role' => 'MOST', 'points' => 2],
                    ['option_key' => 'A', 'dimension_id' => $dimensionBId, 'response_role' => 'LEAST', 'points' => -1],
                    ['option_key' => 'B', 'dimension_id' => $dimensionAId, 'response_role' => 'LEAST', 'points' => -1],
                    ['option_key' => 'B', 'dimension_id' => $dimensionBId, 'response_role' => 'MOST', 'points' => 1],
                ],
                'dimension_map' => [
                    ['dimension_id' => $dimensionAId, 'weight_percent' => 50],
                    ['dimension_id' => $dimensionBId, 'weight_percent' => 50],
                ],
            ], ['user_id' => 0]);
            self::assertTrue($created['ok'], $created['message'] ?? 'Item MOST_LEAST harus dapat dibuat.');
            $lockedModel = $service->saveScoringConfig($versionId, ['scoring_model' => 'MANUAL'], ['user_id' => 0]);
            self::assertFalse($lockedModel['ok']);
            self::assertSame('SCORING_MODEL_LOCKED', $lockedModel['code']);
            $preflight = $service->preflight($versionId);
            self::assertTrue($preflight['data']['pass'], implode(' | ', $preflight['data']['errors'] ?? []));
            self::assertSame([], $preflight['data']['errors']);

            self::assertArrayHasKey('warnings', $preflight['data']);
            $versionItem = $db->table('psych_version_item')
                ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
            self::assertNotNull($versionItem);
            $matrixRow = $db->table('psych_scoring_matrix')
                ->where('psych_item_revision_id', (int) $versionItem['psych_item_revision_id'])
                ->orderBy('id', 'ASC')->get()->getRowArray();
            self::assertNotNull($matrixRow);
            $db->table('psych_scoring_matrix')->where('id', (int) $matrixRow['id'])->delete();
            $missingTuple = $service->preflight($versionId);
            self::assertFalse($missingTuple['data']['pass']);
            self::assertStringContainsString(
                'tepat satu baris untuk setiap kombinasi opsi',
                implode(' ', $missingTuple['data']['errors'])
            );
            $db->table('psych_scoring_matrix')->insert($matrixRow);

            $allocation = $db->table('psych_version_item_dimension')
                ->where('psych_version_item_id', (int) $versionItem['id'])
                ->orderBy('psych_dimension_id', 'ASC')->get()->getRowArray();
            self::assertNotNull($allocation);
            $db->table('psych_version_item_dimension')->where('id', (int) $allocation['id'])->delete();
            $missingAllocation = $service->preflight($versionId);
            self::assertFalse($missingAllocation['data']['pass']);
            self::assertStringContainsString(
                'Alokasi harus mencakup setiap dimensi versi tepat satu kali',
                implode(' ', $missingAllocation['data']['errors'])
            );
            $db->table('psych_version_item_dimension')->insert($allocation);
            $restored = $service->preflight($versionId);
            self::assertTrue($restored['data']['pass'], implode(' | ', $restored['data']['errors'] ?? []));
        } finally {
            $db->transRollback();
        }
    }

}
