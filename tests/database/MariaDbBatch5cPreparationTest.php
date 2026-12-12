<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Real Batch 5C Preparation service acceptance against disposable MariaDB.
 *
 * @internal
 */
final class MariaDbBatch5cPreparationTest extends CIUnitTestCase
{
    public function testPreparationBuildsPinnedAssignmentAndReplaysIdempotently(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect('tests');
        $db->transBegin();

        try {
            $suffix = bin2hex(random_bytes(6));
            $db->table('manager_users')->insert([
                'username' => 'prep-manager-' . $suffix,
                'nama' => 'Preparation CI Manager',
                'password_hash' => password_hash('ci-fixture', PASSWORD_DEFAULT),
                'role' => 'ADMIN', 'status' => 'ACTIVE',
            ]);
            $managerId = (int) $db->insertID();

            $db->table('rombel')->insert([
                'tingkat' => 7, 'kode_rombel' => 'P' . $suffix,
                'display_name' => 'Preparation CI', 'status' => 'ACTIVE',
            ]);
            $rombelId = (int) $db->insertID();

            $db->table('peserta')->insert([
                'nisn' => 'P' . $suffix, 'nama' => 'Preparation Participant',
                'jenis_kelamin' => 'L', 'rombel_id' => $rombelId, 'status' => 'ACTIVE',
                'username' => 'prep-' . $suffix, 'password_hash' => password_hash('ci-fixture', PASSWORD_DEFAULT),
                'credential_status' => 'READY', 'credential_revision' => 1,
            ]);
            $participantId = (int) $db->insertID();

            $db->table('kegiatan')->insert([
                'nama' => 'Preparation CI ' . $suffix, 'jenis' => 'AKADEMIK',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GANJIL', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();

            $db->table('peserta_kegiatan')->insert([
                'kegiatan_id' => $kegiatanId, 'peserta_id' => $participantId,
                'nomor_peserta' => 'CI-' . $suffix, 'status' => 'ACTIVE',
                'nisn_snapshot' => 'P' . $suffix, 'nama_snapshot' => 'Preparation Participant',
                'jenis_kelamin_snapshot' => 'L', 'rombel_snapshot' => '7-CI',
                'assignment_source' => 'UNKNOWN',
            ]);
            $membershipId = (int) $db->insertID();

            $db->table('mata_pelajaran')->insert([
                'kode_mapel' => 'CI-' . $suffix, 'nama_mapel' => 'Mapel Preparation CI',
                'status' => 'ACTIVE',
            ]);
            $mapelId = (int) $db->insertID();

            $fingerprint = hash('sha256', 'batch5c-' . $suffix);
            $db->table('bank_soal')->insert([
                'kegiatan_id' => $kegiatanId, 'mapel_id' => $mapelId, 'tingkat' => 7,
                'nama_bank' => 'Bank Preparation CI', 'status' => 'READY',
                'version_no' => 1, 'fingerprint' => $fingerprint,
            ]);
            $bankId = (int) $db->insertID();

            $db->table('bank_type_config')->insert([
                'bank_soal_id' => $bankId, 'question_type' => 'PG',
                'question_count' => 1, 'option_count' => 2, 'weight_percent' => 100,
                'shuffle_questions' => 0, 'shuffle_options' => 0, 'scoring_mode' => 'STANDARD',
            ]);

            $db->table('soal')->insert([
                'bank_soal_id' => $bankId, 'stable_key' => 'prep-' . $suffix,
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 1,
            ]);
            $questionId = (int) $db->insertID();
            $db->table('soal_revision')->insert([
                'soal_id' => $questionId, 'revision_no' => 1, 'question_type' => 'PG',
                'question_html' => '<p>Preparation fixture question</p>', 'max_point' => 1,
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
            $db->table('jadwal_type_selection')->insert([
                'jadwal_id' => $jadwalId, 'question_type' => 'PG', 'selection_count' => 1,
            ]);

            $service = new \App\Services\PreparationService();
            $actor = ['user_id' => $managerId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit Batch 5C'];
            $payload = ['scope' => 'ALL', 'force_rebuild' => false];
            $key = 'ci-prep-' . $suffix;

            $first = $service->prepare($jadwalId, $payload, $key, $actor);
            $logFiles = glob(WRITEPATH . 'logs/log-*.log') ?: [];
            $lastLog = $logFiles ? (string) file_get_contents(end($logFiles)) : '';
            $this->assertTrue(
                (bool) ($first['ok'] ?? false),
                'Preparation must succeed: ' . json_encode($first) . ' Application log: ' . substr($lastLog, -6000)
            );
            $this->assertSame(1, (int) $first['data']['processed_count']);
            $this->assertFalse((bool) $first['data']['has_more']);
            $this->assertSame(1, (int) $first['data']['ready']);
            $this->assertSame(0, (int) $first['data']['missing']);
            $this->assertTrue((bool) $first['data']['can_start']);

            $assignment = $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)
                ->where('peserta_kegiatan_id', $membershipId)
                ->get()->getRowArray();
            $this->assertNotNull($assignment);
            $this->assertSame('READY', $assignment['status']);

            $items = $db->table('prepared_assignment_item')
                ->where('prepared_assignment_id', (int) $assignment['id'])
                ->get()->getResultArray();
            $this->assertCount(1, $items);
            $this->assertSame($questionId, (int) $items[0]['soal_id']);
            $this->assertSame($revisionId, (int) $items[0]['soal_revision_id']);
            $this->assertSame(['A', 'B'], json_decode((string) $items[0]['option_order_json'], true));

            $replay = $service->prepare($jadwalId, $payload, $key, $actor);
            $this->assertTrue((bool) ($replay['ok'] ?? false), 'Idempotent replay must succeed.');
            $this->assertTrue((bool) $replay['data']['replayed']);
            $this->assertSame(0, (int) $replay['data']['processed_count']);
            $this->assertSame(1, $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)
                ->where('peserta_kegiatan_id', $membershipId)->countAllResults());

            $conflictPayload = $payload;
            $conflictPayload['force_rebuild'] = true;
            $conflict = $service->prepare($jadwalId, $conflictPayload, $key, $actor);
            $this->assertFalse((bool) ($conflict['ok'] ?? false));
            $this->assertSame('IDEMPOTENCY_CONFLICT', $conflict['code'] ?? null);

            // A schedule-time edit changes the full fingerprint and marks the
            // unused assignment STALE; targeted rebuild creates the next sequence.
            $db->table('jadwal')->where('id', $jadwalId)->update([
                'batas_mulai_at' => date('Y-m-d H:i:s', time() + 7200),
            ]);
            $stale = $service->status($jadwalId);
            $this->assertSame(1, (int) $stale['data']['stale']);

            $rebuilt = $service->prepare(
                $jadwalId,
                $payload,
                'ci-rebuild-' . $suffix,
                $actor,
                true
            );
            $this->assertTrue((bool) ($rebuilt['ok'] ?? false), 'Affected rebuild must succeed: ' . json_encode($rebuilt));
            $this->assertSame(1, (int) $rebuilt['data']['processed_count']);
            $this->assertSame(1, (int) $rebuilt['data']['ready']);
            $assignments = $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)
                ->where('peserta_kegiatan_id', $membershipId)
                ->orderBy('assignment_seq', 'ASC')->get()->getResultArray();
            $this->assertCount(2, $assignments);
            $this->assertSame('STALE', $assignments[0]['status']);
            $this->assertSame('READY', $assignments[1]['status']);
            $this->assertSame(2, (int) $assignments[1]['assignment_seq']);

            // A used assignment is immutable even when force rebuild is requested.
            $db->table('prepared_assignment')->where('id', (int) $assignments[1]['id'])
                ->update(['used_at' => date('Y-m-d H:i:s')]);
            $forced = $service->prepare(
                $jadwalId,
                ['scope' => 'ALL', 'force_rebuild' => true],
                'ci-force-' . $suffix,
                $actor
            );
            $this->assertTrue((bool) ($forced['ok'] ?? false));
            $this->assertSame(0, (int) $forced['data']['processed_count']);
            $this->assertSame(2, $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)
                ->where('peserta_kegiatan_id', $membershipId)->countAllResults());

            // P23/P26: a FIRST_ATTEMPT target becomes invalid after a MAIN
            // Attempt exists; Preparation must report it and refuse to queue it.
            $db->table('attempt')->insert([
                'peserta_id' => $participantId, 'peserta_kegiatan_id' => $membershipId,
                'jadwal_id' => $jadwalId, 'root_jadwal_id' => $jadwalId,
                'prepared_assignment_id' => (int) $assignments[1]['id'],
                'attempt_no' => 1, 'status' => 'FINISHED',
                'client_uuid' => 'prep-client-' . $suffix,
                'client_generation' => 1, 'auth_generation' => 1,
                'start_at' => date('Y-m-d H:i:s', time() - 1800),
                'finish_at' => date('Y-m-d H:i:s', time() - 60),
                'deadline_at' => date('Y-m-d H:i:s', time() - 60),
                'duration_seconds_snapshot' => 1800,
                'nama_snapshot' => 'Preparation Participant', 'rombel_snapshot' => '7-CI',
            ]);

            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId, 'bank_soal_id' => $bankId,
                'parent_jadwal_id' => $jadwalId, 'jenis_jadwal' => 'SUSULAN',
                'urutan_ujian' => 1, 'mulai_at' => date('Y-m-d H:i:s'),
                'batas_mulai_at' => date('Y-m-d H:i:s', time() + 3600),
                'durasi_seconds' => 1800, 'access_state' => 'BUKA',
            ]);
            $susulanId = (int) $db->insertID();
            $db->table('jadwal_type_selection')->insert([
                'jadwal_id' => $susulanId, 'question_type' => 'PG', 'selection_count' => 1,
            ]);
            $db->table('jadwal_peserta_target')->insert([
                'jadwal_id' => $susulanId, 'peserta_kegiatan_id' => $membershipId,
                'target_mode' => 'FIRST_ATTEMPT', 'status' => 'TARGETED',
            ]);

            $susulanStatus = $service->status($susulanId);
            $this->assertTrue((bool) ($susulanStatus['ok'] ?? false));
            $this->assertSame(1, (int) $susulanStatus['data']['invalid_target_count']);
            $this->assertFalse((bool) $susulanStatus['data']['can_start']);
            $this->assertStringContainsString(
                'FIRST_ATTEMPT',
                (string) $susulanStatus['data']['invalid_targets'][0]['reason']
            );

            $invalidPreparation = $service->prepare(
                $susulanId,
                $payload,
                'ci-invalid-susulan-' . $suffix,
                $actor
            );
            $this->assertFalse((bool) ($invalidPreparation['ok'] ?? false));
            $this->assertSame('INVALID_SUSULAN_TARGET', $invalidPreparation['code'] ?? null);
            $this->assertSame(0, $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $susulanId)->countAllResults());
        } finally {
            $db->transRollback();
        }
    }

    public function testPreparationChunksAtOneHundredAndResumesRemainingTargets(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect('tests');
        $db->transBegin();

        try {
            $suffix = bin2hex(random_bytes(6));
            $db->table('manager_users')->insert([
                'username' => 'chunk-manager-' . $suffix,
                'nama' => 'Preparation Chunk Manager',
                'password_hash' => password_hash('ci-fixture', PASSWORD_DEFAULT),
                'role' => 'ADMIN', 'status' => 'ACTIVE',
            ]);
            $managerId = (int) $db->insertID();

            $db->table('rombel')->insert([
                'tingkat' => 7, 'kode_rombel' => 'C' . $suffix,
                'display_name' => 'Preparation Chunk CI', 'status' => 'ACTIVE',
            ]);
            $rombelId = (int) $db->insertID();

            $db->table('kegiatan')->insert([
                'nama' => 'Preparation Chunk CI ' . $suffix, 'jenis' => 'AKADEMIK',
                'tahun_pelajaran' => '2026/2027', 'semester' => 'GANJIL', 'status' => 'DRAFT',
            ]);
            $kegiatanId = (int) $db->insertID();

            $participantRows = [];
            for ($i = 1; $i <= 101; $i++) {
                $participantRows[] = [
                    'nisn' => 'C' . $suffix . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'nama' => 'Chunk Participant ' . $i,
                    'jenis_kelamin' => 'L', 'rombel_id' => $rombelId, 'status' => 'ACTIVE',
                    'username' => 'chunk-' . $suffix . '-' . $i,
                    'password_hash' => password_hash('ci-fixture', PASSWORD_DEFAULT),
                    'credential_status' => 'READY', 'credential_revision' => 1,
                ];
            }
            $db->table('peserta')->insertBatch($participantRows, 100);
            $nisnList = array_column($participantRows, 'nisn');
            $participants = $db->table('peserta')->select('id, nisn')
                ->whereIn('nisn', $nisnList)->orderBy('id', 'ASC')->get()->getResultArray();
            $this->assertCount(101, $participants);

            $membershipRows = [];
            foreach ($participants as $index => $participant) {
                $membershipRows[] = [
                    'kegiatan_id' => $kegiatanId,
                    'peserta_id' => (int) $participant['id'],
                    'nomor_peserta' => 'C-' . $suffix . '-' . ($index + 1),
                    'status' => 'ACTIVE',
                    'nisn_snapshot' => (string) $participant['nisn'],
                    'nama_snapshot' => 'Chunk Participant ' . ($index + 1),
                    'jenis_kelamin_snapshot' => 'L', 'rombel_snapshot' => '7-CI',
                    'assignment_source' => 'UNKNOWN',
                ];
            }
            $db->table('peserta_kegiatan')->insertBatch($membershipRows, 100);
            $membershipIds = $db->table('peserta_kegiatan')->select('id')
                ->where('kegiatan_id', $kegiatanId)->get()->getResultArray();
            $this->assertCount(101, $membershipIds);

            $db->table('mata_pelajaran')->insert([
                'kode_mapel' => 'CHUNK-' . $suffix, 'nama_mapel' => 'Mapel Chunk CI',
                'status' => 'ACTIVE',
            ]);
            $mapelId = (int) $db->insertID();
            $db->table('bank_soal')->insert([
                'kegiatan_id' => $kegiatanId, 'mapel_id' => $mapelId, 'tingkat' => 7,
                'nama_bank' => 'Bank Chunk CI', 'status' => 'READY',
                'version_no' => 1, 'fingerprint' => hash('sha256', 'chunk-' . $suffix),
            ]);
            $bankId = (int) $db->insertID();
            $db->table('bank_type_config')->insert([
                'bank_soal_id' => $bankId, 'question_type' => 'PG',
                'question_count' => 1, 'option_count' => 2, 'weight_percent' => 100,
                'shuffle_questions' => 0, 'shuffle_options' => 0, 'scoring_mode' => 'STANDARD',
            ]);
            $db->table('soal')->insert([
                'bank_soal_id' => $bankId, 'stable_key' => 'chunk-' . $suffix,
                'current_revision_no' => 1, 'status' => 'ACTIVE', 'sort_order' => 1,
            ]);
            $questionId = (int) $db->insertID();
            $db->table('soal_revision')->insert([
                'soal_id' => $questionId, 'revision_no' => 1, 'question_type' => 'PG',
                'question_html' => '<p>Chunk fixture question</p>', 'max_point' => 1,
                'change_kind' => 'INITIAL',
            ]);
            $revisionId = (int) $db->insertID();
            $db->table('soal_opsi')->insertBatch([
                ['soal_revision_id' => $revisionId, 'option_key' => 'A', 'content_html' => 'A', 'is_correct' => 1, 'sort_order' => 1],
                ['soal_revision_id' => $revisionId, 'option_key' => 'B', 'content_html' => 'B', 'is_correct' => 0, 'sort_order' => 2],
            ]);

            $db->table('jadwal')->insert([
                'kegiatan_id' => $kegiatanId, 'bank_soal_id' => $bankId,
                'jenis_jadwal' => 'MAIN', 'urutan_ujian' => 1,
                'mulai_at' => date('Y-m-d H:i:s'),
                'batas_mulai_at' => date('Y-m-d H:i:s', time() + 3600),
                'durasi_seconds' => 1800, 'access_state' => 'BUKA',
            ]);
            $jadwalId = (int) $db->insertID();
            $db->table('jadwal_type_selection')->insert([
                'jadwal_id' => $jadwalId, 'question_type' => 'PG', 'selection_count' => 1,
            ]);

            $service = new \\App\\Services\\PreparationService();
            $actor = ['user_id' => $managerId, 'ip' => '127.0.0.1', 'agent' => 'PHPUnit Batch 5C Chunk'];
            $force = $service->prepare(
                $jadwalId,
                ['scope' => 'ALL', 'force_rebuild' => true],
                'ci-force-large-' . $suffix,
                $actor
            );
            $this->assertFalse((bool) ($force['ok'] ?? false));
            $this->assertSame('FORCE_REBUILD_SCOPE_TOO_LARGE', $force['code'] ?? null);
            $this->assertSame(0, $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)->countAllResults());

            $payload = ['scope' => 'ALL', 'force_rebuild' => false];
            $first = $service->prepare($jadwalId, $payload, 'ci-chunk-1-' . $suffix, $actor);
            $this->assertTrue((bool) ($first['ok'] ?? false), 'First chunk failed: ' . json_encode($first));
            $this->assertSame(100, (int) $first['data']['processed_count']);
            $this->assertTrue((bool) $first['data']['has_more']);
            $this->assertSame(100, (int) $first['data']['ready']);
            $this->assertSame(1, (int) $first['data']['missing']);
            $this->assertFalse((bool) $first['data']['can_start']);

            $second = $service->prepare($jadwalId, $payload, 'ci-chunk-2-' . $suffix, $actor);
            $this->assertTrue((bool) ($second['ok'] ?? false), 'Second chunk failed: ' . json_encode($second));
            $this->assertSame(1, (int) $second['data']['processed_count']);
            $this->assertFalse((bool) $second['data']['has_more']);
            $this->assertSame(101, (int) $second['data']['ready']);
            $this->assertSame(0, (int) $second['data']['missing']);
            $this->assertTrue((bool) $second['data']['can_start']);
            $this->assertSame(101, $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)->countAllResults());

            $replay = $service->prepare($jadwalId, $payload, 'ci-chunk-1-' . $suffix, $actor);
            $this->assertTrue((bool) ($replay['ok'] ?? false));
            $this->assertTrue((bool) $replay['data']['replayed']);
            $this->assertSame(0, (int) $replay['data']['processed_count']);
            $this->assertFalse((bool) $replay['data']['has_more']);
        } finally {
            $db->transRollback();
        }
    }

}
