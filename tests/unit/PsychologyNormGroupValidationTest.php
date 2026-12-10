<?php

use App\Services\PsychologyInstrumentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyNormGroupValidationTest extends CIUnitTestCase
{
    private function isValid(string $group): bool
    {
        $service = new PsychologyInstrumentService();
        $method = new ReflectionMethod($service, 'isValidNormGroup');
        return $method->invoke($service, $group);
    }

    public function testEmptyPopulationKeyIsAcceptedForGeneralNorms(): void
    {
        $this->assertTrue($this->isValid(''));
    }

    public function testNormalizedPopulationKeyFormatIsAccepted(): void
    {
        $this->assertTrue($this->isValid('KELAS_7.A'));
    }

    public function testInvalidPopulationKeyIsRejected(): void
    {
        $this->assertFalse($this->isValid(' KELAS 7 '));
        $this->assertFalse($this->isValid('-KELAS'));
        $this->assertFalse($this->isValid(str_repeat('A', 65)));
    }
}
