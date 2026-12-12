<?php

declare(strict_types=1);

/**
 * Synthetic query-plan fixture for isolated MariaDB CI only.
 *
 * Populates a disposable database with representative row counts, captures
 * EXPLAIN FORMAT=JSON plans, then compares Attempt START before/after the
 * candidate composite index. Never point this script at a local/production DB.
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = getenv('CBT_HERO_TEST_DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('CBT_HERO_TEST_DB_PORT') ?: 3306);
$user = getenv('CBT_HERO_TEST_DB_USER') ?: 'root';
$password = getenv('CBT_HERO_TEST_DB_PASSWORD') ?: '';
$database = getenv('CBT_HERO_TEST_DB_NAME') ?: '';

if ($database !== 'cbt_hero_reconciled_test') {
    fwrite(STDERR, "Refusing to run: expected isolated cbt_hero_reconciled_test database.\n");
    exit(2);
}

$db = new mysqli($host, $user, $password, $database, $port);
$db->set_charset('utf8mb4');
$db->query('SET SESSION foreign_key_checks = 0');
// Candidate baseline contains the proposed index. Drop it only in this disposable
// CI database to capture the true pre-index plan before adding it back below.
$db->query('ALTER TABLE attempt DROP INDEX idx_attempt_schedule_membership');

function insertRows(mysqli $db, string $table, array $columns, iterable $rows): void
{
    $columnSql = implode(',', array_map(static fn ($column) => "`{$column}`", $columns));
    $batch = [];
    foreach ($rows as $row) {
        $values = array_map(static function ($value) use ($db): string {
            if ($value === null) {
                return 'NULL';
            }
            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
            return "'" . $db->real_escape_string((string) $value) . "'";
        }, $row);
        $batch[] = '(' . implode(',', $values) . ')';
        if (count($batch) >= 1000) {
            $db->query("INSERT INTO `{$table}` ({$columnSql}) VALUES " . implode(',', $batch));
            $batch = [];
        }
    }
    if ($batch !== []) {
        $db->query("INSERT INTO `{$table}` ({$columnSql}) VALUES " . implode(',', $batch));
    }
}

$now = date('Y-m-d H:i:s');
$jadwalRows = [];
for ($id = 1; $id <= 1000; $id++) {
    $parent = ($id <= 100) ? null : (int) (1 + (($id - 101) % 100));
    $jadwalRows[] = [$id, 1 + (($id - 1) % 20), $parent, $now, $now, 3600,
        ($id % 3 === 0) ? 'TAHAN' : 'BUKA'];
}
insertRows($db, 'jadwal',
    ['id', 'kegiatan_id', 'parent_jadwal_id', 'mulai_at', 'batas_mulai_at', 'durasi_seconds', 'access_state'],
    $jadwalRows);

$assignmentRows = [];
$attemptRows = [];
$targetRows = [];
$pointerRows = [];
$attemptId = 1;
$assignmentId = 1;
$targetId = 1;
$pointerId = 1;

for ($membership = 1; $membership <= 10000; $membership++) {
    $jadwalId = 1 + (($membership - 1) % 100);
    for ($seq = 1; $seq <= 3; $seq++) {
        $assignmentRows[] = [$assignmentId, $jadwalId, $membership, $seq, 'READY'];
        $attemptRows[] = [
            $attemptId, $membership, $membership, $jadwalId, $jadwalId,
            $assignmentId, $seq, 'FINISHED', $now, $now, 3600,
            'Synthetic Participant ' . $membership, '7-CI',
        ];
        if ($seq === 1) {
            $pointerRows[] = [$pointerId++, $jadwalId, $membership, $attemptId, $attemptId];
        }
        $attemptId++;
        $assignmentId++;
    }
    $targetRows[] = [$targetId++, $jadwalId, $membership, 'TARGETED'];
}

insertRows($db, 'prepared_assignment',
    ['id', 'generated_for_jadwal_id', 'peserta_kegiatan_id', 'assignment_seq', 'status'],
    $assignmentRows);
insertRows($db, 'attempt',
    ['id', 'peserta_id', 'peserta_kegiatan_id', 'jadwal_id', 'root_jadwal_id',
     'prepared_assignment_id', 'attempt_no', 'status', 'start_at', 'deadline_at',
     'duration_seconds_snapshot', 'nama_snapshot', 'rombel_snapshot'],
    $attemptRows);
insertRows($db, 'jadwal_peserta_target',
    ['id', 'jadwal_id', 'peserta_kegiatan_id', 'status'],
    $targetRows);
insertRows($db, 'official_result_pointer',
    ['id', 'root_jadwal_id', 'peserta_kegiatan_id', 'attempt_id', 'result_snapshot_id'],
    $pointerRows);

$db->query('ANALYZE TABLE jadwal, prepared_assignment, attempt, jadwal_peserta_target, official_result_pointer');

$queries = [
    'attempt_start' => "SELECT id, status FROM attempt WHERE jadwal_id = 37 AND peserta_kegiatan_id = 5037 ORDER BY id DESC LIMIT 1",
    'attempt_root_history' => "SELECT id, attempt_no, status FROM attempt WHERE root_jadwal_id = 37 AND peserta_kegiatan_id = 5037 ORDER BY attempt_no DESC, id DESC",
    'preparation_ready_assignment' => "SELECT id FROM prepared_assignment WHERE generated_for_jadwal_id = 37 AND peserta_kegiatan_id = 5037 AND status = 'READY' ORDER BY assignment_seq DESC LIMIT 1",
    'jadwal_by_kegiatan' => "SELECT id FROM jadwal WHERE kegiatan_id = 7 ORDER BY mulai_at DESC",
    'jadwal_children_order' => "SELECT id FROM jadwal WHERE parent_jadwal_id = 37 ORDER BY mulai_at",
    'official_result_pointer' => "SELECT attempt_id, result_snapshot_id FROM official_result_pointer WHERE root_jadwal_id = 37 AND peserta_kegiatan_id = 5037",
    'susulan_target_anti_join' => "SELECT t.peserta_kegiatan_id FROM jadwal_peserta_target t WHERE t.jadwal_id = 37 AND t.status = 'TARGETED' AND NOT EXISTS (SELECT 1 FROM attempt a WHERE a.jadwal_id = t.jadwal_id AND a.peserta_kegiatan_id = t.peserta_kegiatan_id)",
];

function capturePlans(mysqli $db, array $queries): array
{
    $plans = [];
    foreach ($queries as $name => $sql) {
        $result = $db->query('EXPLAIN FORMAT=JSON ' . $sql);
        $row = $result->fetch_row();
        $plans[$name] = json_decode((string) ($row[0] ?? ''), true) ?? ($row[0] ?? null);
    }
    return $plans;
}

$before = capturePlans($db, $queries);
$db->query('ALTER TABLE attempt ADD INDEX idx_attempt_schedule_membership (jadwal_id, peserta_kegiatan_id)');
$db->query('ANALYZE TABLE attempt');
$after = capturePlans($db, $queries);

$output = [
    'database' => $database,
    'mariadb_version' => $db->query('SELECT VERSION()')->fetch_row()[0],
    'fixture_counts' => [
        'jadwal' => 1000,
        'prepared_assignment' => count($assignmentRows),
        'attempt' => count($attemptRows),
        'jadwal_peserta_target' => count($targetRows),
        'official_result_pointer' => count($pointerRows),
    ],
    'attempt_start_before_candidate_index' => $before['attempt_start'],
    'attempt_start_after_candidate_index' => $after['attempt_start'],
    'plans_before_candidate_index' => $before,
    'plans_after_candidate_index' => $after,
    'candidate_index_selected' => str_contains(json_encode($after['attempt_start']), 'idx_attempt_schedule_membership'),
    'notes' => [
        'Synthetic fixture exists only in disposable GitHub Actions MariaDB.',
        'Candidate index is removed and re-added only inside this disposable comparison.',
        'EXPLAIN estimates are comparative evidence, not a production load benchmark.',
    ],
];
echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
$db->query('SET SESSION foreign_key_checks = 1');
$db->close();
