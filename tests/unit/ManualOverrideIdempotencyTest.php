<?php

use App\Services\ManualOverrideService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ManualOverrideIdempotencyTest extends CIUnitTestCase
{
    public function testPayloadHashIsStableForEquivalentFourDecimalScores(): void
    {
        $service = new ManualOverrideService();
        $method = new ReflectionMethod($service, 'payloadHash');

        $first = $method->invoke($service, 91, 12.5, 'Perlu koreksi');
        $retry = $method->invoke($service, 91, 12.5000, 'Perlu koreksi');

        $this->assertSame($first, $retry);
        $this->assertSame(64, strlen($first));
    }

    public function testPayloadHashChangesWhenResponseScoreOrReasonChanges(): void
    {
        $service = new ManualOverrideService();
        $method = new ReflectionMethod($service, 'payloadHash');
        $base = $method->invoke($service, 91, 12.5, 'Perlu koreksi');

        $this->assertNotSame($base, $method->invoke($service, 92, 12.5, 'Perlu koreksi'));
        $this->assertNotSame($base, $method->invoke($service, 91, 13.0, 'Perlu koreksi'));
        $this->assertNotSame($base, $method->invoke($service, 91, 12.5, 'Alasan berbeda'));
    }
}
