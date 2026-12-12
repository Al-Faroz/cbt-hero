<?php

use App\Services\PsychologyInstrumentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyNormRangeValidationTest extends CIUnitTestCase
{
    private function validate(array $rows, array $dimensionIds = [11, 12], array $scoreMaxima = []): array
    {
        $service = new PsychologyInstrumentService();
        $method = new ReflectionMethod($service, 'validateNormRangeRows');
        return $method->invoke($service, $rows, $dimensionIds, $scoreMaxima);
    }

    private function row(int $id, ?float $min, ?float $max, string $group = 'GRADE_7', ?int $dimensionId = null): array
    {
        return [
            'id' => $id, 'norm_group' => $group, 'psych_dimension_id' => $dimensionId,
            'min_score' => $min, 'max_score' => $max,
            'category' => 'SEDANG', 'interpretation' => 'Interpretasi norma',
            'sort_order' => $id,
        ];
    }

    public function testOpenEndedSeparatedRangesAreValidAndReportGaps(): void
    {
        $result = $this->validate([
            $this->row(1, null, 20),
            $this->row(2, 21, 40),
            $this->row(3, 41, null),
        ]);

        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['warnings']);
    }

    public function testGapsAreWarningsRatherThanErrors(): void
    {
        $result = $this->validate([
            $this->row(1, 0, 20),
            $this->row(2, 25, 40),
        ]);

        $this->assertSame([], $result['errors']);
        $this->assertCount(1, $result['warnings']);
    }

    public function testSharedInclusiveBoundaryIsAnOverlap(): void
    {
        $result = $this->validate([
            $this->row(1, 0, 20),
            $this->row(2, 20, 40),
        ]);

        $this->assertNotSame([], $result['errors']);
    }

    public function testNestedRangeDoesNotHideLaterOverlapWithOuterRange(): void
    {
        $result = $this->validate([
            $this->row(1, 0, 100),
            $this->row(2, 10, 20),
            $this->row(3, 30, 40),
        ]);

        $this->assertCount(2, $result['errors']);
        $this->assertStringContainsString('Rentang norma #3', implode(' ', $result['errors']));
    }

    public function testDifferentPopulationOrDimensionScopesDoNotOverlap(): void
    {
        $result = $this->validate([
            $this->row(1, 0, 100, 'GRADE_7', 11),
            $this->row(2, 0, 100, 'GRADE_8', 11),
            $this->row(3, 0, 100, 'GRADE_7', 12),
            $this->row(4, 0, 100, 'GRADE_7', null),
        ]);

        $this->assertSame([], $result['errors']);
    }

    public function testInvalidBoundsAndForeignDimensionAreRejected(): void
    {
        $result = $this->validate([
            $this->row(1, 30, 20),
            $this->row(2, null, null),
            array_replace($this->row(3, 0, 10), ['min_score' => 'not-a-number']),
            array_replace($this->row(4, 0, 10, 'GRADE_7', 99), ['category' => '']),
        ]);

        $this->assertCount(4, $result['errors']);
    }

    public function testMissingOrNonCanonicalPopulationKeyIsRejected(): void
    {
        $result = $this->validate([
            $this->row(1, 0, 10, ''),
            $this->row(2, 11, 20, 'grade_7'),
            $this->row(3, 21, 30, 'GRADE 7'),
        ]);

        $this->assertCount(3, $result['errors']);
    }

    public function testZeroDimensionIdentifierIsRejectedWhenPersistedAsNonNull(): void
    {
        $result = $this->validate([
            array_replace($this->row(1, 0, 10), ['psych_dimension_id' => 0]),
        ]);

        $this->assertNotSame([], $result['errors']);
    }

    public function testSaveNormRejectsNegativeDimensionInsteadOfTreatingItAsTotal(): void
    {
        $service = new PsychologyInstrumentService();
        $result = $service->saveNorm(1, [
            'dimension_id' => -1,
            'norm_group' => 'GRADE_7',
            'category' => 'SEDANG',
            'interpretation' => 'Interpretasi',
            'min_score' => 0,
            'max_score' => 10,
            'sort_order' => 1,
        ]);

        $this->assertFalse($result['ok']);
        $this->assertSame(422, $result['status']);
    }

    public function testNormRangesMustStayWithinTotalAndDimensionTheoreticalMaxima(): void
    {
        $maxima = ['total' => 100.0, 'dimension:11' => 40.0, 'dimension:12' => 60.0];
        $valid = $this->validate([
            $this->row(1, 0, 100, 'GRADE_7'),
            $this->row(2, 0, 40, 'GRADE_7', 11),
            $this->row(3, 0, 60, 'GRADE_7', 12),
        ], [11, 12], $maxima);
        $this->assertSame([], $valid['errors']);

        $invalid = $this->validate([
            $this->row(4, 0, 101, 'GRADE_7'),
            $this->row(5, 0, 41, 'GRADE_7', 11),
        ], [11, 12], $maxima);
        $this->assertCount(2, $invalid['errors']);
        $this->assertStringContainsString('teoretis', implode(' ', $invalid['errors']));
    }

    public function testNegativeNormBoundsAreRejectedButOpenBoundsAreAllowed(): void
    {
        $maxima = ['total' => 100.0, 'dimension:11' => 40.0, 'dimension:12' => 60.0];
        $valid = $this->validate([
            $this->row(1, null, null, 'GRADE_7'),
            $this->row(2, null, 40, 'GRADE_7', 11),
        ], [11, 12], $maxima);
        $this->assertSame([], $valid['errors']);

        $invalid = $this->validate([
            $this->row(3, -1, 10, 'GRADE_7'),
            $this->row(4, 0, -0.5, 'GRADE_7', 11),
        ], [11, 12], $maxima);
        $this->assertCount(2, $invalid['errors']);
    }

    public function testInvalidSortOrderAndCategoryMetadataAreRejected(): void
    {
        $result = $this->validate([
            array_replace($this->row(1, 0, 10), ['sort_order' => -1]),
            array_replace($this->row(2, 11, 20), ['category' => str_repeat('A', 101)]),
            array_replace($this->row(3, 21, 30), ['interpretation' => str_repeat('A', 2001)]),
        ]);

        $this->assertCount(3, $result['errors']);
    }
}
