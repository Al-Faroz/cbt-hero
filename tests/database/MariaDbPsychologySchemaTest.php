<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * @internal
 * Runs only in the dedicated MariaDB integration job.
 */
final class MariaDbPsychologySchemaTest extends CIUnitTestCase
{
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
}