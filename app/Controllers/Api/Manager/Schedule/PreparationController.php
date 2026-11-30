<?php

namespace App\Controllers\Api\Manager\Schedule;

use App\Controllers\BaseController;
use App\Services\PreparationService;
use App\Traits\ApiResponseTrait;
use Config\Database;

class PreparationController extends BaseController
{
    use ApiResponseTrait;

    public function status(string $jadwalId)
    {
        return $this->respondData($this->service((int) $jadwalId)->status((int) $jadwalId));
    }

    public function prepare(string $jadwalId)
    {
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
        return $this->respondData($this->service((int) $jadwalId)->prepare(
            (int) $jadwalId,
            $this->payload(),
            $key,
            $this->actor(),
            false
        ));
    }

    public function rebuild(string $jadwalId)
    {
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
        return $this->respondData($this->service((int) $jadwalId)->prepare(
            (int) $jadwalId,
            $this->payload(),
            $key,
            $this->actor(),
            true
        ));
    }

    public function assignments(string $jadwalId)
    {
        $service = $this->service((int) $jadwalId);
        return $this->respondData($service instanceof \App\Services\PsychologyPreparationService
            ? $service->assignments((int) $jadwalId)
            : $service->assignments((int) $jadwalId, $this->request->getGet()));
    }

    public function detail(string $assignmentId)
    {
        $db = Database::connect();
        $row = $db->table('prepared_assignment')->where('id', (int) $assignmentId)->get()->getRowArray();
        return $this->respondData($row !== null && !empty($row['psych_instrument_version_id'])
            ? (new \App\Services\PsychologyPreparationService())->detail((int) $assignmentId)
            : (new PreparationService())->detail((int) $assignmentId));
    }

    private function service(int $jadwalId): PreparationService|\App\Services\PsychologyPreparationService
    {
        $row = Database::connect()->table('jadwal')->select('psych_instrument_id')
            ->where('id', $jadwalId)->get()->getRowArray();
        return $row !== null && $row['psych_instrument_id'] !== null
            ? new \App\Services\PsychologyPreparationService()
            : new PreparationService();
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);
        return is_array($json) ? $json : [];
    }

    private function actor(): array
    {
        return [
            'user_id' => (int) (session()->get('manager_auth')['user_id'] ?? 0),
            'ip' => $this->request->getIPAddress(),
            'agent' => (string) $this->request->getUserAgent(),
        ];
    }

    private function respondData(array $result)
    {
        return ($result['ok'] ?? false)
            ? $this->apiSuccess($result['data'], $result['status'])
            : $this->apiError(
                $result['code'],
                $result['message'],
                $result['status'],
                $result['fields'] ?? []
            );
    }
}
