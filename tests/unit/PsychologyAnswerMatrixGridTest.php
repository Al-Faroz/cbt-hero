<?php

use App\Services\PsychologyAnswerService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyAnswerMatrixGridTest extends CIUnitTestCase
{
    private function checkGrid(array $options, array $dimensions, array $rows): bool
    {
        $service = new PsychologyAnswerService();
        $method = new ReflectionMethod($service, 'matrixGridIsComplete');
        return $method->invoke($service, $options, $dimensions, $rows);
    }

    public function testCompleteOptionDimensionGridIsAccepted(): void
    {
        $this->assertTrue($this->checkGrid([11, 12], [21, 22], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21],
            ['psych_option_id' => 11, 'psych_dimension_id' => 22],
            ['psych_option_id' => 12, 'psych_dimension_id' => 21],
            ['psych_option_id' => 12, 'psych_dimension_id' => 22],
        ]));
    }

    public function testMissingOptionDimensionCellIsRejected(): void
    {
        $this->assertFalse($this->checkGrid([11, 12], [21, 22], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21],
            ['psych_option_id' => 11, 'psych_dimension_id' => 22],
            ['psych_option_id' => 12, 'psych_dimension_id' => 21],
        ]));
    }

    public function testDuplicateTupleIsRejected(): void
    {
        $this->assertFalse($this->checkGrid([11], [21], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21],
            ['psych_option_id' => 11, 'psych_dimension_id' => 21],
        ]));
    }

    public function testReferenceOutsideVersionGridIsRejected(): void
    {
        $this->assertFalse($this->checkGrid([11], [21], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21],
            ['psych_option_id' => 11, 'psych_dimension_id' => 99],
        ]));
    }
    public function testMultipleChoiceTheoreticalMaximumSumsOptionScores(): void
    {
        $service = new PsychologyAnswerService();
        $method = new ReflectionMethod($service, 'matrixTheoreticalMaximum');
        $maximum = $method->invoke($service, [11, 12], [21], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21, 'points' => 2, 'response_role' => 'SELECT'],
            ['psych_option_id' => 12, 'psych_dimension_id' => 21, 'points' => 3, 'response_role' => 'SELECT'],
        ], 'MULTIPLE_CHOICE', false, 'MULTIPLE_CHOICE');
        $this->assertSame(5.0, $maximum);
    }

    public function testSingleChoiceReverseTheoreticalMaximumUsesMinimumOptionTotal(): void
    {
        $service = new PsychologyAnswerService();
        $method = new ReflectionMethod($service, 'matrixTheoreticalMaximum');
        $maximum = $method->invoke($service, [11, 12], [21, 22], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21, 'points' => 3, 'response_role' => 'SELECT'],
            ['psych_option_id' => 11, 'psych_dimension_id' => 22, 'points' => 1, 'response_role' => 'SELECT'],
            ['psych_option_id' => 12, 'psych_dimension_id' => 21, 'points' => 1, 'response_role' => 'SELECT'],
            ['psych_option_id' => 12, 'psych_dimension_id' => 22, 'points' => 2, 'response_role' => 'SELECT'],
        ], 'SINGLE_CHOICE', true, 'SINGLE_CHOICE');
        $this->assertSame(2.0, $maximum);
    }

    public function testMostLeastTheoreticalMaximumDoublesDimensionScaleMaxima(): void
    {
        $service = new PsychologyAnswerService();
        $method = new ReflectionMethod($service, 'matrixTheoreticalMaximum');
        $maximum = $method->invoke($service, [11, 12], [21, 22], [
            ['psych_option_id' => 11, 'psych_dimension_id' => 21, 'points' => 3, 'response_role' => 'SELECT'],
            ['psych_option_id' => 11, 'psych_dimension_id' => 22, 'points' => 1, 'response_role' => 'SELECT'],
            ['psych_option_id' => 12, 'psych_dimension_id' => 21, 'points' => 1, 'response_role' => 'SELECT'],
            ['psych_option_id' => 12, 'psych_dimension_id' => 22, 'points' => 2, 'response_role' => 'SELECT'],
        ], 'SINGLE_CHOICE', false, 'MOST_LEAST');
        $this->assertSame(10.0, $maximum);
    }

    private function validateManualMap(array $meta, array $dimensions): array
    {
        $service = new App\Services\PsychologyScoringService();
        $method = new ReflectionMethod($service, 'validatedDimensionMap');
        return $method->invoke($service, $meta, $dimensions);
    }

    public function testManualDimensionMapAcceptsUniqueWeightsTotalingOneHundred(): void
    {
        $this->assertSame([21 => 60.0, 22 => 40.0], $this->validateManualMap([
            'dimension_map' => [
                ['psych_dimension_id' => 21, 'weight_percent' => 60],
                ['psych_dimension_id' => 22, 'weight_percent' => 40],
            ],
        ], [21, 22]));
    }

    public function testManualDimensionMapRejectsWeightsNotTotalingOneHundred(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateManualMap(['dimension_map' => [
            ['psych_dimension_id' => 21, 'weight_percent' => 60],
            ['psych_dimension_id' => 22, 'weight_percent' => 30],
        ]], [21, 22]);
    }

    public function testManualDimensionMapRejectsDuplicateDimension(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateManualMap(['dimension_map' => [
            ['psych_dimension_id' => 21, 'weight_percent' => 50],
            ['psych_dimension_id' => 21, 'weight_percent' => 50],
        ]], [21]);
    }

    public function testManualDimensionMapRejectsDimensionOutsideVersion(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateManualMap(['dimension_map' => [
            ['psych_dimension_id' => 99, 'weight_percent' => 100],
        ]], [21]);
    }

    private function validateSnapshotBounds(float $total, float $maximum, array $dimensions, array $dimensionMaxima): void
    {
        $service = new App\\Services\\PsychologyScoringService();
        $method = new ReflectionMethod($service, 'assertSnapshotScoreBounds');
        $method->invoke($service, $total, $maximum, $dimensions, $dimensionMaxima);
    }

    public function testSnapshotBoundsAcceptValidMatrixAndManualAggregates(): void
    {
        $this->validateSnapshotBounds(7.5, 10.0, [
            21 => ['raw_score' => 3.0],
            22 => ['raw_score' => 4.5],
        ], [21 => 4.0, 22 => 6.0]);
        $this->assertTrue(true);
    }

    public function testSnapshotBoundsRejectDimensionAboveTheoreticalMaximum(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateSnapshotBounds(8.0, 10.0, [
            21 => ['raw_score' => 6.0],
            22 => ['raw_score' => 2.0],
        ], [21 => 5.0, 22 => 5.0]);
    }

    public function testSnapshotBoundsRejectTotalAboveTheoreticalMaximum(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateSnapshotBounds(10.5, 10.0, [
            21 => ['raw_score' => 10.5],
        ], [21 => 10.5]);
    }

    public function testSnapshotBoundsRejectDimensionTotalMismatch(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateSnapshotBounds(8.0, 10.0, [
            21 => ['raw_score' => 3.0],
            22 => ['raw_score' => 4.0],
        ], [21 => 5.0, 22 => 5.0]);
    }

    public function testSnapshotBoundsRejectNonFiniteDimensionMaximum(): void
    {
        $this->expectException(RuntimeException::class);
        $this->validateSnapshotBounds(1.0, 10.0, [
            21 => ['raw_score' => 1.0],
        ], [21 => INF]);
    }

}
