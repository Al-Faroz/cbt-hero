<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class PsychologyHttpAcceptanceTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testUnauthenticatedManagerPsychologyApiIsRejectedOverHttp(): void
    {
        $response = $this->get('manager/api/psychology/instruments');

        $response->assertStatus(401);
        $response->assertJSONFragment([
            'error' => [
                'code' => 'AUTH_REQUIRED',
            ],
        ]);
    }

    public function testPsychologyResultEndpointIsNotExposedInParticipantRealm(): void
    {
        $response = $this->get('api/psychology/jadwal/1/results');

        $response->assertStatus(404);
    }
}
