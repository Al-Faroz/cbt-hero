<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Answer Sync strict-deadline and durable idempotency acceptance on MariaDB.
 *
 * @internal
 */
final class MariaDbBatch5dAnswerSyncTest extends CIUnitTestCase
{
    public function testStrictDeadlineAndDurableMutationReplay(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect('tests');
        $db->transBegin();

        try {
            $suffix = bin2hex(random_bytes(6));
            $db->table('rombel')->insert([
                'tingkat' => 7, 'kode_rombel' => 'S' . $suffix,
                'display_name' => 'Answer Sync CI', 'status' => 'ACTIVE',
            ]);
            $rombelId = (int) $db->insertID();

            $db->table('peserta')->insert([
                'nisn' => 'S' . $suffix, 'nama' => 'Answer Sync Participant',
                'jenis_kelamin' => 'L', 'rombel_id' => $rombelId, 'status' => 'ACTIVE',
                'username' => 'sync-' . $suffix, 'password_hash' => password_hash('ci-fixture', PASSWORD_DEFAULT),
                'credential_status' => 'READY', 'credential_revision' => 1,
            ]);
            $participantId = (int) $db->insertID();

            $db->table('kegiatan')->insert([
                'nama' => 'Answer Sync CI ' . $suffix, 'jenis' => 'AKADEMIK',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GANJIL', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();

            $db->table('peserta_kegiatan')->insert([
                'kegiatan_id' => $kegiatanId, 'peserta_id' => $participantId,
                'nomor_peserta' => 'SYNC-' . $suffix, 'status' => 'ACTIVE',
                'nisn_snapshot' => 'S' . $suffix, 'nama_snapshot' => 'Answer Sync Participant',
                'jenis_kelamin_snapshot' => 'L', 'rombel_snapshot' => '7-CI',
                'assignment_source' => 'UNKNOWN',
            ]);
            $membershipId = (int) $db->insertID();

            $db->table('mata_pelajaran')->insert([
                'kode_mapel' => 'SYNC-' . $suffix, 'nama_mapel' => 'Mapel Answer Sync CI',
                'status' => 'ACTIVE',
            ]);
            $mapelId = (int) $db->insertID();

            $db->table('bank_soal')->insert([
                'kegiatan_id' => $kegiatanId, 'mapel_id' => $mapelId, 'tingkat' => 7,
                'nama_bank' => 'Bank Answer Sync CI', 'status' => 'READY',
                'version_no' => 1, 'fingerprint' => hash('sha256', 'sync-' . $suffix),
            ]);
            $bankId = (int) $db->insertID();

            $db->table('bank_type_config')->insert([
                'bank_soal_id' => $bankId, 'question_type' => 'PG',
                'question_count' => 1, 'option_count' => 2, 'weight_percent' => 100,
                'shuffle_questions' => 0, 'shuffle_options' => 0, 'scoring_mode' => 'STANDARD',
            ]);

            $db->table('soal')->insert([
                'bank_soal_id' => $bankId, 'stable_key' => 'sync-' . $suffix,
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 1,
            ]);
            $questionId = (int) $db->insertID();
            $db->table('soal_revision')->insert([
                'soal_id' => $questionId, 'revision_no' => 1, 'question_type' => 'PG',
                'question_html' => '<p>Answer Sync fixture question</p>', 'max_point' => 1,
                'change_kind' => 'INITIAL',
            ]);
            $revisionId = (int) $db->insertID();
            $db->table('soal_opsi')->insertBatch([
                ['soal_revision_id' => $revisionId, 'option_key' => 'A', 'content_html' => 'Option A', 'is_correct' => 1, 'sort_order' => 1],
                ['soal_revision_id' => $revisionId, 'option_key' => 'B', 'content_html' => 'Option B', 'is_correct' => 0, 'sort_order' => 2],
            ]);

            $now = date('Y-m-d H:i:s');
            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId, 'bank_soal_id' => $bankId,
                'jenis_jadwal' => 'MAIN', 'urutan_ujian' => 1,
                'mulai_at' => $now, 'batas_mulai_at' => date('Y-m-d H:i:s', time() + 3600),
                'durasi_seconds' => 1800, 'access_state' => 'BUKA',
            ]);
            $jadwalId = (int) $db->insertID();

            $db->table('prepared_assignment')->insert([
                'generated_for_jadwal_id' => $jadwalId, 'peserta_kegiatan_id' => $membershipId,
                'assignment_seq' => 1, 'fingerprint' => hash('sha256', 'assignment-' . $suffix),
                'status' => 'READY',
            ]);
            $assignmentId = (int) $db->insertID();
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $assignmentId, 'sequence_no' => 1,
                'soal_id' => $questionId, 'soal_revision_id' => $revisionId,
                'option_order_json' => '["A","B"]', 'metadata_json' => '{}',
            ]);
            $itemId = (int) $db->insertID();

            $clientUuid = 'ci-client-' . $suffix . '-123456';
            $db->table('attempt')->insert([
                'peserta_id' => $participantId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => $assignmentId, 'attempt_no' => 1,
                'status' => 'ACTIVE', 'client_uuid' => $clientUuid,
                'client_generation' => 1, 'auth_generation' => 1,
                'start_at' => $now, 'deadline_at' => date('Y-m-d H:i:s', time() - 60),
                'duration_seconds_snapshot' => 1800,
                'nama_snapshot' => 'Answer Sync Participant', 'rombel_snapshot' => '7-CI',
            ]);
            $attemptId = (int) $db->insertID();

            $service = new \App\Services\AnswerSyncService();
            $mutationA = 'ci-mutation-a-' . $suffix;
            $base = [
                'item_id' => $itemId, 'client_revision' => 1,
                'is_flagged' => false, 'answer_payload' => ['selected' => 'A'],
                'answered_at_client' => date('c', time() - 120),
                'client_elapsed_ms' => 999999999,
            ];

            // Client claims it answered before deadline, but the server first
            // receives this mutation after deadline: STRICT must reject it.
            $expired = $service->sync($participantId, $attemptId, [
                'base_server_revision' => 0,
                'mutations' => [$base + ['mutation_id' => $mutationA]],
            ], $clientUuid, 1);
            $this->assertTrue((bool) ($expired['ok'] ?? false));
            $this->assertFalse((bool) $expired['data']['acks'][0]['accepted']);
            $this->assertSame('TIME_EXPIRED', $expired['data']['acks'][0]['reason']);
            $this->assertSame(0, (int) $expired['data']['server_sync_revision']);
            $this->assertSame(0, $db->table('attempt_answer_mutations')->where('attempt_id', $attemptId)->countAllResults());
            $this->assertSame(0, $db->table('attempt_response')->where('attempt_id', $attemptId)->countAllResults());

            // Reopen the deadline for two accepted revisions on the same item.
            $db->table('attempt')->where('id', $attemptId)->update([
                'deadline_at' => date('Y-m-d H:i:s', time() + 600),
            ]);
            $acceptedA = $service->sync($participantId, $attemptId, [
                'base_server_revision' => 0,
                'mutations' => [$base + ['mutation_id' => $mutationA]],
            ], $clientUuid, 1);
            $this->assertTrue((bool) ($acceptedA['ok'] ?? false));
            $this->assertTrue((bool) $acceptedA['data']['acks'][0]['accepted']);
            $this->assertSame(1, (int) $acceptedA['data']['acks'][0]['server_revision']);

            $mutationB = 'ci-mutation-b-' . $suffix;
            $next = $base;
            $next['mutation_id'] = $mutationB;
            $next['client_revision'] = 2;
            $next['answer_payload'] = ['selected' => 'B'];
            $acceptedB = $service->sync($participantId, $attemptId, [
                'base_server_revision' => 1,
                'mutations' => [$next],
            ], $clientUuid, 1);
            $this->assertTrue((bool) ($acceptedB['ok'] ?? false));
            $this->assertTrue((bool) $acceptedB['data']['acks'][0]['accepted']);
            $this->assertSame(2, (int) $acceptedB['data']['server_sync_revision']);

            // Expire the Attempt. Replaying the earlier ACK must return its
            // original revision without overwriting the newer answer.
            $db->table('attempt')->where('id', $attemptId)->update([
                'deadline_at' => date('Y-m-d H:i:s', time() - 60),
            ]);
            $replayA = $service->sync($participantId, $attemptId, [
                'base_server_revision' => 2,
                'mutations' => [$base + ['mutation_id' => $mutationA]],
            ], $clientUuid, 1);
            $this->assertTrue((bool) ($replayA['ok'] ?? false));
            $this->assertTrue((bool) $replayA['data']['acks'][0]['accepted']);
            $this->assertSame('DUPLICATE_ACK', $replayA['data']['acks'][0]['reason']);
            $this->assertSame(1, (int) $replayA['data']['acks'][0]['server_revision']);
            $this->assertSame(2, (int) $replayA['data']['server_sync_revision']);

            $response = $db->table('attempt_response')
                ->where('attempt_id', $attemptId)
                ->where('prepared_assignment_item_id', $itemId)
                ->get()->getRowArray();
            $this->assertSame(['selected' => 'B'], json_decode((string) $response['answer_payload'], true));
            $this->assertSame(2, (int) $response['client_revision']);
            $this->assertSame(2, $db->table('attempt_answer_mutations')->where('attempt_id', $attemptId)->countAllResults());

            $conflictingMutation = array_replace($base, [
                'mutation_id' => $mutationA,
                'client_revision' => 99,
            ]);
            $conflict = $service->sync($participantId, $attemptId, [
                'base_server_revision' => 2,
                'mutations' => [$conflictingMutation],
            ], $clientUuid, 1);
            $this->assertTrue((bool) ($conflict['ok'] ?? false));
            $this->assertFalse((bool) $conflict['data']['acks'][0]['accepted']);
            $this->assertSame('IDEMPOTENCY_CONFLICT', $conflict['data']['acks'][0]['reason']);

            // START/RESUME first-use idempotency record persists the completed
            // result so a retry after a lost response replays the same Attempt.
            $operations = new \\App\\Services\\ParticipantOperationService();
            $operationKey = 'ci-participant-op-' . $suffix;
            $operationHash = hash('sha256', 'start-' . $suffix);
            $begun = $operations->begin(
                $db, $operationKey, $participantId, 'START_ATTEMPT', $jadwalId, $operationHash
            );
            $this->assertTrue((bool) ($begun['ok'] ?? false));
            $this->assertSame('IN_PROGRESS', $begun['existing']['status']);
            $operations->complete($db, $operationKey, $attemptId);

            $operationReplay = $operations->begin(
                $db, $operationKey, $participantId, 'START_ATTEMPT', $jadwalId, $operationHash
            );
            $this->assertTrue((bool) ($operationReplay['ok'] ?? false));
            $this->assertSame('COMPLETED', $operationReplay['existing']['status']);
            $this->assertSame($attemptId, (int) $operationReplay['existing']['attempt_id']);

            $operationConflict = $operations->begin(
                $db, $operationKey, $participantId, 'START_ATTEMPT', $jadwalId,
                hash('sha256', 'different-payload-' . $suffix)
            );
            $this->assertFalse((bool) ($operationConflict['ok'] ?? false));
            $this->assertSame('IDEMPOTENCY_CONFLICT', $operationConflict['code'] ?? null);
        } finally {
            $db->transRollback();
        }
    }
}
