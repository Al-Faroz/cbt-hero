<?php

use App\Services\AttemptOwnershipService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AttemptResetAccessResumeTest extends CIUnitTestCase
{
    public function testNewClientCanBindOnlyAfterManagerResetPause(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => null,
            'client_generation' => 3,
            'pause_started_at' => '2026-12-10 12:00:00',
        ];

        $this->assertNull($service->validateClientForResume(
            $attempt,
            'client-new-uuid-0001',
            3,
            'Reset Akses oleh Manager',
            '2026-12-10T12:01:00+07:00'
        ));
    }

    public function testNewClientCannotBindWithoutOpenPause(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => null,
            'client_generation' => 3,
            'pause_started_at' => null,
        ];

        $error = $service->validateClientForResume($attempt, 'client-new-uuid-0001', 3, null, null);

        $this->assertSame('CLIENT_MISMATCH', $error['code']);
    }

    public function testFullscreenPauseCannotUseResetAccessRebind(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => null,
            'client_generation' => 3,
            'pause_started_at' => '2026-12-10 12:00:00',
        ];

        $error = $service->validateClientForResume(
            $attempt,
            'client-new-uuid-0001',
            3,
            'FULLSCREEN_EXIT',
            '2026-12-10T12:01:00+07:00'
        );

        $this->assertSame('CLIENT_MISMATCH', $error['code']);
    }

    public function testResetAccessRebindStillRequiresCurrentGeneration(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => null,
            'client_generation' => 3,
            'pause_started_at' => '2026-12-10 12:00:00',
        ];

        $error = $service->validateClientForResume(
            $attempt,
            'client-new-uuid-0001',
            2,
            'Reset Akses oleh Manager',
            '2026-12-10T12:01:00+07:00'
        );

        $this->assertSame('CLIENT_GENERATION_MISMATCH', $error['code']);
    }

    public function testOldSessionCannotRebindAfterReset(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => null,
            'client_generation' => 3,
            'pause_started_at' => '2026-12-10 12:00:00',
        ];

        $error = $service->validateClientForResume(
            $attempt,
            'client-new-uuid-0001',
            3,
            'Reset Akses oleh Manager',
            '2026-12-10T11:59:00+07:00'
        );

        $this->assertSame('REAUTH_REQUIRED', $error['code']);
    }

    public function testSessionCreatedInSameSecondAsResetIsNotAccepted(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => null,
            'client_generation' => 3,
            'pause_started_at' => '2026-12-10 12:00:00',
        ];

        $error = $service->validateClientForResume(
            $attempt,
            'client-new-uuid-0001',
            3,
            'Reset Akses oleh Manager',
            '2026-12-10T12:00:00+07:00'
        );

        $this->assertSame('REAUTH_REQUIRED', $error['code']);
    }

    public function testExistingClientBindingCannotBeTakenOver(): void
    {
        $service = new AttemptOwnershipService();
        $attempt = [
            'client_uuid' => 'client-original-uuid-001',
            'client_generation' => 3,
            'pause_started_at' => '2026-12-10 12:00:00',
        ];

        $error = $service->validateClientForResume(
            $attempt,
            'client-new-uuid-0001',
            3,
            'Reset Akses oleh Manager',
            '2026-12-10T12:01:00+07:00'
        );

        $this->assertSame('CLIENT_MISMATCH', $error['code']);
    }
}
