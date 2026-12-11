<?php

use App\Services\ParticipantSessionGuardService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ParticipantSessionGuardServiceTest extends CIUnitTestCase
{
    private function database(?array $row): object
    {
        return new class($row) {
            public function __construct(private ?array $row) {}
            public function query(string $sql, array $bindings): object
            {
                if (!str_contains($sql, 'FOR UPDATE') || $bindings !== [17]) {
                    throw new RuntimeException('Unexpected participant lock query.');
                }
                return new class($this->row) {
                    public function __construct(private ?array $row) {}
                    public function getRowArray(): ?array { return $this->row; }
                };
            }
        };
    }

    public function testActiveParticipantWithMatchingCredentialRevisionIsAccepted(): void
    {
        $guard = new ParticipantSessionGuardService();
        $this->assertNull($guard->lockActive($this->database([
            'id' => 17, 'status' => 'ACTIVE', 'credential_revision' => 4,
        ]), 17, 4));
    }

    public function testCredentialRevisionChangeRevokesInFlightRequest(): void
    {
        $guard = new ParticipantSessionGuardService();
        $error = $guard->lockActive($this->database([
            'id' => 17, 'status' => 'ACTIVE', 'credential_revision' => 5,
        ]), 17, 4);

        $this->assertSame('SESSION_REVOKED', $error['code']);
        $this->assertSame(401, $error['status']);
    }

    public function testInactiveParticipantCannotMutateAttempt(): void
    {
        $guard = new ParticipantSessionGuardService();
        $error = $guard->lockActive($this->database([
            'id' => 17, 'status' => 'INACTIVE', 'credential_revision' => 4,
        ]), 17, 4);

        $this->assertSame('AUTH_REQUIRED', $error['code']);
    }

    public function testMissingParticipantCannotMutateAttempt(): void
    {
        $guard = new ParticipantSessionGuardService();
        $error = $guard->lockActive($this->database(null), 17, 4);

        $this->assertSame('AUTH_REQUIRED', $error['code']);
    }
}
