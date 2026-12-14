<?php

use App\Services\PsychologyImportService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Stage D DOCX import validation against the disposable MariaDB schema.
 *
 * @internal
 */
final class MariaDbPsychologyImportTest extends CIUnitTestCase
{
    public function testMatrixManualAndMostLeastImportsAreValidatedAgainstTheTargetVersion(): void
    {
        if (getenv('CBT_HERO_TEST_DB_DRIVER') !== 'MySQLi') {
            $this->markTestSkipped('Requires the disposable MariaDB integration job.');
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            $suffix = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
            $db->table('kegiatan')->insert([
                'nama' => 'Stage D Import ' . $suffix,
                'jenis' => 'PSIKOLOGIS',
                'tahun_pelajaran' => '2026/2027',
                'semester' => 'GANJIL',
                'status' => 'DRAFT',
            ]);
            $db->table('psych_instrument')->insert([
                'kegiatan_id' => (int) $db->insertID(),
                'nama' => 'Instrumen Import ' . $suffix,
                'category' => 'LEARNING_STYLE',
                'status' => 'DRAFT',
                'scoring_model' => 'MATRIX',
            ]);
            $instrumentId = (int) $db->insertID();

            $db->table('psych_dimension')->insertBatch([
                ['psych_instrument_id' => $instrumentId, 'code' => 'DIM_A', 'name' => 'Dimensi A'],
                ['psych_instrument_id' => $instrumentId, 'code' => 'DIM_B', 'name' => 'Dimensi B'],
            ]);
            $dimensionRows = $db->table('psych_dimension')->where('psych_instrument_id', $instrumentId)->orderBy('id')->get()->getResultArray();
            $dimensionIds = array_column($dimensionRows, 'id', 'code');

            $matrixVersion = $this->createVersion($db, $instrumentId, 1, 'v1', 'MATRIX', [$dimensionIds['DIM_A']]);
            $versionDimensions = $db->table('psych_version_dimension AS vd')
                ->select('vd.psych_dimension_id, vd.dimension_code_snapshot, d.code AS master_code')
                ->join('psych_dimension AS d', 'd.id = vd.psych_dimension_id')
                ->where('vd.psych_instrument_version_id', $matrixVersion)->get()->getResultArray();
            $this->assertCount(1, $versionDimensions);
            $this->assertSame('DIM_A', $versionDimensions[0]['dimension_code_snapshot']);
            $db->table('psych_dimension')->where('id', $dimensionIds['DIM_A'])->update(['code' => 'DIM_A_RENAMED']);
            $this->assertSame('DIM_A_RENAMED', $db->table('psych_dimension')->where('id', $dimensionIds['DIM_A'])->get()->getRowArray()['code']);
            $singlePayload = $this->singleChoicePayload('OBJ', 'ITEM_VALID', $dimensionRows[0]['code'], 1.0);
            $this->assertValidated($this->createJob($db, $matrixVersion, $singlePayload), 1);

            $duplicatePayload = $this->singleChoicePayload('OBJ', 'ITEM_DUP', $dimensionRows[0]['code'], 1.0);
            $duplicatePayload['score_map'][] = [
                'option_key' => 'A', 'dimension_code' => $dimensionRows[0]['code'],
                'response_role' => 'IGNORE', 'points' => 0,
            ];
            $duplicate = (new PsychologyImportService())->validate(
                $matrixVersion, $this->createJob($db, $matrixVersion, $duplicatePayload)
            );
            $this->assertTrue($duplicate['ok']);
            $this->assertSame('REVIEW', $duplicate['data']['job']['status']);
            $this->assertStringContainsString('Baris Word 2:', implode(' ', $duplicate['data']['items'][0]['errors']));

            $missingAllocation = $this->singleChoicePayload('OBJ', 'ITEM_NO_MAP', $dimensionRows[0]['code'], 1.0);
            $missingAllocation['dimension_map'] = [];
            $missing = (new PsychologyImportService())->validate(
                $matrixVersion, $this->createJob($db, $matrixVersion, $missingAllocation)
            );
            $this->assertSame('REVIEW', $missing['data']['job']['status']);
            $this->assertStringContainsString('Alokasi Dimensi wajib', implode(' ', $missing['data']['items'][0]['errors']));

            $wrongIdentity = $this->singleChoicePayload('OBJ', 'ITEM_WRONG_ID', $dimensionRows[0]['code'], 1.0);
            $wrongIdentity['__document_context']['category'] = 'PERSONALITY';
            $mismatch = (new PsychologyImportService())->validate(
                $matrixVersion, $this->createJob($db, $matrixVersion, $wrongIdentity)
            );
            $this->assertSame('REVIEW', $mismatch['data']['job']['status']);
            $this->assertStringContainsString('Identitas instrumen', implode(' ', $mismatch['data']['items'][0]['errors']));

            $mostLeastVersion = $this->createVersion(
                $db, $instrumentId, 2, 'v2', 'MATRIX', [$dimensionIds['DIM_A'], $dimensionIds['DIM_B']], 'MOST_LEAST'
            );
            $mostLeast = [
                'section_key' => 'MOST_LEAST',
                'stable_key' => 'ITEM_ML',
                'item_type' => 'MOST_LEAST',
                'sequence_no' => 1,
                'max_point' => 1,
                'content_html' => '<p>Pilih Sesuai dan Tidak Sesuai.</p>',
                'options' => [
                    ['option_key' => 'A', 'content_html' => '<p>Opsi A</p>'],
                    ['option_key' => 'B', 'content_html' => '<p>Opsi B</p>'],
                ],
                'score_map' => [
                    ['option_key' => 'A', 'dimension_code' => 'DIM_A_RENAMED', 'response_role' => 'MOST', 'points' => 2],
                    ['option_key' => 'A', 'dimension_code' => 'DIM_B', 'response_role' => 'LEAST', 'points' => -1],
                    ['option_key' => 'B', 'dimension_code' => 'DIM_A_RENAMED', 'response_role' => 'LEAST', 'points' => -1],
                    ['option_key' => 'B', 'dimension_code' => 'DIM_B', 'response_role' => 'MOST', 'points' => 2],
                ],
                'dimension_map' => [
                    ['dimension_code' => 'DIM_A_RENAMED', 'weight_percent' => 50],
                    ['dimension_code' => 'DIM_B', 'weight_percent' => 50],
                ],
            ];
            $this->assertValidated($this->createJob($db, $mostLeastVersion, $mostLeast), 1);

            $manualVersion = $this->createVersion(
                $db, $instrumentId, 3, 'v3', 'MANUAL', [$dimensionIds['DIM_A']], 'MANUAL'
            );
            $manualPayload = $this->singleChoicePayload('MANUAL', 'ITEM_MANUAL', 'DIM_A_RENAMED', 1.0);
            $manualPayload['score_map'] = [];
            $this->assertValidated($this->createJob($db, $manualVersion, $manualPayload), 1);
        } finally {
            $db->transRollback();
        }
    }

    private function createVersion($db, int $instrumentId, int $number, string $label, string $model, array $dimensionIds, string $sectionKey = 'OBJ'): int
    {
        $db->table('psych_instrument_version')->insert([
            'psych_instrument_id' => $instrumentId,
            'version_no' => $number,
            'version_label' => $label,
            'status' => 'DRAFT',
            'scoring_model' => $model,
            'config_json' => json_encode(['scoring' => ['model_confirmed' => true]]),
        ]);
        $versionId = (int) $db->insertID();
        foreach ($dimensionIds as $index => $dimensionId) {
            $dimension = $db->table('psych_dimension')->where('id', $dimensionId)->get()->getRowArray();
            $db->table('psych_version_dimension')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_dimension_id' => $dimensionId,
                'dimension_code_snapshot' => $dimension['code'],
                'dimension_name_snapshot' => $dimension['name'],
                'sort_order' => $index + 1,
            ]);
        }
        $responseMode = $sectionKey === 'MOST_LEAST' ? 'MOST_LEAST' : 'SINGLE_CHOICE';
        $db->table('psych_section')->insert([
            'psych_instrument_version_id' => $versionId,
            'section_key' => $sectionKey,
            'name' => $sectionKey,
            'section_type' => 'OBJECTIVE',
            'response_mode' => $responseMode,
            'sort_order' => 1,
            'metadata_json' => json_encode(['planned_item_count' => 1]),
        ]);
        return $versionId;
    }

    private function singleChoicePayload(string $sectionKey, string $stableKey, string $dimensionCode, float $maxPoint): array
    {
        return [
            'section_key' => $sectionKey,
            'stable_key' => $stableKey,
            'item_type' => 'SINGLE_CHOICE',
            'sequence_no' => 1,
            'max_point' => $maxPoint,
            'content_html' => '<p>Butir uji.</p>',
            'options' => [
                ['option_key' => 'A', 'content_html' => '<p>Opsi A</p>'],
                ['option_key' => 'B', 'content_html' => '<p>Opsi B</p>'],
            ],
            'score_map' => [
                ['option_key' => 'A', 'dimension_code' => $dimensionCode, 'response_role' => 'SELECT', 'points' => $maxPoint],
                ['option_key' => 'B', 'dimension_code' => $dimensionCode, 'response_role' => 'IGNORE', 'points' => 0],
            ],
            'dimension_map' => [['dimension_code' => $dimensionCode, 'weight_percent' => 100]],
        ];
    }

    private function createJob($db, int $versionId, array $payload): int
    {
        $db->table('psych_import_jobs')->insert([
            'psych_instrument_version_id' => $versionId,
            'original_filename' => 'stage-d-test.docx',
            'file_format' => 'docx',
            'status' => 'STAGED',
            'total_rows' => 1,
        ]);
        $jobId = (int) $db->insertID();
        $version = $db->table('psych_instrument_version')->where('id', $versionId)->get()->getRowArray();
        $instrument = $db->table('psych_instrument')->where('id', $version['psych_instrument_id'])->get()->getRowArray();
        $section = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
        $dimensions = $db->table('psych_version_dimension AS vd')
            ->select('d.code')->join('psych_dimension AS d', 'd.id = vd.psych_dimension_id')
            ->where('vd.psych_instrument_version_id', $versionId)->get()->getResultArray();
        if (!isset($payload['__document_context'])) {
            $payload['__document_context'] = [
                'instrument' => $instrument['nama'],
                'category' => $instrument['category'],
                'version_label' => $version['version_label'],
                'version_no' => (int) $version['version_no'],
                'scoring_model' => $version['scoring_model'],
                'sections' => [
                    $section['section_key'] => [
                        'item_type' => $section['section_type'] === 'WRITTEN' ? 'TEXT' : $section['response_mode'],
                        'planned_count' => 1,
                    ],
                ],
                'duplicate_sections' => [],
            ];
        }
        $db->table('psych_import_staging_items')->insert([
            'psych_import_job_id' => $jobId,
            'row_no' => 2,
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'validation_status' => 'PENDING',
        ]);
        return $jobId;
    }

    private function assertValidated(int $jobId, int $expectedRows): void
    {
        $result = (new PsychologyImportService())->validate($this->versionForJob($jobId), $jobId);
        $this->assertTrue($result['ok']);
        $this->assertSame('VALIDATED', $result['data']['job']['status'], json_encode($result['data']['items'][0]['errors'] ?? [], JSON_UNESCAPED_UNICODE));
        $this->assertSame($expectedRows, (int) $result['data']['job']['valid_rows']);
        $this->assertSame(0, (int) $result['data']['job']['invalid_rows']);
    }

    private function versionForJob(int $jobId): int
    {
        $db = Database::connect();
        return (int) $db->table('psych_import_jobs')->where('id', $jobId)->get()->getRowArray()['psych_instrument_version_id'];
    }
}
