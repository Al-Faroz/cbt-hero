<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * @internal
 * Runs only in the dedicated MariaDB integration job.
 */
final class MariaDbPsychologySchemaTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private function requireMariaDbIntegration(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the dedicated MariaDB integration job.');
        }
    }

    public function testDedicatedConnectionUsesMariaDbAndPsychologySnapshotSchema(): void
    {
        $this->requireMariaDbIntegration();
        $db = Database::connect('tests');
        $this->assertSame('MySQLi', $db->DBDriver);

        $version = (string) $db->query('SELECT VERSION() AS version')->getRow()->version;
        $this->assertStringContainsString('MariaDB', $version);

        $requiredTables = [
            'psych_instrument',
            'psych_instrument_version',
            'psych_section',
            'psych_version_item',
            'psych_version_dimension',
            'psych_version_norm',
            'attempt',
            'attempt_response',
            'result_snapshot',
            'psych_dimension_result',
            'official_result_pointer',
            'score_adjustment_log',
        ];

        $rows = $db->query(
            'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('
            . implode(',', array_fill(0, count($requiredTables), '?')) . ')',
            $requiredTables
        )->getResultArray();

        $engines = [];
        foreach ($rows as $row) {
            $engines[(string) $row['TABLE_NAME']] = strtoupper((string) $row['ENGINE']);
        }

        foreach ($requiredTables as $table) {
            $this->assertArrayHasKey($table, $engines, 'Missing MariaDB integration table: ' . $table);
            $this->assertSame('INNODB', $engines[$table], 'Integration table must use InnoDB: ' . $table);
        }
    }


    public function testMatrixScoringUsesImmutableMariaDbFixtureAndReconcilesDimensions(): void
    {
        $this->requireMariaDbIntegration();
        $db = Database::connect('tests');
        $db->transBegin();
        $transactionCommitted = false;

        try {
            $db->table('manager_users')->insert([
                'username' => 'ci-psych-' . bin2hex(random_bytes(6)),
                'nama' => 'Psychology CI Manager',
                'password_hash' => password_hash('fixture-password', PASSWORD_DEFAULT),
                'role' => 'ADMIN', 'status' => 'ACTIVE',
            ]);
            $managerUserId = (int) $db->insertID();
            $db->table('rombel')->insert([
                'tingkat' => 7, 'kode_rombel' => 'CI' . random_int(1000, 9999),
                'display_name' => 'CI Psychology Fixture', 'status' => 'ACTIVE',
            ]);
            $rombelId = (int) $db->insertID();

            $db->table('peserta')->insert([
                'nisn' => 'CI' . bin2hex(random_bytes(6)), 'nama' => 'Psychology CI Fixture',
                'jenis_kelamin' => 'L', 'rombel_id' => $rombelId, 'status' => 'ACTIVE',
            ]);
            $pesertaId = (int) $db->insertID();

            $db->table('kegiatan')->insert([
                'nama' => 'Psychology CI Fixture', 'jenis' => 'PSIKOLOGIS',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GANJIL', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();

            $db->table('peserta_kegiatan')->insert([
                'kegiatan_id' => $kegiatanId, 'peserta_id' => $pesertaId,
                'nisn_snapshot' => 'CI-FIXTURE', 'nama_snapshot' => 'Psychology CI Fixture',
                'jenis_kelamin_snapshot' => 'L', 'rombel_snapshot' => '7-CI',
                'assignment_source' => 'UNKNOWN',
            ]);
            $membershipId = (int) $db->insertID();

            // Participant START preflight data for the real Susulan START path.
            $db->table('peserta')->where('id', $pesertaId)->update([
                'username' => 'ci-start-' . bin2hex(random_bytes(5)),
                'password_hash' => password_hash('ci-start-password', PASSWORD_DEFAULT),
                'credential_status' => 'READY',
                'credential_revision' => 1,
            ]);
            $db->table('peserta_kegiatan')->where('id', $membershipId)->update([
                'nomor_peserta' => 'CI-' . random_int(10000, 99999),
            ]);
            // The fixture intentionally exercises the no-token configuration.
            $db->table('token_control')->where('id', 1)->update(['enabled' => 0]);

            $db->table('psych_instrument')->insert([
                'kegiatan_id' => $kegiatanId, 'nama' => 'Scoring Equivalence Fixture',
                'status' => 'READY', 'scoring_model' => 'MATRIX',
            ]);
            $instrumentId = (int) $db->insertID();

            $db->table('psych_dimension')->insertBatch([
                ['psych_instrument_id' => $instrumentId, 'code' => 'D1', 'name' => 'Dimension One', 'sort_order' => 1],
                ['psych_instrument_id' => $instrumentId, 'code' => 'D2', 'name' => 'Dimension Two', 'sort_order' => 2],
            ]);
            $dimensionRows = $db->table('psych_dimension')->where('psych_instrument_id', $instrumentId)->orderBy('id')->get()->getResultArray();
            $dimensionOne = (int) $dimensionRows[0]['id'];
            $dimensionTwo = (int) $dimensionRows[1]['id'];

            $config = ['scoring' => ['normalization' => ['formula' => 'PERCENT_OF_MAX']]];
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId, 'version_no' => 1,
                'version_label' => 'CI Fixture v1', 'status' => 'READY',
                'scoring_model' => 'MATRIX', 'config_json' => json_encode($config),
                'fingerprint' => hash('sha256', 'cbt-hero-mariadb-psychology-fixture'),
                'locked_at' => date('Y-m-d H:i:s'),
            ]);
            $versionId = (int) $db->insertID();

            $db->table('psych_section')->insert([
                'psych_instrument_version_id' => $versionId, 'section_key' => 'MAIN',
                'name' => 'Main Section', 'section_type' => 'OBJECTIVE', 'response_mode' => 'SINGLE_CHOICE',
                'sort_order' => 1, 'is_required' => 1,
            ]);
            $sectionId = (int) $db->insertID();

            // Written-response items must belong to a WRITTEN/TEXT section;
            // keeping them in the objective SINGLE_CHOICE section makes the
            // actual preparation metadata reject valid text answers at runtime.
            $db->table('psych_section')->insert([
                'psych_instrument_version_id' => $versionId, 'section_key' => 'WRITTEN',
                'name' => 'Written Section', 'section_type' => 'WRITTEN', 'response_mode' => 'TEXT',
                'sort_order' => 2, 'is_required' => 1,
            ]);
            $writtenSectionId = (int) $db->insertID();

            $db->table('psych_item')->insert([
                'psych_instrument_id' => $instrumentId, 'stable_key' => 'ci-' . bin2hex(random_bytes(5)),
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 1,
            ]);
            $itemId = (int) $db->insertID();

            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $itemId, 'revision_no' => 1, 'item_type' => 'SINGLE_CHOICE',
                'content_html' => '<p>Fixture item</p>', 'reverse_scoring' => 0,
                'metadata_json' => '{}', 'change_kind' => 'INITIAL',
            ]);
            $revisionId = (int) $db->insertID();

            // OP-07 fixture: a Psychology item revision owns an active local image.
            // The file bytes are not needed for manifest/authorization service tests.
            $db->table('media_assets')->insert([
                'storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/' . bin2hex(random_bytes(20)) . '.png',
                'mime_type' => 'image/png', 'size_bytes' => 1,
                'sha256' => hash('sha256', 'psychology-media-fixture'),
                'status' => 'ACTIVE', 'created_by' => null,
            ]);
            $psychologyMediaId = (int) $db->insertID();
            $db->table('psych_item_revision_media')->insert([
                'psych_item_revision_id' => $revisionId,
                'media_asset_id' => $psychologyMediaId,
                'media_role' => 'QUESTION', 'sort_order' => 1,
            ]);
            $db->table('media_assets')->insert([
                'storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/' . bin2hex(random_bytes(20)) . '.png',
                'mime_type' => 'image/png', 'size_bytes' => 1,
                'sha256' => hash('sha256', 'unrelated-media-fixture'),
                'status' => 'ACTIVE', 'created_by' => null,
            ]);
            $unrelatedMediaId = (int) $db->insertID();

            $db->table('psych_item')->insert([
                'psych_instrument_id' => $instrumentId, 'stable_key' => 'ci-text-' . bin2hex(random_bytes(5)),
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 2,
            ]);
            $textItemId = (int) $db->insertID();
            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $textItemId, 'revision_no' => 1, 'item_type' => 'TEXT',
                'content_html' => '<p>Written response fixture</p>', 'reverse_scoring' => 0,
                'metadata_json' => '{}', 'change_kind' => 'INITIAL',
            ]);
            $textRevisionId = (int) $db->insertID();
            $db->table('psych_item')->insert([
                'psych_instrument_id' => $instrumentId, 'stable_key' => 'ci-most-least-' . bin2hex(random_bytes(5)),
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 3,
            ]);
            $mostLeastItemId = (int) $db->insertID();
            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $mostLeastItemId, 'revision_no' => 1, 'item_type' => 'MOST_LEAST',
                'content_html' => '<p>Most/Least fixture</p>', 'reverse_scoring' => 0,
                'metadata_json' => '{}', 'change_kind' => 'INITIAL',
            ]);
            $mostLeastRevisionId = (int) $db->insertID();

            $db->table('psych_option')->insertBatch([
                ['psych_item_revision_id' => $revisionId, 'option_key' => 'A', 'content_html' => 'A', 'sort_order' => 1],
                ['psych_item_revision_id' => $revisionId, 'option_key' => 'B', 'content_html' => 'B', 'sort_order' => 2],
            ]);
            $options = $db->table('psych_option')->where('psych_item_revision_id', $revisionId)->orderBy('id')->get()->getResultArray();

            $db->table('psych_scoring_matrix')->insertBatch([
                ['psych_item_revision_id' => $revisionId, 'psych_option_id' => (int) $options[0]['id'], 'psych_dimension_id' => $dimensionOne, 'response_role' => 'SELECT', 'points' => 1],
                ['psych_item_revision_id' => $revisionId, 'psych_option_id' => (int) $options[0]['id'], 'psych_dimension_id' => $dimensionTwo, 'response_role' => 'SELECT', 'points' => 0],
                ['psych_item_revision_id' => $revisionId, 'psych_option_id' => (int) $options[1]['id'], 'psych_dimension_id' => $dimensionOne, 'response_role' => 'SELECT', 'points' => 0],
                ['psych_item_revision_id' => $revisionId, 'psych_option_id' => (int) $options[1]['id'], 'psych_dimension_id' => $dimensionTwo, 'response_role' => 'SELECT', 'points' => 1],
            ]);

            $db->table('psych_option')->insertBatch([
                ['psych_item_revision_id' => $mostLeastRevisionId, 'option_key' => 'A', 'content_html' => 'A', 'sort_order' => 1],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'option_key' => 'B', 'content_html' => 'B', 'sort_order' => 2],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'option_key' => 'C', 'content_html' => 'C', 'sort_order' => 3],
            ]);
            $mlOptions = $db->table('psych_option')->where('psych_item_revision_id', $mostLeastRevisionId)->get()->getResultArray();
            $mlIds = [];
            foreach ($mlOptions as $option) $mlIds[(string) $option['option_key']] = (int) $option['id'];

            $db->table('psych_version_dimension')->insertBatch([
                ['psych_instrument_version_id' => $versionId, 'psych_dimension_id' => $dimensionOne, 'dimension_code_snapshot' => 'D1', 'dimension_name_snapshot' => 'Dimension One', 'sort_order' => 1],
                ['psych_instrument_version_id' => $versionId, 'psych_dimension_id' => $dimensionTwo, 'dimension_code_snapshot' => 'D2', 'dimension_name_snapshot' => 'Dimension Two', 'sort_order' => 2],
            ]);
            $db->table('psych_version_item')->insertBatch([
                [
                    'psych_instrument_version_id' => $versionId, 'psych_section_id' => $sectionId,
                    'psych_item_id' => $itemId, 'psych_item_revision_id' => $revisionId,
                    'sequence_no' => 1, 'max_point' => 1, 'metadata_json' => '{}',
                ],
                [
                    'psych_instrument_version_id' => $versionId, 'psych_section_id' => $writtenSectionId,
                    'psych_item_id' => $textItemId, 'psych_item_revision_id' => $textRevisionId,
                    'sequence_no' => 2, 'max_point' => 2, 'metadata_json' => '{}',
                ],
                [
                    'psych_instrument_version_id' => $versionId, 'psych_section_id' => $sectionId,
                    'psych_item_id' => $mostLeastItemId, 'psych_item_revision_id' => $mostLeastRevisionId,
                    'sequence_no' => 3, 'max_point' => 4, 'metadata_json' => '{}',
                ],
            ]);
            $writtenVersionItem = $db->table('psych_version_item')
                ->select('id')->where('psych_instrument_version_id', $versionId)
                ->where('psych_item_id', $textItemId)->get()->getRowArray();
            $db->table('psych_version_item_dimension')->insert([
                'psych_version_item_id' => (int) $writtenVersionItem['id'],
                'psych_dimension_id' => $dimensionTwo,
                'weight_percent' => 100,
            ]);

            $db->table('psych_scoring_matrix')->insertBatch([
                ['psych_item_revision_id' => $mostLeastRevisionId, 'psych_option_id' => $mlIds['A'], 'psych_dimension_id' => $dimensionOne, 'response_role' => 'SELECT', 'points' => 1],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'psych_option_id' => $mlIds['A'], 'psych_dimension_id' => $dimensionTwo, 'response_role' => 'SELECT', 'points' => 0],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'psych_option_id' => $mlIds['B'], 'psych_dimension_id' => $dimensionOne, 'response_role' => 'SELECT', 'points' => 1],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'psych_option_id' => $mlIds['B'], 'psych_dimension_id' => $dimensionTwo, 'response_role' => 'SELECT', 'points' => 0],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'psych_option_id' => $mlIds['C'], 'psych_dimension_id' => $dimensionOne, 'response_role' => 'SELECT', 'points' => 0],
                ['psych_item_revision_id' => $mostLeastRevisionId, 'psych_option_id' => $mlIds['C'], 'psych_dimension_id' => $dimensionTwo, 'response_role' => 'SELECT', 'points' => 1],
            ]);

            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId, 'psych_instrument_id' => $instrumentId,
                'psych_instrument_version_id' => $versionId, 'jenis_jadwal' => 'MAIN',
                'mulai_at' => date('Y-m-d H:i:s'), 'batas_mulai_at' => date('Y-m-d H:i:s'),
                'durasi_seconds' => 3600, 'access_state' => 'BUKA',
            ]);
            $jadwalId = (int) $db->insertID();

            $db->table('prepared_assignment')->insert([
                'generated_for_jadwal_id' => $jadwalId, 'peserta_kegiatan_id' => $membershipId,
                'assignment_seq' => 1, 'status' => 'READY',
                'psych_instrument_version_id' => $versionId, 'psych_population_key_snapshot' => '7_CI',
            ]);
            $assignmentId = (int) $db->insertID();
            $db->table('prepared_assignment_media')->insert([
                'prepared_assignment_id' => $assignmentId,
                'media_asset_id' => $psychologyMediaId,
                'is_critical' => 1, 'prefetch_order' => 1,
            ]);

            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $assignmentId, 'sequence_no' => 1,
                'psych_item_id' => $itemId, 'psych_item_revision_id' => $revisionId,
                'metadata_json' => json_encode([
                    'response_mode' => 'SINGLE_CHOICE', 'max_point' => 1, 'section_type' => 'ITEM',
                ]),
            ]);
            $assignmentItemId = (int) $db->insertID();
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $assignmentId, 'sequence_no' => 2,
                'psych_item_id' => $textItemId, 'psych_item_revision_id' => $textRevisionId,
                'metadata_json' => json_encode([
                    'response_mode' => 'TEXT', 'max_point' => 2, 'section_type' => 'WRITTEN',
                    'dimension_map' => [['psych_dimension_id' => $dimensionTwo, 'weight_percent' => 100]],
                ]),
            ]);
            $textAssignmentItemId = (int) $db->insertID();
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $assignmentId, 'sequence_no' => 3,
                'psych_item_id' => $mostLeastItemId, 'psych_item_revision_id' => $mostLeastRevisionId,
                'metadata_json' => json_encode(['response_mode' => 'MOST_LEAST', 'max_point' => 4, 'section_type' => 'ITEM']),
            ]);
            $mostLeastAssignmentItemId = (int) $db->insertID();

            $db->table('attempt')->insert([
                'peserta_id' => $pesertaId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $assignmentId, 'attempt_no' => 1,
                'status' => 'ACTIVE', 'client_uuid' => 'ci-client-' . bin2hex(random_bytes(8)),
                'server_sync_revision' => 1,
                'start_at' => date('Y-m-d H:i:s'), 'finish_at' => null,
                'deadline_at' => date('Y-m-d H:i:s', time() + 3600), 'duration_seconds_snapshot' => 3600,
                'nama_snapshot' => 'Psychology CI Fixture', 'rombel_snapshot' => '7-CI',
            ]);
            $attemptId = (int) $db->insertID();

            $db->table('attempt_response')->insert([
                'attempt_id' => $attemptId, 'prepared_assignment_item_id' => $assignmentItemId,
                'answer_payload' => json_encode(['selected' => ['A']]),
                'client_revision' => 1, 'server_revision' => 1,
                'effective_score' => 1, 'auto_score' => 1, 'scoring_state' => 'AUTO',
            ]);
            $db->table('attempt_response')->insert([
                'attempt_id' => $attemptId, 'prepared_assignment_item_id' => $textAssignmentItemId,
                'answer_payload' => json_encode(['text' => 'Jawaban tertulis fixture']),
                'client_revision' => 1, 'server_revision' => 1, 'scoring_state' => 'PENDING',
            ]);
            $clientUuid = (string) $db->table('attempt')->select('client_uuid')
                ->where('id', $attemptId)->get()->getRowArray()['client_uuid'];
            $participantFinish = (new \App\Services\AttemptFinalizeService())->finalize(
                $pesertaId,
                $attemptId,
                ['finish_reason' => 'SUBMIT', 'last_server_revision' => 1],
                'ci-participant-finish-' . bin2hex(random_bytes(5)),
                $clientUuid,
                1
            );
            $this->assertTrue((bool) ($participantFinish['ok'] ?? false),
                'Participant Attempt completion must complete: ' . json_encode($participantFinish));

            $attempt = $db->table('attempt')->where('id', $attemptId)->get()->getRowArray();
            $this->assertSame('FINISHED', $attempt['status']);
            $attempt['psych_instrument_id'] = $instrumentId;
            $snapshot = (new \App\Services\PsychologyScoringService())->snapshot($db, $attempt, true);

            $this->assertSame('IN_PROCESS', $snapshot['scoring_status']);
            $this->assertNull($snapshot['final_score']);

            $textResponse = $db->table('attempt_response')
                ->where('attempt_id', $attemptId)
                ->where('prepared_assignment_item_id', $textAssignmentItemId)
                ->get()->getRowArray();
            $manualCorrection = (new \App\Services\ManualOverrideService())->apply(
                (int) $textResponse['id'],
                1,
                'CI fixture manual scoring',
                'ci-manual-' . bin2hex(random_bytes(6)),
                ['role' => 'ADMIN', 'user_id' => $managerUserId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit']
            );
            $this->assertTrue((bool) ($manualCorrection['ok'] ?? false),
                'Manual scoring correction must complete: ' . json_encode($manualCorrection));
            $manualSnapshotId = (int) $manualCorrection['data']['result_snapshot_id'];
            $manualSnapshot = $db->table('result_snapshot')->where('id', $manualSnapshotId)->get()->getRowArray();
            $this->assertSame(2, (int) $manualSnapshot['snapshot_version']);
            $this->assertSame('COMPLETE', $manualSnapshot['scoring_status']);
            $manualPayload = json_decode((string) $manualSnapshot['payload_json'], true);
            $this->assertEquals(2.0, (float) $manualPayload['total_raw_score']);
            $this->assertEquals(7.0, (float) $manualPayload['total_max_score']);

            $db->table('attempt_response')->insert([
                'attempt_id' => $attemptId, 'prepared_assignment_item_id' => $mostLeastAssignmentItemId,
                'answer_payload' => json_encode(['most' => 'A']),
                'client_revision' => 1, 'server_revision' => 1, 'scoring_state' => 'PENDING',
            ]);

            $partialPair = (new \App\Services\PsychologyScoringService())->snapshot($db, $attempt, true);
            $this->assertSame('IN_PROCESS', $partialPair['scoring_status']);
            $this->assertNull($partialPair['final_score']);
            $db->table('attempt_response')->where('attempt_id', $attemptId)
                ->where('prepared_assignment_item_id', $mostLeastAssignmentItemId)
                ->update(['answer_payload' => json_encode(['most' => 'A', 'least' => 'B'])]);

            $snapshot = (new \App\Services\PsychologyScoringService())->snapshot($db, $attempt, true);
            $this->assertSame('COMPLETE', $snapshot['scoring_status']);
            $this->assertEquals(4.0, (float) $snapshot['final_score']);
            $this->assertEquals(4.0, (float) $snapshot['payload']['total_raw_score']);
            $this->assertEquals(7.0, (float) $snapshot['payload']['total_max_score']);
            $this->assertSame('APPLIED', $snapshot['payload']['normalization_status']);
            $this->assertEquals(57.1429, (float) $snapshot['payload']['total_normalized_score']);
            $this->assertCount(2, $snapshot['dimensions']);
            $this->assertEquals(2.0, (float) $snapshot['dimensions'][0]['raw_score']);
            $this->assertEquals(2.0, (float) $snapshot['dimensions'][1]['raw_score']);
            $this->assertEquals(66.6667, (float) $snapshot['dimensions'][0]['normalized_score']);
            $this->assertEquals(40.0, (float) $snapshot['dimensions'][1]['normalized_score']);

            $snapshotService = new \App\Services\ResultSnapshotService();
            $firstSnapshotId = $snapshotService->create($db, $attempt, $snapshot, false);
            $firstStored = $db->table('result_snapshot')->where('id', $firstSnapshotId)->get()->getRowArray();
            $this->assertSame(3, (int) $firstStored['snapshot_version']);
            $this->assertSame('PSYCHOLOGY', $firstStored['result_type']);
            $this->assertSame(0, (int) $firstStored['is_final']);

            $storedDimensions = $db->table('psych_dimension_result')
                ->where('result_snapshot_id', $firstSnapshotId)->orderBy('sort_order')->get()->getResultArray();
            $this->assertCount(2, $storedDimensions);
            $this->assertEquals(2.0, (float) $storedDimensions[0]['raw_score']);
            $this->assertEquals(66.6667, (float) $storedDimensions[0]['normalized_score']);
            $this->assertEquals(2.0, (float) $storedDimensions[1]['raw_score']);
            $this->assertEquals(40.0, (float) $storedDimensions[1]['normalized_score']);

            $pointer = $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray();
            $this->assertNotNull($pointer);
            $this->assertSame($attemptId, (int) $pointer['attempt_id']);
            $this->assertSame($firstSnapshotId, (int) $pointer['result_snapshot_id']);

            $secondSnapshotId = $snapshotService->create($db, $attempt, $snapshot, false);
            $secondStored = $db->table('result_snapshot')->where('id', $secondSnapshotId)->get()->getRowArray();
            $this->assertSame(4, (int) $secondStored['snapshot_version']);
            $latestPointer = $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray();
            $this->assertSame($secondSnapshotId, (int) $latestPointer['result_snapshot_id']);

            // Exercise SusulanService::create() for both child schedules.
            $susulanAttemptIds = [];
            $sourceAssignmentItems = $db->table('prepared_assignment_item')
                ->where('prepared_assignment_id', $assignmentId)->orderBy('sequence_no')->get()->getResultArray();
            $sourceResponses = $db->table('attempt_response')->where('attempt_id', $attemptId)->get()->getResultArray();
            $sourceResponseByItem = [];
            foreach ($sourceResponses as $response) $sourceResponseByItem[(int) $response['prepared_assignment_item_id']] = $response;
            $actor = ['role' => 'ADMIN', 'user_id' => $managerUserId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit'];
            $susulanService = new \App\Services\SusulanService();
            $susulanPayload = static fn(int $targetAttemptId): array => [
                'mulai_at' => date('Y-m-d H:i:s', time() - 3600),
                'batas_mulai_at' => date('Y-m-d H:i:s', time() + 86400),
                'durasi_seconds' => 3600, 'access_state' => 'BUKA',
                'targets' => [[
                    'peserta_kegiatan_id' => $membershipId,
                    'target_mode' => 'REPLACEMENT',
                    'supersede_attempt_id' => $targetAttemptId,
                ]],
            ];
            $firstKey = 'ci-create-susulan-1-' . bin2hex(random_bytes(4));
            $firstCreated = $susulanService->create($jadwalId, $susulanPayload($attemptId), $firstKey, $actor);
            $this->assertTrue((bool) ($firstCreated['ok'] ?? false),
                'SusulanService must create first replacement schedule: ' . json_encode($firstCreated));
            $firstSusulanId = (int) $firstCreated['item']['id'];
            $this->assertSame($jadwalId, (int) $firstCreated['item']['parent_jadwal_id']);
            $this->assertSame($attemptId, (int) $firstCreated['item']['targets'][0]['supersede_attempt_id']);

            $firstReplay = $susulanService->create($jadwalId, $susulanPayload($attemptId), $firstKey, $actor);
            $this->assertTrue((bool) ($firstReplay['ok'] ?? false));
            $this->assertTrue((bool) ($firstReplay['replayed'] ?? false));
            $this->assertSame($firstSusulanId, (int) $firstReplay['item']['id']);

            $pendingCandidates = $susulanService->candidates($jadwalId, []);
            $this->assertFalse((bool) $pendingCandidates['data']['items'][0]['eligible']);
            $this->assertStringContainsString('belum dimulai', $pendingCandidates['data']['items'][0]['reason']);

            // Build a genuine Psychology Prepared Assignment and start the first Susulan
            // through the same service used by the participant endpoint.
            $preparedSusulan = (new \App\Services\PsychologyPreparationService())->prepare(
                $firstSusulanId,
                ['scope' => 'ALL', 'force_rebuild' => false],
                'ci-psych-susulan-prepare-' . bin2hex(random_bytes(5)),
                $actor
            );
            $this->assertTrue((bool) ($preparedSusulan['ok'] ?? false),
                'Psychology Preparation for Susulan must complete: ' . json_encode($preparedSusulan));
            $this->assertSame(1, (int) $preparedSusulan['data']['ready']);
            $this->assertTrue((bool) $preparedSusulan['data']['can_start']);

            $clientUuid = 'ci-start-client-' . bin2hex(random_bytes(8));
            $startedSusulan = (new \App\Services\AttemptStartService())->start(
                $pesertaId,
                $firstSusulanId,
                ['agreement' => true, 'client_uuid' => $clientUuid, 'token' => ''],
                'ci-start-susulan-' . bin2hex(random_bytes(5))
            );
            $this->assertTrue((bool) ($startedSusulan['ok'] ?? false),
                'AttemptStartService must start the Susulan Attempt: ' . json_encode($startedSusulan));
            $firstChildAttemptId = (int) $startedSusulan['data']['attempt_id'];
            $susulanAttemptIds[] = $firstChildAttemptId;
            $startedAttempt = $db->table('attempt')->where('id', $firstChildAttemptId)->get()->getRowArray();
            $this->assertSame('ACTIVE', $startedAttempt['status']);

            // OP-04 / OP-07: Psychology media appears in the real Attempt bootstrap
            // only when both the pinned revision and assignment allowlist reference it.
            $psychBootstrap = (new \App\Services\AttemptBootstrapService())->bootstrap(
                $pesertaId, $firstChildAttemptId,
                (string) $startedAttempt['client_uuid'],
                (int) $startedAttempt['client_generation']
            );
            $this->assertTrue((bool) ($psychBootstrap['ok'] ?? false),
                'Psychology Attempt bootstrap must include its versioned media manifest: ' . json_encode($psychBootstrap));
            $this->assertCount(1, $psychBootstrap['data']['media_manifest']);
            $this->assertSame($psychologyMediaId, (int) $psychBootstrap['data']['media_manifest'][0]['id']);
            $this->assertStringContainsString(
                '/api/attempt/' . $firstChildAttemptId . '/media/' . $psychologyMediaId,
                (string) $psychBootstrap['data']['media_manifest'][0]['url']
            );

            $mediaService = new \App\Services\AttemptBootstrapService();
            $ownedMedia = $mediaService->media($pesertaId, $firstChildAttemptId, $psychologyMediaId);
            $this->assertTrue((bool) ($ownedMedia['ok'] ?? false),
                'Assigned Psychology media must be available to its owning participant.');
            $crossParticipantMedia = $mediaService->media($pesertaId + 999999, $firstChildAttemptId, $psychologyMediaId);
            $this->assertFalse((bool) ($crossParticipantMedia['ok'] ?? false));
            $this->assertSame(404, (int) $crossParticipantMedia['status']);
            $unassignedMedia = $mediaService->media($pesertaId, $firstChildAttemptId, $unrelatedMediaId);
            $this->assertFalse((bool) ($unassignedMedia['ok'] ?? false));
            $this->assertSame(404, (int) $unassignedMedia['status']);
            $this->assertSame($attemptId, (int) $startedAttempt['supersedes_attempt_id']);
            $this->assertSame('SUPERSEDED', $db->table('attempt')->where('id', $attemptId)->get()->getRowArray()['status']);
            $this->assertSame(0, $db->table('official_result_pointer')->where('attempt_id', $attemptId)->countAllResults());
            $this->assertSame($firstChildAttemptId, (int) $db->table('attempt_active_lock')
                ->where('peserta_id', $pesertaId)->get()->getRowArray()['attempt_id']);
            $consumedTarget = $db->table('jadwal_peserta_target')
                ->where('jadwal_id', $firstSusulanId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray();
            $this->assertSame('TARGETED', $consumedTarget['status']);
            $this->assertSame(1, $db->table('attempt')->where('jadwal_id', $firstSusulanId)
                ->where('peserta_kegiatan_id', $membershipId)->countAllResults());

            // Optional durable fixture for a separate real CI4 + Chromium process.
            // This is enabled only in the isolated MariaDB browser-E2E CI job.
            $browserFixturePath = getenv('CBT_HERO_BROWSER_E2E_FIXTURE');
            if (is_string($browserFixturePath) && $browserFixturePath !== '') {
                // The browser scenario validates Answer Sync and FINALIZE on an
                // active, unpaused Attempt. Reset-access/pause behavior is covered
                // by its own integration scenarios and must not leak into this fixture.
                $db->table('attempt')->where('id', $firstChildAttemptId)
                    ->update(['pause_started_at' => null]);
                $startedAttempt = $db->table('attempt')
                    ->where('id', $firstChildAttemptId)->get()->getRowArray();
                $this->assertNull($startedAttempt['pause_started_at'],
                    'Real-backend browser fixture must start without a manager reset pause.');

                $firstPreparedItem = $db->table('prepared_assignment_item')
                    ->where('prepared_assignment_id', (int) $startedAttempt['prepared_assignment_id'])
                    ->orderBy('sequence_no')->get()->getRowArray();
                $this->assertIsArray($firstPreparedItem, 'Browser E2E requires at least one prepared item.');
                $firstMeta = json_decode((string) $firstPreparedItem['metadata_json'], true);
                $firstMeta = is_array($firstMeta) ? $firstMeta : [];
                $firstType = (string) ($firstMeta['item_type'] ?? '');
                $firstResponseMode = (string) ($firstMeta['response_mode'] ?? '');
                $firstPayload = $firstType === 'MOST_LEAST'
                    ? ['most' => 'A', 'least' => 'B']
                    : ($firstResponseMode === 'TEXT'
                        ? ['text' => 'Jawaban tertulis Chromium CI']
                        : ['selected' => 'A']);
                $browserFixture = [
                    'username' => (string) $db->table('peserta')->select('username')
                        ->where('id', $pesertaId)->get()->getRowArray()['username'],
                    'password' => 'ci-start-password',
                    'attempt_id' => $firstChildAttemptId,
                    'client_uuid' => (string) $startedAttempt['client_uuid'],
                    'client_generation' => (int) $startedAttempt['client_generation'],
                    'item_id' => (int) $firstPreparedItem['id'],
                    'answer_payload' => $firstPayload,
                ];
                $written = file_put_contents(
                    $browserFixturePath,
                    json_encode($browserFixture, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    LOCK_EX
                );
                $this->assertNotFalse($written, 'Could not write the isolated browser fixture.');
                $this->assertTrue($db->transStatus(), 'Fixture transaction must remain healthy.');
                $this->assertTrue($db->transCommit(), 'Could not commit the isolated browser fixture.');
                $transactionCommitted = true;
                return;
            }

            // Send all Psychology responses through the real Answer Sync service.
            $startedAssignmentId = (int) $startedAttempt['prepared_assignment_id'];
            $startedItems = $db->table('prepared_assignment_item')
                ->where('prepared_assignment_id', $startedAssignmentId)
                ->orderBy('sequence_no')->get()->getResultArray();
            $mutations = [];
            foreach ($startedItems as $startedItem) {
                $meta = json_decode((string) $startedItem['metadata_json'], true);
                $meta = is_array($meta) ? $meta : [];
                $responseMode = (string) ($meta['response_mode'] ?? '');
                $itemType = (string) ($meta['item_type'] ?? '');
                $answerPayload = $itemType === 'MOST_LEAST'
                    ? ['most' => 'A', 'least' => 'B']
                    : ($responseMode === 'TEXT'
                        ? ['text' => 'Jawaban tertulis Susulan CI']
                        : ['selected' => 'A']);
                $mutations[] = [
                    'mutation_id' => 'ci-susulan-mut-' . (int) $startedItem['id'] . '-' . bin2hex(random_bytes(4)),
                    'item_id' => (int) $startedItem['id'],
                    'client_revision' => 1,
                    'answer_payload' => $answerPayload,
                    'is_flagged' => false,
                    'answered_at_client' => date(DATE_ATOM),
                    'client_elapsed_ms' => 12000,
                ];
            }
            $syncService = new \App\Services\AnswerSyncService();
            $syncHttp = $this->withSession(['participant_auth' => [
                    'logged_in' => true,
                    'peserta_id' => $pesertaId,
                    'username' => (string) $db->table('peserta')->select('username')
                        ->where('id', $pesertaId)->get()->getRowArray()['username'],
                    'credential_revision' => 1,
                ]])
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-CSRF-TOKEN' => csrf_hash(),
                    'X-CBT-Client-Id' => $clientUuid,
                    'X-CBT-Client-Generation' => '1',
                ])
                ->withBody(json_encode([
                    'base_server_revision' => 0,
                    'mutations' => $mutations,
                ], JSON_THROW_ON_ERROR))
                ->post('/api/attempt/' . $firstChildAttemptId . '/sync');
            $this->assertTrue($syncHttp->isOK(), 'Susulan Answer Sync HTTP response: ' . $syncHttp->response()->getBody());
            $syncEnvelope = json_decode($syncHttp->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $syncResult = [
                'ok' => (bool) ($syncEnvelope['ok'] ?? false),
                'data' => $syncEnvelope['data'] ?? [],
            ];
            $this->assertTrue((bool) ($syncResult['ok'] ?? false),
                'Susulan Answer Sync must succeed (HTTP ' . $syncHttp->response()->getStatusCode()
                . '): ' . json_encode($syncEnvelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $this->assertCount(3, $syncResult['data']['acks']);
            foreach ($syncResult['data']['acks'] as $ack) {
                $this->assertTrue((bool) $ack['accepted'], 'Every Susulan answer mutation must be accepted: ' . json_encode($ack));
            }
            $serverRevision = (int) $syncResult['data']['server_sync_revision'];
            $this->assertSame(3, $serverRevision);
            $this->assertSame(3, $db->table('attempt_answer_mutations')
                ->where('attempt_id', $firstChildAttemptId)->countAllResults());

            // Exact replay must return DUPLICATE_ACK without advancing the server revision.
            $replay = $syncService->sync(
                $pesertaId,
                $firstChildAttemptId,
                ['base_server_revision' => 0, 'mutations' => [$mutations[0]]],
                $clientUuid,
                1
            );
            $this->assertTrue((bool) ($replay['ok'] ?? false));
            $this->assertTrue((bool) $replay['data']['acks'][0]['accepted']);
            $this->assertSame('DUPLICATE_ACK', $replay['data']['acks'][0]['reason']);
            $this->assertSame($serverRevision, (int) $replay['data']['server_sync_revision']);

            // Reusing a mutation ID with a changed answer must fail closed.
            $conflictMutation = $mutations[0];
            $conflictMutation['answer_payload'] = ['selected' => 'B'];
            $conflict = $syncService->sync(
                $pesertaId,
                $firstChildAttemptId,
                ['base_server_revision' => $serverRevision, 'mutations' => [$conflictMutation]],
                $clientUuid,
                1
            );
            $this->assertTrue((bool) ($conflict['ok'] ?? false));
            $this->assertFalse((bool) $conflict['data']['acks'][0]['accepted']);
            $this->assertSame('IDEMPOTENCY_CONFLICT', $conflict['data']['acks'][0]['reason']);
            $this->assertSame($serverRevision, (int) $conflict['data']['server_sync_revision']);

            // Finalize through the participant service after all ACKs are durable.
            $finalizeKey = 'ci-finish-susulan-' . bin2hex(random_bytes(5));
            $finalizeService = new \App\Services\AttemptFinalizeService();
            $finishHttp = $this->withSession(['participant_auth' => [
                    'logged_in' => true,
                    'peserta_id' => $pesertaId,
                    'username' => (string) $db->table('peserta')->select('username')
                        ->where('id', $pesertaId)->get()->getRowArray()['username'],
                    'credential_revision' => 1,
                ]])
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-CSRF-TOKEN' => csrf_hash(),
                    'X-CBT-Client-Id' => $clientUuid,
                    'X-CBT-Client-Generation' => '1',
                    'Idempotency-Key' => $finalizeKey,
                ])
                ->withBody(json_encode([
                    'finish_reason' => 'SUBMIT',
                    'last_server_revision' => $serverRevision,
                ], JSON_THROW_ON_ERROR))
                ->post('/api/attempt/' . $firstChildAttemptId . '/finalize');
            $this->assertTrue($finishHttp->isOK(), 'Susulan FINALIZE HTTP response (' . $finishHttp->response()->getStatusCode() . '): ' . $finishHttp->response()->getBody());
            $finishEnvelope = json_decode($finishHttp->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $startedFinish = [
                'ok' => (bool) ($finishEnvelope['ok'] ?? false),
                'data' => $finishEnvelope['data'] ?? [],
            ];
            $this->assertTrue((bool) ($startedFinish['ok'] ?? false),
                'Started Susulan Attempt must finalize: ' . json_encode($startedFinish));
            $finishedAttempt = $db->table('attempt')->where('id', $firstChildAttemptId)->get()->getRowArray();
            $this->assertSame('FINISHED', $finishedAttempt['status']);
            $this->assertSame(0, $db->table('attempt_active_lock')
                ->where('attempt_id', $firstChildAttemptId)->countAllResults());
            $susulanSnapshot = $db->table('result_snapshot')->where('attempt_id', $firstChildAttemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertNotNull($susulanSnapshot);
            $this->assertSame('PSYCHOLOGY', $susulanSnapshot['result_type']);
            $this->assertSame(0, (int) $susulanSnapshot['is_final']);
            $this->assertSame(0, $db->table('official_result_pointer')
                ->where('attempt_id', $attemptId)->countAllResults());

            // Finalize replay with the same key and payload must be idempotent.
            $finalizeReplay = $finalizeService->finalize(
                $pesertaId,
                $firstChildAttemptId,
                ['finish_reason' => 'SUBMIT', 'last_server_revision' => $serverRevision],
                $finalizeKey,
                $clientUuid,
                1
            );
            $this->assertTrue((bool) ($finalizeReplay['ok'] ?? false));
            $this->assertSame('FINISHED', $finalizeReplay['data']['attempt_status']);
            $this->assertSame(1, $db->table('result_snapshot')->where('attempt_id', $firstChildAttemptId)->countAllResults());

            // Reusing the completed key for a different finish request must be rejected.
            $finalizeConflict = $finalizeService->finalize(
                $pesertaId,
                $firstChildAttemptId,
                ['finish_reason' => 'TIMEOUT', 'last_server_revision' => $serverRevision],
                $finalizeKey,
                $clientUuid,
                1
            );
            $this->assertFalse((bool) ($finalizeConflict['ok'] ?? false));
            $this->assertSame('IDEMPOTENCY_CONFLICT', $finalizeConflict['code'] ?? null);



            // Run the second Susulan through the real Preparation -> START -> Answer Sync -> Finalize path.
            $eligibleCandidates = $susulanService->candidates($jadwalId, []);
            $this->assertTrue((bool) $eligibleCandidates['data']['items'][0]['eligible']);
            $this->assertSame($firstChildAttemptId, (int) $eligibleCandidates['data']['items'][0]['supersede_attempt_id']);

            $stale = $susulanService->create(
                $jadwalId, $susulanPayload($attemptId),
                'ci-create-susulan-stale-' . bin2hex(random_bytes(4)), $actor
            );
            $this->assertFalse((bool) ($stale['ok'] ?? false));
            $this->assertSame('VALIDATION_FAILED', $stale['code'] ?? null);

            $secondKey = 'ci-create-susulan-2-' . bin2hex(random_bytes(4));
            $secondCreated = $susulanService->create(
                $jadwalId, $susulanPayload($firstChildAttemptId), $secondKey, $actor
            );
            $this->assertTrue((bool) ($secondCreated['ok'] ?? false),
                'SusulanService must create second replacement schedule: ' . json_encode($secondCreated));
            $secondSusulanId = (int) $secondCreated['item']['id'];
            $this->assertSame($jadwalId, (int) $secondCreated['item']['parent_jadwal_id']);
            $this->assertSame($firstChildAttemptId, (int) $secondCreated['item']['targets'][0]['supersede_attempt_id']);

            $preparedSecondSusulan = (new \App\Services\PsychologyPreparationService())->prepare(
                $secondSusulanId,
                ['scope' => 'ALL', 'force_rebuild' => false],
                'ci-psych-susulan-2-prepare-' . bin2hex(random_bytes(5)),
                $actor
            );
            $this->assertTrue((bool) ($preparedSecondSusulan['ok'] ?? false),
                'Psychology Preparation for second Susulan must complete: ' . json_encode($preparedSecondSusulan));
            $this->assertSame(1, (int) $preparedSecondSusulan['data']['ready']);
            $this->assertTrue((bool) $preparedSecondSusulan['data']['can_start']);

            $secondClientUuid = 'ci-start-client-2-' . bin2hex(random_bytes(8));
            $startedSecondSusulan = (new \App\Services\AttemptStartService())->start(
                $pesertaId,
                $secondSusulanId,
                ['agreement' => true, 'client_uuid' => $secondClientUuid, 'token' => ''],
                'ci-start-susulan-2-' . bin2hex(random_bytes(5))
            );
            $this->assertTrue((bool) ($startedSecondSusulan['ok'] ?? false),
                'AttemptStartService must start second Susulan Attempt: ' . json_encode($startedSecondSusulan));
            $secondChildAttemptId = (int) $startedSecondSusulan['data']['attempt_id'];
            $susulanAttemptIds[] = $secondChildAttemptId;
            $secondStartedAttempt = $db->table('attempt')->where('id', $secondChildAttemptId)->get()->getRowArray();
            $this->assertSame('ACTIVE', $secondStartedAttempt['status']);
            $this->assertSame($firstChildAttemptId, (int) $secondStartedAttempt['supersedes_attempt_id']);
            $this->assertSame('SUPERSEDED', $db->table('attempt')
                ->where('id', $firstChildAttemptId)->get()->getRowArray()['status']);
            $this->assertSame(0, $db->table('official_result_pointer')
                ->where('attempt_id', $firstChildAttemptId)->countAllResults());
            $this->assertSame($secondChildAttemptId, (int) $db->table('attempt_active_lock')
                ->where('peserta_id', $pesertaId)->get()->getRowArray()['attempt_id']);

            $secondAssignmentId = (int) $secondStartedAttempt['prepared_assignment_id'];
            $secondItems = $db->table('prepared_assignment_item')
                ->where('prepared_assignment_id', $secondAssignmentId)
                ->orderBy('sequence_no')->get()->getResultArray();
            $secondMutations = [];
            foreach ($secondItems as $secondItem) {
                $meta = json_decode((string) $secondItem['metadata_json'], true);
                $meta = is_array($meta) ? $meta : [];
                $responseMode = (string) ($meta['response_mode'] ?? '');
                $itemType = (string) ($meta['item_type'] ?? '');
                $answerPayload = $itemType === 'MOST_LEAST'
                    ? ['most' => 'A', 'least' => 'B']
                    : ($responseMode === 'TEXT'
                        ? ['text' => 'Jawaban tertulis Susulan kedua CI']
                        : ['selected' => 'A']);
                $secondMutations[] = [
                    'mutation_id' => 'ci-susulan-2-mut-' . (int) $secondItem['id'] . '-' . bin2hex(random_bytes(4)),
                    'item_id' => (int) $secondItem['id'],
                    'client_revision' => 1,
                    'answer_payload' => $answerPayload,
                    'is_flagged' => false,
                    'answered_at_client' => date(DATE_ATOM),
                    'client_elapsed_ms' => 12000,
                ];
            }
            $secondSync = $syncService->sync(
                $pesertaId,
                $secondChildAttemptId,
                ['base_server_revision' => 0, 'mutations' => $secondMutations],
                $secondClientUuid,
                1
            );
            $this->assertTrue((bool) ($secondSync['ok'] ?? false),
                'Second Susulan Answer Sync must succeed: ' . json_encode($secondSync));
            $this->assertCount(3, $secondSync['data']['acks']);
            foreach ($secondSync['data']['acks'] as $ack) {
                $this->assertTrue((bool) $ack['accepted'],
                    'Every second Susulan answer mutation must be accepted: ' . json_encode($ack));
            }
            $secondServerRevision = (int) $secondSync['data']['server_sync_revision'];
            $this->assertSame(3, $secondServerRevision);
            $this->assertSame(3, $db->table('attempt_answer_mutations')
                ->where('attempt_id', $secondChildAttemptId)->countAllResults());

            $secondFinalizeKey = 'ci-finish-susulan-2-' . bin2hex(random_bytes(5));
            $secondFinalize = $finalizeService->finalize(
                $pesertaId,
                $secondChildAttemptId,
                ['finish_reason' => 'SUBMIT', 'last_server_revision' => $secondServerRevision],
                $secondFinalizeKey,
                $secondClientUuid,
                1
            );
            $this->assertTrue((bool) ($secondFinalize['ok'] ?? false),
                'Second Susulan Attempt must finalize: ' . json_encode($secondFinalize));
            $secondFinishedAttempt = $db->table('attempt')->where('id', $secondChildAttemptId)->get()->getRowArray();
            $this->assertSame('FINISHED', $secondFinishedAttempt['status']);
            $this->assertSame(0, $db->table('attempt_active_lock')
                ->where('attempt_id', $secondChildAttemptId)->countAllResults());
            $this->assertNotNull($db->table('result_snapshot')->where('attempt_id', $secondChildAttemptId)
                ->get()->getRowArray());

            // Written responses require an explicit manual score before official finalization.
            $secondTextItem = null;
            foreach ($secondItems as $secondItem) {
                $meta = json_decode((string) $secondItem['metadata_json'], true);
                if (is_array($meta) && (string) ($meta['response_mode'] ?? '') === 'TEXT') {
                    $secondTextItem = $secondItem;
                    break;
                }
            }
            $this->assertNotNull($secondTextItem, 'Second Susulan fixture must include a written-response item.');
            $secondTextResponse = $db->table('attempt_response')
                ->where('attempt_id', $secondChildAttemptId)
                ->where('prepared_assignment_item_id', (int) $secondTextItem['id'])
                ->get()->getRowArray();
            $this->assertNotNull($secondTextResponse, 'Second Susulan written response must be persisted.');
            
            $secondManualCorrection = (new \App\Services\ManualOverrideService())->apply(
                (int) $secondTextResponse['id'],
                1,
                'CI fixture manual scoring for second Susulan',
                'ci-manual-susulan-2-' . bin2hex(random_bytes(6)),
                ['role' => 'ADMIN', 'user_id' => $managerUserId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit']
            );
            $this->assertTrue((bool) ($secondManualCorrection['ok'] ?? false),
                'Second Susulan manual scoring must complete: ' . json_encode($secondManualCorrection));

            $secondFinalizeReplay = $finalizeService->finalize(
                $pesertaId,
                $secondChildAttemptId,
                ['finish_reason' => 'SUBMIT', 'last_server_revision' => $secondServerRevision],
                $secondFinalizeKey,
                $secondClientUuid,
                1
            );
            $this->assertTrue((bool) ($secondFinalizeReplay['ok'] ?? false));
            $this->assertSame(2, $db->table('result_snapshot')
                ->where('attempt_id', $secondChildAttemptId)->countAllResults());

            $secondFinalizeConflict = $finalizeService->finalize(
                $pesertaId,
                $secondChildAttemptId,
                ['finish_reason' => 'TIMEOUT', 'last_server_revision' => $secondServerRevision],
                $secondFinalizeKey,
                $secondClientUuid,
                1
            );
            $this->assertFalse((bool) ($secondFinalizeConflict['ok'] ?? false));
            $this->assertSame('IDEMPOTENCY_CONFLICT', $secondFinalizeConflict['code'] ?? null);

            $rescore = (new \App\Services\RescoreService())->execute(
                $jadwalId,
                'ci-rescore-' . bin2hex(random_bytes(6)),
                ['role' => 'ADMIN', 'user_id' => 0, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit']
            );
            $this->assertTrue((bool) ($rescore['ok'] ?? false), 'Rescore service must complete: ' . json_encode($rescore));
            $this->assertSame(1, (int) $rescore['data']['rescored_count']);
            $this->assertCount(2, $susulanAttemptIds);
            $this->assertSame($susulanAttemptIds[1], (int) $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray()['attempt_id']);
            $supersededSnapshotCount = (int) $db->table('result_snapshot')
                ->where('attempt_id', $firstChildAttemptId)->countAllResults();
            // Superseding an Attempt must retain its immutable provisional history.
            $this->assertSame(1, $supersededSnapshotCount);
            $supersededSnapshot = $db->table('result_snapshot')->where('attempt_id', $firstChildAttemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertSame(0, (int) $supersededSnapshot['is_final']);
            $this->assertSame(0, $db->table('official_result_pointer')
                ->where('attempt_id', $firstChildAttemptId)->countAllResults());
            $latestActiveSnapshot = $db->table('result_snapshot')->where('attempt_id', $secondChildAttemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertSame(3, (int) $latestActiveSnapshot['snapshot_version']);
            $this->assertSame(0, (int) $latestActiveSnapshot['is_final']);

            $afterRescore = $db->table('result_snapshot')->where('attempt_id', $attemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertSame(4, (int) $afterRescore['snapshot_version']);
            $this->assertSame(0, (int) $afterRescore['is_final']);

            // Commit fixture data so independent PHPUnit worker processes can see it.
            $this->assertTrue($db->transCommit(), 'Could not commit the isolated service-race fixture.');
            $transactionCommitted = true;

            // OP-06: finalization takes the root lock first; correction and Rescore
            // queue behind it on separate PHP processes and must reject after FINAL.
            $raceResults = $this->raceFinalizationAgainstCorrectionAndRescore(
                $jadwalId,
                (int) $secondTextResponse['id'],
                $managerUserId
            );
            $finalized = $raceResults['finalize'];
            $manualRace = $raceResults['manual'];
            $rescoreRace = $raceResults['rescore'];
            $this->assertFalse((bool) ($manualRace['ok'] ?? false));
            $this->assertSame('RESULT_ALREADY_FINAL', $manualRace['code'] ?? null);
            $this->assertFalse((bool) ($rescoreRace['ok'] ?? false));
            $this->assertSame('RESULT_ALREADY_FINAL', $rescoreRace['code'] ?? null);
            $this->assertTrue((bool) ($finalized['ok'] ?? false), 'Manager finalization must complete: ' . json_encode($finalized));
            $this->assertTrue((bool) $finalized['data']['final']);
            $this->assertSame($susulanAttemptIds[1], (int) $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray()['attempt_id']);
            $finalActiveSnapshot = $db->table('result_snapshot')->where('attempt_id', $secondChildAttemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertSame(1, (int) $finalActiveSnapshot['is_final']);
            $this->assertSame('COMPLETE', $finalActiveSnapshot['scoring_status']);
            $this->assertSame($secondChildAttemptId, (int) $finalActiveSnapshot['attempt_id']);
            $this->assertSame(0, (int) $db->table('result_snapshot')->where('attempt_id', $attemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray()['is_final']);
            $this->assertSame('SUPERSEDED', $db->table('attempt')->where('id', $attemptId)->get()->getRowArray()['status']);
            $this->assertSame('SUPERSEDED', $db->table('attempt')->where('id', $firstChildAttemptId)->get()->getRowArray()['status']);
            $this->assertSame(2, $db->table('jadwal')->where('parent_jadwal_id', $jadwalId)
                ->where('results_finalized_at IS NOT NULL', null, false)->countAllResults());

            $finalSnapshot = $db->table('result_snapshot')->where('attempt_id', $secondChildAttemptId)
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertSame(4, (int) $finalSnapshot['snapshot_version']);
            $this->assertSame(1, (int) $finalSnapshot['is_final']);
            $this->assertSame('COMPLETE', $finalSnapshot['scoring_status']);

            $finalPointer = $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray();
            $latestSusulanSnapshot = $db->table('result_snapshot')
                ->where('attempt_id', $susulanAttemptIds[1])
                ->orderBy('snapshot_version', 'DESC')->get()->getRowArray();
            $this->assertSame($susulanAttemptIds[1], (int) $finalPointer['attempt_id']);
            $this->assertSame((int) $latestSusulanSnapshot['id'], (int) $finalPointer['result_snapshot_id']);
            $this->assertSame((int) $finalSnapshot['id'], (int) $finalPointer['result_snapshot_id']);

            // OP-06: once root/Susulan are FINAL, neither manual correction nor
            // Rescore may append a provisional snapshot or alter the official pointer.
            $finalSnapshotCountBeforeRejectedWrites = (int) $db->table('result_snapshot')
                ->where('attempt_id', $secondChildAttemptId)->countAllResults();
            $finalSnapshotPayloadBeforeRejectedWrites = (string) $finalSnapshot['payload_json'];
            $manualAfterFinal = (new \App\Services\ManualOverrideService())->apply(
                (int) $secondTextResponse['id'],
                1,
                'Must be rejected after FINAL',
                'ci-final-lock-' . bin2hex(random_bytes(6)),
                ['role' => 'ADMIN', 'user_id' => $managerUserId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit']
            );
            $this->assertFalse((bool) ($manualAfterFinal['ok'] ?? false));
            $this->assertSame('RESULT_ALREADY_FINAL', $manualAfterFinal['code'] ?? null);
            $rescoreAfterFinal = (new \App\Services\RescoreService())->execute(
                $jadwalId,
                'ci-rescore-final-' . bin2hex(random_bytes(6)),
                ['role' => 'ADMIN', 'user_id' => $managerUserId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit']
            );
            $this->assertFalse((bool) ($rescoreAfterFinal['ok'] ?? false));
            $this->assertSame('RESULT_ALREADY_FINAL', $rescoreAfterFinal['code'] ?? null);
            $finalSnapshotAfterRejectedWrites = $db->table('result_snapshot')
                ->where('id', (int) $finalSnapshot['id'])->get()->getRowArray();
            $this->assertSame($finalSnapshotPayloadBeforeRejectedWrites, (string) $finalSnapshotAfterRejectedWrites['payload_json']);
            $this->assertSame($finalSnapshotCountBeforeRejectedWrites, (int) $db->table('result_snapshot')
                ->where('attempt_id', $secondChildAttemptId)->countAllResults());
            $pointerAfterRejectedWrites = $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray();
            $this->assertSame((int) $finalSnapshot['id'], (int) $pointerAfterRejectedWrites['result_snapshot_id']);

            // OP-03 shares the same root Jadwal lock boundary; retain the independent
            // two-session lock probe while its full Live Edit request race is pending.
            $this->assertIndependentMariaDbSessionWaitsForScheduleLock($jadwalId);
        } finally {
            if (! $transactionCommitted) {
                $db->transRollback();
            }
        }
    }

    public function testLiveEditOnActiveAcademicAttemptPublishesMediaDelta(): void
    {
        $this->requireMariaDbIntegration();
        $db = Database::connect('tests');
        $db->transBegin();
        $committed = false;

        try {
            $token = bin2hex(random_bytes(6));
            $db->table('manager_users')->insert([
                'username' => 'ci-live-edit-' . $token,
                'nama' => 'Live Edit CI Manager',
                'password_hash' => password_hash('fixture-password', PASSWORD_DEFAULT),
                'role' => 'ADMIN', 'status' => 'ACTIVE',
            ]);
            $managerId = (int) $db->insertID();
            $db->table('mata_pelajaran')->insert([
                'kode_mapel' => 'CI-' . strtoupper($token),
                'nama_mapel' => 'Live Edit Fixture',
                'status' => 'ACTIVE',
            ]);
            $mapelId = (int) $db->insertID();
            $db->table('rombel')->insert([
                'tingkat' => 7, 'kode_rombel' => 'LE' . random_int(1000, 9999),
                'display_name' => 'Live Edit Fixture', 'status' => 'ACTIVE',
            ]);
            $rombelId = (int) $db->insertID();
            $db->table('peserta')->insert([
                'nisn' => 'LE' . $token, 'nama' => 'Live Edit Participant',
                'jenis_kelamin' => 'L', 'rombel_id' => $rombelId, 'status' => 'ACTIVE',
            ]);
            $participantId = (int) $db->insertID();
            $db->table('kegiatan')->insert([
                'nama' => 'Live Edit Academic Fixture', 'jenis' => 'AKADEMIK',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GANJIL', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();
            $db->table('peserta_kegiatan')->insert([
                'kegiatan_id' => $kegiatanId, 'peserta_id' => $participantId,
                'nisn_snapshot' => 'LE-' . $token, 'nama_snapshot' => 'Live Edit Participant',
                'jenis_kelamin_snapshot' => 'L', 'rombel_snapshot' => '7-LE',
                'assignment_source' => 'UNKNOWN',
            ]);
            $membershipId = (int) $db->insertID();

            $db->table('bank_soal')->insert([
                'kegiatan_id' => $kegiatanId, 'mapel_id' => $mapelId, 'tingkat' => 7,
                'nama_bank' => 'Live Edit READY Bank', 'status' => 'READY', 'version_no' => 1,
                'fingerprint' => hash('sha256', 'live-edit-bank-' . $token),
                'created_by' => $managerId,
            ]);
            $bankId = (int) $db->insertID();
            $db->table('bank_type_config')->insert([
                'bank_soal_id' => $bankId, 'question_type' => 'PG',
                'question_count' => 1, 'option_count' => 2, 'weight_percent' => 100,
                'shuffle_questions' => 0, 'shuffle_options' => 0,
            ]);

            $db->table('media_assets')->insert([
                'storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/' . bin2hex(random_bytes(20)) . '.png',
                'mime_type' => 'image/png', 'size_bytes' => 1,
                'sha256' => hash('sha256', 'live-edit-old-' . $token),
                'status' => 'ACTIVE',
            ]);
            $oldMediaId = (int) $db->insertID();
            $db->table('media_assets')->insert([
                'storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/' . bin2hex(random_bytes(20)) . '.png',
                'mime_type' => 'image/png', 'size_bytes' => 1,
                'sha256' => hash('sha256', 'live-edit-new-' . $token),
                'status' => 'ACTIVE',
            ]);
            $newMediaId = (int) $db->insertID();

            $db->table('soal')->insert([
                'bank_soal_id' => $bankId, 'stable_key' => 'live-edit-' . $token,
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 1,
            ]);
            $questionId = (int) $db->insertID();
            $db->table('soal_revision')->insert([
                'soal_id' => $questionId, 'revision_no' => 1, 'question_type' => 'PG',
                'question_html' => 'Question before Live Edit [[media:' . $oldMediaId . ']]',
                'max_point' => 1, 'change_kind' => 'INITIAL',
            ]);
            $oldRevisionId = (int) $db->insertID();
            $db->table('soal_opsi')->insertBatch([
                ['soal_revision_id' => $oldRevisionId, 'option_key' => 'A', 'content_html' => 'Option A', 'is_correct' => 1, 'sort_order' => 1],
                ['soal_revision_id' => $oldRevisionId, 'option_key' => 'B', 'content_html' => 'Option B', 'is_correct' => 0, 'sort_order' => 2],
            ]);
            $db->table('soal_revision_media')->insert([
                'soal_revision_id' => $oldRevisionId, 'media_asset_id' => $oldMediaId,
                'media_role' => 'QUESTION', 'sort_order' => 1,
            ]);

            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId, 'bank_soal_id' => $bankId,
                'jenis_jadwal' => 'MAIN', 'mulai_at' => date('Y-m-d H:i:s'),
                'batas_mulai_at' => date('Y-m-d H:i:s'), 'durasi_seconds' => 3600,
                'access_state' => 'BUKA',
            ]);
            $jadwalId = (int) $db->insertID();

            $assignments = [];
            foreach ([1, 2] as $sequence) {
                $db->table('prepared_assignment')->insert([
                    'generated_for_jadwal_id' => $jadwalId,
                    'peserta_kegiatan_id' => $membershipId,
                    'assignment_seq' => $sequence, 'status' => 'READY',
                    'used_at' => $sequence === 1 ? date('Y-m-d H:i:s') : date('Y-m-d H:i:s', time() - 60),
                ]);
                $assignmentId = (int) $db->insertID();
                $db->table('prepared_assignment_media')->insert([
                    'prepared_assignment_id' => $assignmentId,
                    'media_asset_id' => $oldMediaId, 'is_critical' => 1, 'prefetch_order' => 1,
                ]);
                $db->table('prepared_assignment_item')->insert([
                    'prepared_assignment_id' => $assignmentId, 'sequence_no' => 1,
                    'soal_id' => $questionId, 'soal_revision_id' => $oldRevisionId,
                    'option_order_json' => '["A","B"]', 'metadata_json' => '{"weight_percent":100}',
                ]);
                $assignments[$sequence] = ['id' => $assignmentId, 'item_id' => (int) $db->insertID()];
            }

            $clientUuid = 'ci-live-edit-client-' . $token;
            $db->table('attempt')->insert([
                'peserta_id' => $participantId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $assignments[1]['id'], 'attempt_no' => 1,
                'status' => 'ACTIVE', 'client_uuid' => $clientUuid, 'client_generation' => 1,
                'server_sync_revision' => 1, 'start_at' => date('Y-m-d H:i:s'),
                'deadline_at' => date('Y-m-d H:i:s', time() + 3600),
                'duration_seconds_snapshot' => 3600, 'nama_snapshot' => 'Live Edit Participant',
                'rombel_snapshot' => '7-LE',
            ]);
            $activeAttemptId = (int) $db->insertID();
            $db->table('attempt')->insert([
                'peserta_id' => $participantId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $assignments[2]['id'], 'attempt_no' => 2,
                'status' => 'FINISHED', 'client_uuid' => 'ci-live-edit-historical-' . $token,
                'start_at' => date('Y-m-d H:i:s', time() - 3600),
                'finish_at' => date('Y-m-d H:i:s', time() - 60),
                'deadline_at' => date('Y-m-d H:i:s', time() - 1),
                'duration_seconds_snapshot' => 3600, 'nama_snapshot' => 'Historical Participant',
                'rombel_snapshot' => '7-LE',
            ]);
            $historicalAttemptId = (int) $db->insertID();

            $this->assertTrue($db->transCommit(), 'Could not commit Live Edit fixture.');
            $committed = true;

            $payload = [
                'expected_revision' => 1,
                'change_kind' => 'CONTENT',
                'change_note' => 'Add image while participant Attempt is ACTIVE',
                'revision' => [
                    'expected_revision' => 1,
                    'question_type' => 'PG',
                    'question_text' => 'Question after Live Edit [[media:' . $newMediaId . ']]',
                    'stimulus_text' => '',
                    'max_point' => 1,
                    'correct_key' => 'A',
                    'options' => [
                        ['text' => 'Option A'],
                        ['text' => 'Option B'],
                    ],
                ],
            ];
            $race = $this->raceLiveEditAgainstActiveAttempt(
                $activeAttemptId, $bankId, $questionId, $payload, $managerId
            );
            $this->assertTrue((bool) ($race['ok'] ?? false),
                'Live Edit service must complete after the active Attempt lock is released: ' . json_encode($race));
            $this->assertSame(2, (int) $race['data']['revision_no']);
            $this->assertSame(1, (int) $race['data']['active_attempt_count']);

            $activeItem = $db->table('prepared_assignment_item')->where('id', $assignments[1]['item_id'])->get()->getRowArray();
            $historicalItem = $db->table('prepared_assignment_item')->where('id', $assignments[2]['item_id'])->get()->getRowArray();
            $this->assertSame(2, (int) $db->table('soal')->where('id', $questionId)->get()->getRowArray()['current_revision_no']);
            $this->assertSame(2, (int) $db->table('soal_revision')->where('soal_id', $questionId)->countAllResults());
            $this->assertNotSame($oldRevisionId, (int) $activeItem['soal_revision_id']);
            $this->assertSame($oldRevisionId, (int) $historicalItem['soal_revision_id'],
                'Finished Attempt assignment must retain its historical scoring revision.');
            $this->assertSame(1, $db->table('prepared_assignment_media')
                ->where('prepared_assignment_id', $assignments[2]['id'])->where('media_asset_id', $oldMediaId)->countAllResults());
            $this->assertSame(0, $db->table('prepared_assignment_media')
                ->where('prepared_assignment_id', $assignments[2]['id'])->where('media_asset_id', $newMediaId)->countAllResults());

            $bootstrap = (new \App\Services\AttemptBootstrapService())->bootstrap(
                $participantId, $activeAttemptId, $clientUuid, 1
            );
            $this->assertTrue((bool) ($bootstrap['ok'] ?? false),
                'Active Attempt bootstrap must succeed after Live Edit: ' . json_encode($bootstrap));
            $this->assertStringContainsString('Question after Live Edit', $bootstrap['data']['package']['items'][0]['question_text']);
            $bootstrapMediaIds = array_map(static fn(array $row): int => (int) $row['id'], $bootstrap['data']['media_manifest']);
            $this->assertContains($newMediaId, $bootstrapMediaIds);
            $this->assertNotContains($oldMediaId, $bootstrapMediaIds);

            $status = (new \App\Services\AttemptRuntimeService())->status(
                $participantId, $activeAttemptId, $clientUuid, 1, 1
            );
            $this->assertTrue((bool) ($status['ok'] ?? false));
            $this->assertSame(2, (int) $status['data']['server_sync_revision']);
            $this->assertCount(1, $status['data']['revision_changes']);
            $delta = $status['data']['revision_changes'][0];
            $this->assertSame($assignments[1]['item_id'], (int) $delta['item_id']);
            $this->assertSame((int) $activeItem['soal_revision_id'], (int) $delta['revision_id']);
            $deltaMediaIds = array_map(static fn(array $row): int => (int) $row['id'], $delta['media_manifest']);
            $this->assertContains($newMediaId, $deltaMediaIds);
            $this->assertSame($activeAttemptId, (int) $db->table('attempt_live_edit_revision')
                ->where('attempt_id', $activeAttemptId)->get()->getRowArray()['attempt_id']);
            $this->assertSame(1, $db->table('attempt_live_edit_revision')
                ->where('attempt_id', $activeAttemptId)->where('server_sync_revision', 2)->countAllResults());
            $this->assertSame('FINISHED', $db->table('attempt')->where('id', $historicalAttemptId)->get()->getRowArray()['status']);
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function raceLiveEditAgainstActiveAttempt(
        int $attemptId,
        int $bankId,
        int $questionId,
        array $payload,
        int $actorId
    ): array {
        $locker = Database::connect('tests', false);
        $locker->transBegin();
        $locked = $locker->query('SELECT id FROM attempt WHERE id = ? FOR UPDATE', [$attemptId])->getRowArray();
        $this->assertNotNull($locked, 'Active Attempt must exist before the Live Edit service race.');

        $token = bin2hex(random_bytes(8));
        $started = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cbt-hero-live-edit-' . $token . '.started';
        $result = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cbt-hero-live-edit-' . $token . '.result.json';
        $log = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cbt-hero-live-edit-' . $token . '.stdout.log';
        $error = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cbt-hero-live-edit-' . $token . '.stderr.log';
        $environment = getenv();
        $environment['CBT_HERO_CONCURRENCY_ACTION'] = 'live_edit';
        $environment['CBT_HERO_CONCURRENCY_STARTED_FILE'] = $started;
        $environment['CBT_HERO_CONCURRENCY_RESULT_FILE'] = $result;
        $environment['CBT_HERO_LIVE_EDIT_BANK_ID'] = (string) $bankId;
        $environment['CBT_HERO_LIVE_EDIT_QUESTION_ID'] = (string) $questionId;
        $environment['CBT_HERO_LIVE_EDIT_PAYLOAD'] = json_encode($payload, JSON_THROW_ON_ERROR);
        $environment['CBT_HERO_CONCURRENCY_ACTOR_ID'] = (string) $actorId;

        $command = [
            PHP_BINARY,
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phpunit',
            '-c', 'phpunit.dist.xml', '--no-coverage', '--filter', 'testOperationalConcurrencyWorker',
        ];
        $pipes = [];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'w'],
            2 => ['file', $error, 'w'],
        ], $pipes, dirname(__DIR__, 2), $environment);
        $this->assertIsResource($process, 'Could not start Live Edit service worker.');
        fclose($pipes[0]);

        try {
            for ($i = 0; $i < 200 && !is_file($started); $i++) usleep(50000);
            $this->assertFileExists($started, 'Live Edit worker did not reach its service call.');
            usleep(350000);
            $status = proc_get_status($process);
            $this->assertTrue($status['running'], 'Live Edit must wait for the ACTIVE Attempt row lock.');
            $this->assertTrue($locker->transCommit(), 'Could not release ACTIVE Attempt row lock.');
            $exitCode = proc_close($process);
            $process = null;
            $this->assertSame(0, $exitCode,
                'Live Edit worker failed: ' . (is_file($log) ? file_get_contents($log) : '')
                . (is_file($error) ? file_get_contents($error) : ''));
            $this->assertFileExists($result, 'Live Edit worker did not return a result.');
            $decoded = json_decode((string) file_get_contents($result), true);
            $this->assertIsArray($decoded);
            return $decoded;
        } finally {
            if (is_resource($process)) {
                $locker->transRollback();
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    /**
     * Child PHPUnit entrypoint used only by the disposable MariaDB concurrency test.
     * Each invocation runs one real application service in its own PHP process/session.
     */
    public function testOperationalConcurrencyWorker(): void
    {
        $this->requireMariaDbIntegration();
        $action = (string) (getenv('CBT_HERO_CONCURRENCY_ACTION') ?: '');
        if ($action === '') {
            $this->markTestSkipped('Worker entrypoint is only used by the service-race parent test.');
        }

        $startedPath = (string) getenv('CBT_HERO_CONCURRENCY_STARTED_FILE');
        $resultPath = (string) getenv('CBT_HERO_CONCURRENCY_RESULT_FILE');
        $jadwalId = (int) getenv('CBT_HERO_CONCURRENCY_JADWAL_ID');
        $responseId = (int) getenv('CBT_HERO_CONCURRENCY_RESPONSE_ID');
        $actorId = (int) getenv('CBT_HERO_CONCURRENCY_ACTOR_ID');
        $key = (string) getenv('CBT_HERO_CONCURRENCY_IDEMPOTENCY_KEY');
        $actor = ['role' => 'ADMIN', 'user_id' => $actorId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit concurrency'];

        $this->assertNotSame('', $startedPath);
        $this->assertNotSame('', $resultPath);
        file_put_contents($startedPath, 'started', LOCK_EX);

        if ($action === 'finalize') {
            $result = (new \App\Services\ResultFinalizationService())->finalize($jadwalId, $key, $actor);
        } elseif ($action === 'manual') {
            $result = (new \App\Services\ManualOverrideService())->apply(
                $responseId, 1, 'Concurrent correction must lose to finalization', $key, $actor
            );
        } elseif ($action === 'rescore') {
            $result = (new \App\Services\RescoreService())->execute($jadwalId, $key, $actor);
        } elseif ($action === 'live_edit') {
            $payload = json_decode((string) getenv('CBT_HERO_LIVE_EDIT_PAYLOAD'), true);
            $result = (new \App\Services\QuestionLiveEditService())->revise(
                (int) getenv('CBT_HERO_LIVE_EDIT_BANK_ID'),
                (int) getenv('CBT_HERO_LIVE_EDIT_QUESTION_ID'),
                is_array($payload) ? $payload : [],
                $actor
            );
        } else {
            $this->fail('Unsupported concurrency worker action: ' . $action);
            return;
        }

        file_put_contents($resultPath, json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), LOCK_EX);
        $this->assertIsArray($result);
    }

    /**
     * Queue three real service calls behind one held root Jadwal lock.
     * Finalization is started first; ManualOverride and Rescore must observe FINAL.
     */
    private function raceFinalizationAgainstCorrectionAndRescore(
        int $jadwalId,
        int $responseId,
        int $actorId
    ): array {
        $locker = Database::connect('tests', false);
        $locker->transBegin();
        $locked = $locker->query('SELECT id FROM jadwal WHERE id = ? FOR UPDATE', [$jadwalId])->getRowArray();
        $this->assertNotNull($locked, 'Root Jadwal must exist before the service race.');

        $workers = [];
        $released = false;
        try {
            $workers['finalize'] = $this->startConcurrencyWorker('finalize', $jadwalId, $responseId, $actorId);
            usleep(250000);
            $workers['manual'] = $this->startConcurrencyWorker('manual', $jadwalId, $responseId, $actorId);
            usleep(250000);
            $workers['rescore'] = $this->startConcurrencyWorker('rescore', $jadwalId, $responseId, $actorId);
            usleep(250000);

            $this->assertTrue($locker->transCommit(), 'Could not release root Jadwal lock for service race.');
            $released = true;

            $results = [];
            foreach ($workers as $name => $worker) {
                $exitCode = proc_close($worker['process']);
                $workers[$name]['process'] = null;
                $this->assertSame(
                    0,
                    $exitCode,
                    'Concurrency worker ' . $name . ' failed: ' . (is_file($worker['log']) ? file_get_contents($worker['log']) : '')
                        . (is_file($worker['error']) ? file_get_contents($worker['error']) : '')
                );
                $this->assertFileExists($worker['result']);
                $decoded = json_decode((string) file_get_contents($worker['result']), true);
                $this->assertIsArray($decoded, 'Worker ' . $name . ' did not return JSON result.');
                $results[$name] = $decoded;
            }

            $this->assertTrue((bool) ($results['finalize']['ok'] ?? false),
                'Finalization must win the queued root lock: ' . json_encode($results['finalize']));
            return $results;
        } finally {
            if (! $released) $locker->transRollback();
            foreach ($workers as $worker) {
                if (is_resource($worker['process'] ?? null)) {
                    proc_terminate($worker['process']);
                    proc_close($worker['process']);
                }
            }
        }
    }

    private function startConcurrencyWorker(
        string $action,
        int $jadwalId,
        int $responseId,
        int $actorId
    ): array {
        $token = bin2hex(random_bytes(8));
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cbt-hero-race-' . $token;
        $started = $base . '.started';
        $result = $base . '.result.json';
        $log = $base . '.stdout.log';
        $error = $base . '.stderr.log';
        $environment = getenv();
        $environment['CBT_HERO_CONCURRENCY_ACTION'] = $action;
        $environment['CBT_HERO_CONCURRENCY_STARTED_FILE'] = $started;
        $environment['CBT_HERO_CONCURRENCY_RESULT_FILE'] = $result;
        $environment['CBT_HERO_CONCURRENCY_JADWAL_ID'] = (string) $jadwalId;
        $environment['CBT_HERO_CONCURRENCY_RESPONSE_ID'] = (string) $responseId;
        $environment['CBT_HERO_CONCURRENCY_ACTOR_ID'] = (string) $actorId;
        $environment['CBT_HERO_CONCURRENCY_IDEMPOTENCY_KEY'] = 'ci-race-' . $action . '-' . $token;

        $command = [
            PHP_BINARY,
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phpunit',
            '-c', 'phpunit.dist.xml', '--no-coverage', '--filter', 'testOperationalConcurrencyWorker',
        ];
        $pipes = [];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'w'],
            2 => ['file', $error, 'w'],
        ], $pipes, dirname(__DIR__, 2), $environment);
        $this->assertIsResource($process, 'Could not start ' . $action . ' service worker.');
        fclose($pipes[0]);

        for ($attempt = 0; $attempt < 200 && ! is_file($started); $attempt++) {
            usleep(50000);
        }
        $this->assertFileExists($started, 'Worker ' . $action . ' did not reach its service call.');
        return compact('process', 'started', 'result', 'log', 'error');
    }

    /**
     * Proves InnoDB row-lock serialization with two genuinely independent sessions.
     * The worker must remain blocked until this connection commits its root Jadwal lock.
     */
    private function assertIndependentMariaDbSessionWaitsForScheduleLock(int $jadwalId): void
    {
        $this->requireMariaDbIntegration();
        $locker = Database::connect('tests', false);
        $locker->transBegin();
        $locked = $locker->query(
            'SELECT id FROM jadwal WHERE id = ? FOR UPDATE',
            [$jadwalId]
        )->getRowArray();
        $this->assertNotNull($locked, 'Concurrency fixture root Jadwal must exist.');

        $command = [PHP_BINARY, __DIR__ . '/mariadb_schedule_lock_worker.php', (string) $jadwalId];
        $pipes = [];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, dirname(__DIR__, 2), getenv());

        $this->assertIsResource($process, 'Could not start the independent MariaDB lock worker.');
        fclose($pipes[0]);

        try {
            $started = fgets($pipes[1]);
            $this->assertSame("STARTED\n", $started, 'Independent DB worker did not start.');

            // The worker has announced startup and now attempts the same FOR UPDATE.
            usleep(350000);
            $status = proc_get_status($process);
            $this->assertTrue(
                $status['running'],
                'Second MariaDB session should still be blocked by the first session lock.'
            );

            $this->assertTrue($locker->transCommit(), 'Could not release the root Jadwal lock.');
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            $process = null;

            $this->assertSame(0, $exitCode, 'Independent DB worker failed: ' . $error);
            $this->assertStringContainsString("ACQUIRED\n", $output);
        } finally {
            if (is_resource($process)) {
                $locker->transRollback();
                foreach ([1, 2] as $pipe) {
                    if (isset($pipes[$pipe]) && is_resource($pipes[$pipe])) fclose($pipes[$pipe]);
                }
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    public function testDedicatedDatabaseSupportsTransactionalRollback(): void
    {
        $this->requireMariaDbIntegration();
        $db = Database::connect('tests');
        $db->query('CREATE TEMPORARY TABLE cbt_hero_transaction_probe (id INT NOT NULL PRIMARY KEY)');

        $db->transBegin();
        $db->table('cbt_hero_transaction_probe')->insert(['id' => 1]);
        $db->transRollback();

        $count = (int) $db->query('SELECT COUNT(*) AS total FROM cbt_hero_transaction_probe')->getRow()->total;
        $db->query('DROP TEMPORARY TABLE cbt_hero_transaction_probe');
        $this->assertSame(0, $count);
    }

    public function testOperationalLiveEditPublishesMediaDeltaOnlyToActiveAssignments(): void
    {
        $this->requireMariaDbIntegration();
        $db = Database::connect('tests');
        $db->transBegin();

        try {
            $suffix = bin2hex(random_bytes(6));
            $db->table('kegiatan')->insert([
                'nama' => 'OP03 Live Edit ' . $suffix, 'jenis' => 'AKADEMIK',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GANJIL', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();
            $db->table('mata_pelajaran')->insert([
                'kode_mapel' => 'OP03-' . strtoupper($suffix), 'nama_mapel' => 'OP03 Fixture',
                'status' => 'ACTIVE',
            ]);
            $mapelId = (int) $db->insertID();
            $db->table('rombel')->insert([
                'tingkat' => 7, 'kode_rombel' => 'O' . strtoupper(substr($suffix, 0, 8)),
                'display_name' => 'OP03 Fixture', 'status' => 'ACTIVE',
            ]);
            $rombelId = (int) $db->insertID();
            $db->table('peserta')->insert([
                'nisn' => 'OP03-' . $suffix, 'nama' => 'OP03 Participant',
                'jenis_kelamin' => 'L', 'rombel_id' => $rombelId, 'status' => 'ACTIVE',
            ]);
            $pesertaId = (int) $db->insertID();
            $db->table('peserta_kegiatan')->insert([
                'kegiatan_id' => $kegiatanId, 'peserta_id' => $pesertaId,
                'nisn_snapshot' => 'OP03-' . $suffix, 'nama_snapshot' => 'OP03 Participant',
                'jenis_kelamin_snapshot' => 'L', 'rombel_snapshot' => '7-OP03',
                'assignment_source' => 'UNKNOWN',
            ]);
            $membershipId = (int) $db->insertID();

            $db->table('bank_soal')->insert([
                'kegiatan_id' => $kegiatanId, 'mapel_id' => $mapelId, 'tingkat' => 7,
                'nama_bank' => 'OP03 Bank ' . $suffix, 'status' => 'READY',
            ]);
            $bankId = (int) $db->insertID();
            $db->table('bank_type_config')->insert([
                'bank_soal_id' => $bankId, 'question_type' => 'PG',
                'question_count' => 1, 'option_count' => 2, 'weight_percent' => 100,
            ]);
            $db->table('soal')->insert([
                'bank_soal_id' => $bankId, 'stable_key' => 'op03-' . $suffix,
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 1,
            ]);
            $questionId = (int) $db->insertID();

            $db->table('media_assets')->insert([
                'storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/op03-old-' . $suffix . '.png',
                'mime_type' => 'image/png', 'size_bytes' => 1,
                'sha256' => hash('sha256', 'op03-old-' . $suffix), 'status' => 'ACTIVE',
            ]);
            $oldMediaId = (int) $db->insertID();
            $db->table('media_assets')->insert([
                'storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/op03-new-' . $suffix . '.png',
                'mime_type' => 'image/png', 'size_bytes' => 1,
                'sha256' => hash('sha256', 'op03-new-' . $suffix), 'status' => 'ACTIVE',
            ]);
            $newMediaId = (int) $db->insertID();

            $db->table('soal_revision')->insert([
                'soal_id' => $questionId, 'revision_no' => 1, 'question_type' => 'PG',
                'question_html' => 'Initial question [[media:' . $oldMediaId . ']]',
                'max_point' => 1, 'change_kind' => 'INITIAL',
            ]);
            $oldRevisionId = (int) $db->insertID();
            $db->table('soal_opsi')->insertBatch([
                ['soal_revision_id' => $oldRevisionId, 'option_key' => 'A', 'content_html' => 'Option A', 'is_correct' => 1, 'sort_order' => 1],
                ['soal_revision_id' => $oldRevisionId, 'option_key' => 'B', 'content_html' => 'Option B', 'is_correct' => 0, 'sort_order' => 2],
            ]);
            $db->table('soal_revision_media')->insert([
                'soal_revision_id' => $oldRevisionId, 'media_asset_id' => $oldMediaId,
                'media_role' => 'QUESTION', 'sort_order' => 1,
            ]);

            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId, 'bank_soal_id' => $bankId,
                'jenis_jadwal' => 'MAIN', 'mulai_at' => date('Y-m-d H:i:s'),
                'batas_mulai_at' => date('Y-m-d H:i:s'), 'durasi_seconds' => 3600,
                'access_state' => 'BUKA',
            ]);
            $jadwalId = (int) $db->insertID();

            $db->table('prepared_assignment')->insert([
                'generated_for_jadwal_id' => $jadwalId, 'peserta_kegiatan_id' => $membershipId,
                'assignment_seq' => 1, 'status' => 'READY', 'used_at' => date('Y-m-d H:i:s'),
            ]);
            $activeAssignmentId = (int) $db->insertID();
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $activeAssignmentId, 'sequence_no' => 1,
                'soal_id' => $questionId, 'soal_revision_id' => $oldRevisionId,
                'option_order_json' => '["A","B"]', 'metadata_json' => '{}',
            ]);
            $activeItemId = (int) $db->insertID();
            $db->table('prepared_assignment_media')->insert([
                'prepared_assignment_id' => $activeAssignmentId, 'media_asset_id' => $oldMediaId,
                'is_critical' => 1, 'prefetch_order' => 1,
            ]);
            $clientUuid = 'op03-client-' . $suffix;
            $db->table('attempt')->insert([
                'peserta_id' => $pesertaId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $activeAssignmentId, 'attempt_no' => 1,
                'status' => 'ACTIVE', 'client_uuid' => $clientUuid, 'client_generation' => 1,
                'start_at' => date('Y-m-d H:i:s'), 'deadline_at' => date('Y-m-d H:i:s', time() + 3600),
                'duration_seconds_snapshot' => 3600, 'server_sync_revision' => 1,
                'nama_snapshot' => 'OP03 Participant', 'rombel_snapshot' => '7-OP03',
            ]);
            $activeAttemptId = (int) $db->insertID();

            // A historical FINISHED assignment must retain its pinned revision and media allowlist.
            $db->table('prepared_assignment')->insert([
                'generated_for_jadwal_id' => $jadwalId, 'peserta_kegiatan_id' => $membershipId,
                'assignment_seq' => 2, 'status' => 'READY', 'used_at' => date('Y-m-d H:i:s'),
            ]);
            $historicalAssignmentId = (int) $db->insertID();
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $historicalAssignmentId, 'sequence_no' => 1,
                'soal_id' => $questionId, 'soal_revision_id' => $oldRevisionId,
                'option_order_json' => '["A","B"]', 'metadata_json' => '{}',
            ]);
            $db->table('prepared_assignment_media')->insert([
                'prepared_assignment_id' => $historicalAssignmentId, 'media_asset_id' => $oldMediaId,
                'is_critical' => 1, 'prefetch_order' => 1,
            ]);
            $db->table('attempt')->insert([
                'peserta_id' => $pesertaId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $historicalAssignmentId, 'attempt_no' => 2,
                'status' => 'FINISHED', 'client_uuid' => 'op03-history-' . $suffix,
                'start_at' => date('Y-m-d H:i:s', time() - 7200),
                'finish_at' => date('Y-m-d H:i:s', time() - 3600),
                'deadline_at' => date('Y-m-d H:i:s', time() - 3600),
                'duration_seconds_snapshot' => 3600, 'nama_snapshot' => 'OP03 Participant',
                'rombel_snapshot' => '7-OP03',
            ]);

            $liveEdit = (new \\App\\Services\\QuestionLiveEditService())->revise(
                $bankId,
                $questionId,
                [
                    'expected_revision' => 1, 'change_kind' => 'CONTENT',
                    'change_note' => 'OP-03 media delta integration fixture',
                    'revision' => [
                        'expected_revision' => 1, 'question_type' => 'PG',
                        'question_text' => 'Updated question [[media:' . $newMediaId . ']]',
                        'max_point' => '1',
                        'options' => [
                            ['text' => 'Option A'], ['text' => 'Option B'],
                        ],
                        'correct_key' => 'A',
                    ],
                ],
                ['user_id' => 0, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit OP03']
            );
            $this->assertTrue((bool) ($liveEdit['ok'] ?? false),
                'Live Edit service must publish a media revision: ' . json_encode($liveEdit));
            $newRevisionId = (int) $liveEdit['data']['revision_id'];

            $activePin = $db->table('prepared_assignment_item')->select('soal_revision_id')
                ->where('id', $activeItemId)->get()->getRowArray();
            $this->assertSame($newRevisionId, (int) $activePin['soal_revision_id']);
            $historicalPin = $db->table('prepared_assignment_item')->select('soal_revision_id')
                ->where('prepared_assignment_id', $historicalAssignmentId)->get()->getRowArray();
            $this->assertSame($oldRevisionId, (int) $historicalPin['soal_revision_id']);
            $this->assertSame(0, $db->table('prepared_assignment_media')
                ->where('prepared_assignment_id', $historicalAssignmentId)
                ->where('media_asset_id', $newMediaId)->countAllResults());
            $this->assertSame(1, $db->table('prepared_assignment_media')
                ->where('prepared_assignment_id', $activeAssignmentId)
                ->where('media_asset_id', $newMediaId)->countAllResults());

            $attempt = $db->table('attempt')->where('id', $activeAttemptId)->get()->getRowArray();
            $delta = (new \\App\\Services\\AttemptRuntimeService())->revisions(
                $pesertaId, $activeAttemptId, $clientUuid, 1, 1
            );
            $this->assertTrue((bool) ($delta['ok'] ?? false),
                'Active Attempt must receive Live Edit delta: ' . json_encode($delta));
            $this->assertSame(2, (int) $delta['data']['server_sync_revision']);
            $this->assertCount(1, $delta['data']['revision_changes']);
            $change = $delta['data']['revision_changes'][0];
            $this->assertSame($newRevisionId, (int) $change['revision_id']);
            $this->assertCount(1, $change['media_manifest']);
            $this->assertSame($newMediaId, (int) $change['media_manifest'][0]['id']);
            $this->assertStringContainsString(
                '/api/attempt/' . $activeAttemptId . '/media/' . $newMediaId,
                (string) $change['media_manifest'][0]['url']
            );

            $bootstrap = (new \\App\\Services\\AttemptBootstrapService())->bootstrap(
                $pesertaId, $activeAttemptId, $clientUuid, 1
            );
            $this->assertTrue((bool) ($bootstrap['ok'] ?? false),
                'Active Attempt bootstrap must expose the updated manifest: ' . json_encode($bootstrap));
            $this->assertCount(1, $bootstrap['data']['media_manifest']);
            $this->assertSame($newMediaId, (int) $bootstrap['data']['media_manifest'][0]['id']);

            $ownedMedia = (new \\App\\Services\\AttemptBootstrapService())->media(
                $pesertaId, $activeAttemptId, $newMediaId
            );
            $this->assertTrue((bool) ($ownedMedia['ok'] ?? false));
            $oldMedia = (new \\App\\Services\\AttemptBootstrapService())->media(
                $pesertaId, $activeAttemptId, $oldMediaId
            );
            $this->assertFalse((bool) ($oldMedia['ok'] ?? false));
            $this->assertSame(404, (int) $oldMedia['status']);
            $this->assertSame(1, (int) $attempt['server_sync_revision']);

            $this->assertTrue($db->transStatus(), 'OP-03 fixture transaction must remain healthy.');
        } finally {
            $db->transRollback();
        }
    }

}