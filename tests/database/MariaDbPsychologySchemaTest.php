<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * @internal
 * Runs only in the dedicated MariaDB integration job.
 */
final class MariaDbPsychologySchemaTest extends CIUnitTestCase
{
    public function testDedicatedConnectionUsesMariaDbAndPsychologySnapshotSchema(): void
    {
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

    public function testDedicatedDatabaseSupportsTransactionalRollback(): void
    {
        $db = Database::connect('tests');
        $before = (int) $db->query('SELECT COUNT(*) AS total FROM psych_instrument')->getRow()->total;

        $db->transBegin();
        $db->table('psych_instrument')->insert([
            'nama' => '__CI_MARIADB_ROLLBACK_FIXTURE__',
            'kategori' => 'PERSONALITY',
            'status' => 'DRAFT',
            'scoring_model' => 'MATRIX',
        ]);
        $db->transRollback();

        $after = (int) $db->query('SELECT COUNT(*) AS total FROM psych_instrument')->getRow()->total;
        $this->assertSame($before, $after);
    }
}
