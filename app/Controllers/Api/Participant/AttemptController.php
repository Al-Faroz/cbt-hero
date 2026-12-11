<?php

namespace App\Controllers\Api\Participant;

use App\Controllers\BaseController;
use App\Services\AttemptResumeService;
use App\Services\AttemptFullscreenGuardService;
use App\Services\AttemptRuntimeService;
use App\Services\AttemptStartService;
use App\Traits\ApiResponseTrait;

class AttemptController extends BaseController
{
    use ApiResponseTrait;

    public function start(string $jadwalId)
    {
        $auth = session()->get('participant_auth');
        $payload = $this->payload();
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));

        return $this->respond((new AttemptStartService())->start(
            (int) $auth['peserta_id'],
            (int) $jadwalId,
            $payload,
            $key,
            is_scalar($auth['credential_revision'] ?? null) ? (int) $auth['credential_revision'] : null
        ));
    }

    public function resume(string $attemptId)
    {
        $auth = session()->get('participant_auth');
        $payload = $this->payload();
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));

        return $this->respond((new AttemptResumeService())->resume(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            $payload,
            $key,
            is_scalar($auth['login_at'] ?? null) ? (string) $auth['login_at'] : null,
            is_scalar($auth['credential_revision'] ?? null) ? (int) $auth['credential_revision'] : null
        ));
    }

    public function fullscreenPause(string $attemptId)
    {
        $auth = session()->get('participant_auth');
        $payload = $this->payload();
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));

        return $this->respond((new AttemptFullscreenGuardService())->pause(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            $payload,
            $this->clientUuid(),
            $this->clientGeneration(),
            $key,
            is_scalar($auth['credential_revision'] ?? null) ? (int) $auth['credential_revision'] : null
        ));
    }

    public function fullscreenResume(string $attemptId)
    {
        $auth = session()->get('participant_auth');
        $payload = $this->payload();
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));

        return $this->respond((new AttemptFullscreenGuardService())->resume(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            $payload,
            $this->clientUuid(),
            $this->clientGeneration(),
            $key,
            is_scalar($auth['credential_revision'] ?? null) ? (int) $auth['credential_revision'] : null
        ));
    }

    public function status(string $attemptId)
    {
        $auth = session()->get('participant_auth');

        return $this->respond((new AttemptRuntimeService())->status(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            $this->clientUuid(),
            $this->clientGeneration(),
            $this->sinceRevision()
        ));
    }

    public function revisions(string $attemptId)
    {
        $auth = session()->get('participant_auth');
        $since = $this->request->getGet('since');
        $since = is_scalar($since)
            ? filter_var($since, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : false;

        return $this->respond((new AttemptRuntimeService())->revisions(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            $this->clientUuid(),
            $this->clientGeneration(),
            is_int($since) ? $since : 0
        ));
    }

    private function sinceRevision(): int
    {
        $value = $this->request->getGet('since');
        $parsed = is_scalar($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : false;
        return is_int($parsed) ? $parsed : 0;
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);
        return is_array($json) ? $json : [];
    }

    private function clientUuid(): string
    {
        return trim((string) $this->request->getHeaderLine('X-CBT-Client-Id'));
    }

    private function clientGeneration(): int
    {
        return (int) $this->request->getHeaderLine('X-CBT-Client-Generation');
    }

    private function respond(array $result)
    {
        return ($result['ok'] ?? false)
            ? $this->apiSuccess($result['data'], $result['status'])
            : $this->apiError($result['code'], $result['message'], $result['status'], $result['fields'] ?? []);
    }
}
