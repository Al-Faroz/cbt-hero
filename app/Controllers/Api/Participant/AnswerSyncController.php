<?php

namespace App\Controllers\Api\Participant;

use App\Controllers\BaseController;
use App\Services\AnswerSyncService;
use App\Traits\ApiResponseTrait;

class AnswerSyncController extends BaseController
{
    use ApiResponseTrait;

    public function sync(string $attemptId)
    {
        $auth = session()->get('participant_auth');
        $json = $this->request->getJSON(true);

        $result = (new AnswerSyncService())->sync(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            is_array($json) ? $json : [],
            trim((string) $this->request->getHeaderLine('X-CBT-Client-Id')),
            (int) $this->request->getHeaderLine('X-CBT-Client-Generation'),
            is_scalar($auth['credential_revision'] ?? null) ? (int) $auth['credential_revision'] : null
        );

        return ($result['ok'] ?? false)
            ? $this->apiSuccess($result['data'], $result['status'])
            : $this->apiError($result['code'], $result['message'], $result['status']);
    }
}
