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

}
