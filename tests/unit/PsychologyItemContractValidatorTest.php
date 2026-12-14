<?php

use App\Services\PsychologyItemContractValidator;
use CodeIgniter\Test\CIUnitTestCase;

final class PsychologyItemContractValidatorTest extends CIUnitTestCase
{
    private function section(string $mode = 'SINGLE_CHOICE', string $type = 'OBJECTIVE'): array
    {
        return ['response_mode' => $mode, 'section_type' => $type];
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'item_type' => 'SINGLE_CHOICE',
            'max_point' => 2,
            'reverse_scoring' => false,
            'options' => [
                ['option_key' => 'A', 'content_html' => 'Pilihan A'],
                ['option_key' => 'B', 'content_html' => 'Pilihan B'],
            ],
            'score_map' => [
                ['option_key' => 'A', 'dimension_id' => 10, 'response_role' => 'SELECT', 'points' => 1],
                ['option_key' => 'A', 'dimension_id' => 11, 'response_role' => 'SELECT', 'points' => 1],
                ['option_key' => 'B', 'dimension_id' => 10, 'response_role' => 'REVERSE', 'points' => 0],
                ['option_key' => 'B', 'dimension_id' => 11, 'response_role' => 'IGNORE', 'points' => 0],
            ],
            'dimension_map' => [
                ['dimension_id' => 10, 'weight_percent' => 50],
                ['dimension_id' => 11, 'weight_percent' => 50],
            ],
        ], $overrides);
    }

    public function testMatrixRequiresCompleteUniqueOptionDimensionTuplesAndAllocation(): void
    {
        self::assertSame([], PsychologyItemContractValidator::validate(
            $this->payload(), $this->section(), [10, 11], 'MATRIX'
        ));

        $missing = $this->payload();
        array_pop($missing['score_map']);
        self::assertContains(
            'Matriks harus memuat tepat satu baris untuk setiap kombinasi opsi × dimensi.',
            PsychologyItemContractValidator::validate($missing, $this->section(), [10, 11], 'MATRIX')
        );

        $duplicate = $this->payload();
        $duplicate['score_map'][] = $duplicate['score_map'][0];
        self::assertContains(
            'Kombinasi opsi × dimensi pada matriks tidak boleh duplikat.',
            PsychologyItemContractValidator::validate($duplicate, $this->section(), [10, 11], 'MATRIX')
        );

        $incompleteAllocation = $this->payload();
        array_pop($incompleteAllocation['dimension_map']);
        self::assertContains(
            'Alokasi harus mencakup setiap dimensi versi tepat satu kali.',
            PsychologyItemContractValidator::validate($incompleteAllocation, $this->section(), [10, 11], 'MATRIX')
        );
    }

    public function testManualModelRejectsMatrixButRequiresFullDimensionAllocation(): void
    {
        $payload = $this->payload(['score_map' => []]);
        self::assertSame([], PsychologyItemContractValidator::validate(
            $payload, $this->section(), [10, 11], 'MANUAL'
        ));

        $withMatrix = $this->payload();
        self::assertContains(
            'Model MANUAL tidak menggunakan matriks skor MATRIX.',
            PsychologyItemContractValidator::validate($withMatrix, $this->section(), [10, 11], 'MANUAL')
        );

        $mostLeast = $this->payload(['item_type' => 'MOST_LEAST', 'score_map' => []]);
        self::assertContains(
            'MOST_LEAST hanya didukung pada model penskoran MATRIX.',
            PsychologyItemContractValidator::validate($mostLeast, $this->section('MOST_LEAST'), [10, 11], 'MANUAL')
        );

        $manualReverse = $this->payload(['score_map' => [], 'reverse_scoring' => true]);
        self::assertContains(
            'Model MANUAL tidak menggunakan reverse scoring otomatis.',
            PsychologyItemContractValidator::validate($manualReverse, $this->section(), [10, 11], 'MANUAL')
        );
    }

    public function testMostLeastKeepsExplicitNegativeLeastPointsWithoutReverseScoring(): void
    {
        $payload = $this->payload([
            'item_type' => 'MOST_LEAST',
            'max_point' => 1,
            'reverse_scoring' => false,
            'score_map' => [
                ['option_key' => 'A', 'dimension_id' => 10, 'response_role' => 'MOST', 'points' => 2],
                ['option_key' => 'A', 'dimension_id' => 11, 'response_role' => 'LEAST', 'points' => -1],
                ['option_key' => 'B', 'dimension_id' => 10, 'response_role' => 'LEAST', 'points' => -1],
                ['option_key' => 'B', 'dimension_id' => 11, 'response_role' => 'MOST', 'points' => 1],
            ],
        ]);
        self::assertSame([], PsychologyItemContractValidator::validate(
            $payload, $this->section('MOST_LEAST'), [10, 11], 'MATRIX'
        ));

        $payload['reverse_scoring'] = true;
        self::assertContains(
            'MOST_LEAST tidak boleh menggunakan reverse scoring tingkat item.',
            PsychologyItemContractValidator::validate($payload, $this->section('MOST_LEAST'), [10, 11], 'MATRIX')
        );
    }

    public function testReverseScoringIsRestrictedToSingleChoice(): void
    {
        $payload = $this->payload(['reverse_scoring' => true]);
        self::assertContains(
            'Reverse scoring tingkat item hanya didukung pada respons pilihan tunggal.',
            PsychologyItemContractValidator::validate($payload, $this->section('LIKERT'), [10, 11], 'MATRIX')
        );
    }

    public function testWrittenManualItemDoesNotRequireOptionsOrMatrixButNeedsAllocation(): void
    {
        $payload = [
            'item_type' => 'TEXT', 'max_point' => 10, 'reverse_scoring' => false,
            'options' => [], 'score_map' => [],
            'dimension_map' => [
                ['dimension_id' => 10, 'weight_percent' => 100],
            ],
        ];
        self::assertSame([], PsychologyItemContractValidator::validate(
            $payload, $this->section('TEXT', 'WRITTEN'), [10], 'MANUAL'
        ));
    }

    public function testManualEditorMostLeastUsesOneExplicitRolePerOptionDimensionTuple(): void
    {
        $source = file_get_contents(dirname(APPPATH) . '/assets/js/manager-psychology-instruments.js');
        self::assertIsString($source);
        self::assertStringContainsString("['MOST','Sesuai (MOST)'],['LEAST','Tidak Sesuai (LEAST)'],['IGNORE','Abaikan (IGNORE)']", $source);
        self::assertStringNotContainsString("const requiredRoles = mostLeast ? ['MOST', 'LEAST']", $source);
        self::assertStringContainsString("mostLeast ? '' : 'SELECT'", $source);
        self::assertStringContainsString("itemResponseMode !== 'SINGLE_CHOICE'", $source);
    }


    public function testManualAndWordImportUseTheSameContractAndMatrixMaximum(): void
    {
        $payload = $this->payload(['max_point' => 99]);
        self::assertStringContainsString(
            'Skor maksimum harus sama dengan skor maksimum teoretis matriks',
            implode(' ', PsychologyItemContractValidator::validate($payload, $this->section(), [10, 11], 'MATRIX'))
        );
        $instrument = file_get_contents(APPPATH . 'Services/PsychologyInstrumentService.php');
        $importer = file_get_contents(APPPATH . 'Services/PsychologyImportService.php');
        self::assertIsString($instrument);
        self::assertIsString($importer);
        self::assertSame(2, substr_count($instrument, 'PsychologyItemContractValidator::validate'));
        self::assertStringContainsString('PsychologyItemContractValidator::validate', $importer);
    }


    public function testReverseMatrixRoleIsNotOfferedForV1ResponseModes(): void
    {
        $payload = $this->payload([
            'item_type' => 'SELECT_ONE',
            'score_map' => [
                ['option_key' => 'A', 'dimension_id' => 10, 'response_role' => 'REVERSE', 'points' => 1],
                ['option_key' => 'A', 'dimension_id' => 11, 'response_role' => 'SELECT', 'points' => 1],
                ['option_key' => 'B', 'dimension_id' => 10, 'response_role' => 'SELECT', 'points' => 0],
                ['option_key' => 'B', 'dimension_id' => 11, 'response_role' => 'IGNORE', 'points' => 0],
            ],
        ]);
        self::assertNotEmpty(PsychologyItemContractValidator::validate(
            $payload, $this->section('SELECT_ONE'), [10, 11], 'MATRIX'
        ));
    }

}
