<?php

namespace App\Controllers\Api\Manager\Psychology;

use App\Controllers\BaseController;
use App\Services\PsychologyInstrumentService;
use App\Traits\ApiResponseTrait;

class PsychologyInstrumentController extends BaseController
{
    use ApiResponseTrait;

    public function index()
    {
        return $this->respondData((new PsychologyInstrumentService())->list((int) $this->request->getGet('kegiatan_id')));
    }

    public function create(string $kegiatanId)
    {
        return $this->respondData((new PsychologyInstrumentService())->create((int) $kegiatanId, $this->payload(), $this->actor()));
    }

    public function detail(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->detail((int) $versionId));
    }

    public function updateIdentity(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->updateIdentity(
            (int) $versionId, $this->payload(), $this->actor()
        ));
    }

    public function createVersion(string $instrumentId)
    {
        return $this->respondData((new PsychologyInstrumentService())->createVersion((int) $instrumentId, $this->payload(), $this->actor()));
    }

    public function saveSection(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->saveSection((int) $versionId, null, $this->payload(), $this->actor()));
    }

    public function updateSection(string $versionId, string $sectionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->saveSection((int) $versionId, (int) $sectionId, $this->payload(), $this->actor()));
    }

    public function assignItem(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->assignItem((int) $versionId, $this->payload(), $this->actor()));
    }

    public function createItem(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->createItem((int) $versionId, $this->payload(), $this->actor()));
    }

    public function reviseItem(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->reviseItem((int) $versionId, $this->payload(), $this->actor()));
    }

    public function createDimension(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->createDimension((int) $versionId, $this->payload()));
    }

    public function saveNorm(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->saveNorm((int) $versionId, $this->payload()));
    }

    public function saveScoringConfig(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->saveScoringConfig((int) $versionId, $this->payload(), $this->actor()));
    }

    public function preflight(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->preflight((int) $versionId));
    }

    public function publish(string $versionId)
    {
        return $this->respondData((new PsychologyInstrumentService())->publish((int) $versionId, $this->actor()));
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
            ? $this->apiSuccess($result['data'] ?? [], $result['status'] ?? 200)
            : $this->apiError($result['code'], $result['message'], $result['status']);
    }
}
