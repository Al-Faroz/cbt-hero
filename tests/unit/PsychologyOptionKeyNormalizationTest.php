<?php

use App\Services\PsychologyInstrumentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class PsychologyOptionKeyNormalizationTest extends CIUnitTestCase
{
    public function testOptionAndMatrixKeysAreCanonicalizedTogether(): void
    {
        $service = new PsychologyInstrumentService();
        $method = new ReflectionMethod($service, 'normalizeOptionKeys');

        [$options, $scoreMap] = $method->invoke($service, [
            ['option_key' => ' a ', 'content_html' => 'Pilihan A'],
            ['option_key' => 'b', 'content_html' => 'Pilihan B'],
        ], [
            ['option_key' => 'a', 'dimension_id' => 10, 'points' => 2],
            ['option_key' => ' B ', 'dimension_id' => 10, 'points' => 1],
        ]);

        $this->assertSame(['A', 'B'], array_column($options, 'option_key'));
        $this->assertSame(['A', 'B'], array_column($scoreMap, 'option_key'));
        $this->assertSame(10, $scoreMap[0]['dimension_id']);
        $this->assertSame(2, $scoreMap[0]['points']);
    }

    public function testNonArrayPayloadIsPreservedForTheCallerValidation(): void
    {
        $service = new PsychologyInstrumentService();
        $method = new ReflectionMethod($service, 'normalizeOptionKeys');

        [$options, $scoreMap] = $method->invoke($service, 'invalid-options', null);

        $this->assertSame('invalid-options', $options);
        $this->assertNull($scoreMap);
    }

    public function testDuplicateKeysBecomeIdenticalAfterNormalization(): void
    {
        $service = new PsychologyInstrumentService();
        $method = new ReflectionMethod($service, 'normalizeOptionKeys');

        [$options] = $method->invoke($service, [
            ['option_key' => 'a'],
            ['option_key' => ' A '],
        ], []);

        $keys = array_column($options, 'option_key');
        $this->assertSame($keys[0], $keys[1]);
    }
}
