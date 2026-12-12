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
        $db->transBegin();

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
        } finally {
            $db->transRollback();
        }
    }
}
