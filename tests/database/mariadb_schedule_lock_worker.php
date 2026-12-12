<?php

declare(strict_types=1);

// Disposable-CI helper: use a genuinely separate MariaDB session to prove
// that a schedule row held by the PHPUnit process blocks a competing FOR UPDATE.
$host = getenv('CBT_HERO_TEST_DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('CBT_HERO_TEST_DB_PORT') ?: 3306);
$user = getenv('CBT_HERO_TEST_DB_USER') ?: 'root';
$password = getenv('CBT_HERO_TEST_DB_PASSWORD') ?: '';
$database = getenv('CBT_HERO_TEST_DB_NAME') ?: '';
$jadwalId = (int) ($argv[1] ?? 0);

if ($database === '' || $jadwalId < 1) {
    fwrite(STDERR, "Missing isolated MariaDB configuration or Jadwal ID.\n");
    exit(2);
}

$connection = new mysqli($host, $user, $password, $database, $port);
if ($connection->connect_errno) {
    fwrite(STDERR, "MariaDB connection failed: " . $connection->connect_error . "\n");
    exit(3);
}
$connection->query('SET SESSION innodb_lock_wait_timeout = 10');
echo "STARTED\n";
flush();

try {
    $connection->begin_transaction();
    $statement = $connection->prepare('SELECT id FROM jadwal WHERE id = ? FOR UPDATE');
    $statement->bind_param('i', $jadwalId);
    $statement->execute();
    $result = $statement->get_result();
    if ($result->num_rows !== 1) {
        throw new RuntimeException('Locked Jadwal row was not found.');
    }
    echo "ACQUIRED\n";
    flush();
    usleep(50000);
    $connection->commit();
} catch (Throwable $exception) {
    $connection->rollback();
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(4);
} finally {
    $connection->close();
}
