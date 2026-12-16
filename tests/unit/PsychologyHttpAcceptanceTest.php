<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Exceptions\PageNotFoundException;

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
        try {
            $this->get('api/psychology/jadwal/1/results');
            self::fail('Participant realm must not register a Psychology result endpoint.');
        } catch (PageNotFoundException $exception) {
            self::assertStringContainsString(
                "api/psychology/jadwal/1/results",
                $exception->getMessage()
            );
        }
    }
}
