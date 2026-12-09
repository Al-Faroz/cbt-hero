<?php

use App\\Services\\PsychologyAnswerService;
use CodeIgniter\\Test\\CIUnitTestCase;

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
}
