<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class PsychologyInstrumentService
{
    public function list(int $kegiatanId): array
    {
        if ($kegiatanId < 1) return $this->error(422, 'VALIDATION_FAILED', 'Kegiatan tidak valid.');
        $db = Database::connect();
        $kegiatan = $db->table('kegiatan')->where('id', $kegiatanId)->where('jenis', 'PSIKOLOGIS')->get()->getRowArray();
        if ($kegiatan === null) return $this->error(404, 'NOT_FOUND', 'Kegiatan Psikologis tidak ditemukan.');

        $items = $db->table('psych_instrument AS pi')
            ->select('pi.id, pi.nama, pi.category, pi.status, pi.scoring_model, pi.version_label, pi.notes, pi.updated_at')
            ->where('pi.kegiatan_id', $kegiatanId)->orderBy('pi.nama', 'ASC')->get()->getResultArray();
        foreach ($items as &$item) {
            $item['versions'] = $db->table('psych_instrument_version')
                ->select('id, version_no, version_label, status, fingerprint, locked_at, created_at')
                ->where('psych_instrument_id', (int) $item['id'])
                ->orderBy('version_no', 'DESC')->get()->getResultArray();
        }
        unset($item);
        return ['ok' => true, 'status' => 200, 'data' => ['kegiatan' => $kegiatan, 'items' => $items]];
    }

    public function create(int $kegiatanId, array $payload, array $actor): array
    {
        $name = trim($this->scalar($payload['nama'] ?? null));
        $notes = trim($this->scalar($payload['notes'] ?? null));
        $category = strtoupper(trim($this->scalar($payload['category'] ?? '')));
        $model = strtoupper(trim($this->scalar($payload['scoring_model'] ?? 'MATRIX')));
        if ($kegiatanId < 1 || $name === '' || mb_strlen($name) > 180 || $notes === ''
            || !in_array($category, ['PERSONALITY', 'INTEREST', 'ATTITUDE', 'MOTIVATION', 'LEARNING_STYLE'], true)
            || !in_array($model, ['MATRIX', 'MANUAL'], true)
            || mb_strlen($notes) > 10000) {
            return $this->error(422, 'VALIDATION_FAILED', 'Nama instrumen, model scoring, atau catatan belum valid.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $kegiatan = $db->query('SELECT * FROM kegiatan WHERE id = ? FOR UPDATE', [$kegiatanId])->getRowArray();
            if ($kegiatan === null || $kegiatan['jenis'] !== 'PSIKOLOGIS') {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Kegiatan Psikologis tidak ditemukan.');
            }
            $now = date('Y-m-d H:i:s');
            $db->table('psych_instrument')->insert([
                'kegiatan_id' => $kegiatanId, 'nama' => $name, 'category' => $category, 'version_label' => 'v1',
                'status' => 'DRAFT', 'scoring_model' => $model, 'allow_shuffle' => 0,
                'notes' => $notes === '' ? null : $notes,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
                'updated_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $instrumentId = (int) $db->insertID();
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId, 'version_no' => 1,
                'version_label' => 'v1', 'status' => 'DRAFT', 'scoring_model' => $model,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $versionId = (int) $db->insertID();
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'CREATE_PSYCH_INSTRUMENT', 'MASTER_UJIAN', 'Membuat instrumen psikologi ' . $name,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_instrument', $instrumentId, null, ['version_id' => $versionId, 'status' => 'DRAFT']);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit instrumen gagal.');
            return ['ok' => true, 'status' => 201, 'data' => ['instrument_id' => $instrumentId, 'version_id' => $versionId]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Create Psychology instrument failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Instrumen Psikologi tidak dapat dibuat.');
        }
    }

    public function updateIdentity(int $versionId, array $payload, array $actor): array
    {
        $name = trim($this->scalar($payload['nama'] ?? null));
        $category = strtoupper(trim($this->scalar($payload['category'] ?? '')));
        $notes = trim($this->scalar($payload['notes'] ?? null));
        if ($versionId < 1 || $name === '' || mb_strlen($name) > 180 || $notes === ''
            || !in_array($category, ['PERSONALITY', 'INTEREST', 'ATTITUDE', 'MOTIVATION', 'LEARNING_STYLE'], true)
            || mb_strlen($notes) > 10000) {
            return $this->error(422, 'VALIDATION_FAILED', 'Nama, kategori, atau keterangan instrumen belum valid.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $db->query(
                'SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE',
                [$versionId]
            )->getRowArray();
            if ($version === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'VERSION_LOCKED', 'Identitas hanya dapat diubah sebelum versi dikunci.');
            }

            $instrumentId = (int) $version['psych_instrument_id'];
            $instrument = $db->query(
                'SELECT * FROM psych_instrument WHERE id = ? FOR UPDATE',
                [$instrumentId]
            )->getRowArray();
            if ($instrument === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Instrumen Psikologi tidak ditemukan.');
            }
            $lockedVersions = (int) $db->query(
                "SELECT COUNT(*) AS total FROM psych_instrument_version
                 WHERE psych_instrument_id = ? AND (status <> 'DRAFT' OR locked_at IS NOT NULL)",
                [$instrumentId]
            )->getRowArray()['total'];
            if ($instrument['status'] !== 'DRAFT' || $lockedVersions > 0) {
                $db->transRollback();
                return $this->error(423, 'INSTRUMENT_LOCKED', 'Identitas tidak dapat diubah karena instrumen sudah memiliki versi terkunci atau terbit.');
            }

            $before = [
                'nama' => (string) $instrument['nama'],
                'category' => (string) $instrument['category'],
                'notes' => $instrument['notes'] ?? null,
            ];
            $after = [
                'nama' => $name,
                'category' => $category,
                'notes' => $notes === '' ? null : $notes,
            ];
            $db->table('psych_instrument')->where('id', $instrumentId)->update($after + [
                'updated_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $db->table('psych_instrument_version')->where('psych_instrument_id', $instrumentId)
                ->where('status', 'DRAFT')->where('locked_at', null)
                ->update(['fingerprint' => null]);

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Pembaruan identitas instrumen gagal disimpan.');
            }
            (new AuditService())->log(
                'MANAGER',
                (int) ($actor['user_id'] ?? 0),
                'UPDATE_PSYCH_INSTRUMENT_IDENTITY',
                'MASTER_UJIAN',
                'Memperbarui identitas instrumen Psikologi #' . $instrumentId,
                (string) ($actor['ip'] ?? ''),
                (string) ($actor['agent'] ?? ''),
                'psych_instrument',
                $instrumentId,
                $before,
                $after
            );
            return ['ok' => true, 'status' => 200, 'data' => [
                'instrument_id' => $instrumentId,
                'version_id' => $versionId,
                'nama' => $name,
                'category' => $category,
                'notes' => $after['notes'],
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Update Psychology instrument identity failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Identitas instrumen tidak dapat diperbarui.');
        }
    }

    public function createVersion(int $instrumentId, array $payload, array $actor): array
    {
        $label = trim($this->scalar($payload['version_label'] ?? ''));
        if ($instrumentId < 1 || $label === '' || mb_strlen($label) > 80)
            return $this->error(422, 'VALIDATION_FAILED', 'Label versi wajib diisi maksimal 80 karakter.');

        $db = Database::connect();
        $db->transBegin();
        try {
            $instrument = $db->query('SELECT * FROM psych_instrument WHERE id = ? FOR UPDATE', [$instrumentId])->getRowArray();
            if ($instrument === null) {
                $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Instrumen Psikologi tidak ditemukan.');
            }
            $latest = $db->table('psych_instrument_version')->where('psych_instrument_id', $instrumentId)
                ->orderBy('version_no', 'DESC')->get()->getRowArray();
            $versionNo = (int) ($latest['version_no'] ?? 0) + 1;
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId, 'version_no' => $versionNo,
                'version_label' => $label, 'status' => 'DRAFT',
                'scoring_model' => (string) ($latest['scoring_model'] ?? $instrument['scoring_model']),
                'config_json' => $latest['config_json'] ?? null,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $versionId = (int) $db->insertID();

            if ($latest !== null) {
                $sections = $db->table('psych_section')->where('psych_instrument_version_id', (int) $latest['id'])
                    ->orderBy('sort_order', 'ASC')->get()->getResultArray();
                $sectionMap = [];
                foreach ($sections as $section) {
                    $db->table('psych_section')->insert([
                        'psych_instrument_version_id' => $versionId,
                        'section_key' => $section['section_key'], 'name' => $section['name'],
                        'section_type' => $section['section_type'], 'response_mode' => $section['response_mode'],
                        'instructions_html' => $section['instructions_html'], 'sort_order' => $section['sort_order'],
                        'is_required' => $section['is_required'], 'metadata_json' => $section['metadata_json'],
                    ]);
                    $sectionMap[(int) $section['id']] = (int) $db->insertID();
                }
                $versionItems = $db->table('psych_version_item')->where('psych_instrument_version_id', (int) $latest['id'])
                    ->orderBy('sequence_no', 'ASC')->get()->getResultArray();
                foreach ($versionItems as $item) {
                    if (!isset($sectionMap[(int) $item['psych_section_id']])) continue;
                    $db->table('psych_version_item')->insert([
                        'psych_instrument_version_id' => $versionId,
                        'psych_section_id' => $sectionMap[(int) $item['psych_section_id']],
                        'psych_item_id' => (int) $item['psych_item_id'],
                        'psych_item_revision_id' => (int) $item['psych_item_revision_id'],
                        'sequence_no' => (int) $item['sequence_no'],
                        'max_point' => $item['max_point'], 'metadata_json' => $item['metadata_json'],
                    ]);
                    $newVersionItemId = (int) $db->insertID();
                    $itemDimensions = $db->table('psych_version_item_dimension')
                        ->where('psych_version_item_id', (int) $item['id'])->get()->getResultArray();
                    foreach ($itemDimensions as $itemDimension) {
                        $db->table('psych_version_item_dimension')->insert([
                            'psych_version_item_id' => $newVersionItemId,
                            'psych_dimension_id' => (int) $itemDimension['psych_dimension_id'],
                            'weight_percent' => $itemDimension['weight_percent'],
                        ]);
                    }
                }
                $dimensions = $db->table('psych_version_dimension')->where('psych_instrument_version_id', (int) $latest['id'])
                    ->get()->getResultArray();
                foreach ($dimensions as $dimension) {
                    $db->table('psych_version_dimension')->insert([
                        'psych_instrument_version_id' => $versionId,
                        'psych_dimension_id' => (int) $dimension['psych_dimension_id'],
                        'dimension_code_snapshot' => $dimension['dimension_code_snapshot'] ?? null,
                        'dimension_name_snapshot' => $dimension['dimension_name_snapshot'] ?? null,
                        'sort_order' => (int) $dimension['sort_order'],
                    ]);
                }
                $norms = $db->table('psych_version_norm')->where('psych_instrument_version_id', (int) $latest['id'])
                    ->get()->getResultArray();
                foreach ($norms as $norm) {
                    unset($norm['id']);
                    $norm['psych_instrument_version_id'] = $versionId;
                    $db->table('psych_version_norm')->insert($norm);
                }
            }

            $db->table('psych_instrument')->where('id', $instrumentId)->update([
                'status' => 'DRAFT', 'version_label' => $label,
                'updated_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'CREATE_PSYCH_VERSION', 'MASTER_UJIAN', 'Membuat versi ' . $label . ' instrumen #' . $instrumentId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_instrument_version', $versionId, null, ['instrument_id' => $instrumentId, 'version_no' => $versionNo]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit versi instrumen gagal.');
            return ['ok' => true, 'status' => 201, 'data' => ['version_id' => $versionId, 'version_no' => $versionNo]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Create Psychology version failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Versi instrumen tidak dapat dibuat.');
        }
    }

    public function detail(int $versionId): array
    {
        $db = Database::connect();
        $version = $db->table('psych_instrument_version AS v')
            ->select('v.*, i.nama AS instrument_name, i.kegiatan_id')
            ->join('psych_instrument AS i', 'i.id = v.psych_instrument_id')
            ->where('v.id', $versionId)->get()->getRowArray();
        if ($version === null) return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
        $sections = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)
            ->orderBy("CASE WHEN section_type = 'OBJECTIVE' THEN 0 WHEN section_type = 'WRITTEN' THEN 1 ELSE 2 END", '', false)
            ->orderBy('sort_order', 'ASC')->get()->getResultArray();
        foreach ($sections as &$section) {
            $section['items'] = $db->table('psych_version_item AS vi')
                ->select('vi.id, vi.sequence_no, vi.max_point, vi.psych_item_id, vi.psych_item_revision_id, '
                    . 'pi.stable_key, pir.item_type, pir.content_html, pir.reverse_scoring')
                ->join('psych_item AS pi', 'pi.id = vi.psych_item_id')
                ->join('psych_item_revision AS pir', 'pir.id = vi.psych_item_revision_id')
                ->where('vi.psych_section_id', (int) $section['id'])
                ->orderBy('vi.sequence_no', 'ASC')->get()->getResultArray();
            foreach ($section['items'] as &$versionItem) {
                $versionItem['options'] = $db->table('psych_option')
                    ->select('id, option_key, content_html, sort_order')
                    ->where('psych_item_revision_id', (int) $versionItem['psych_item_revision_id'])
                    ->orderBy('sort_order', 'ASC')->get()->getResultArray();
                $versionItem['dimension_map'] = $db->table('psych_version_item_dimension AS im')
                    ->select('im.psych_dimension_id, d.code AS dimension_code, d.name AS dimension_name, im.weight_percent')
                    ->join('psych_dimension AS d', 'd.id = im.psych_dimension_id')
                    ->where('im.psych_version_item_id', (int) $versionItem['id'])
                    ->get()->getResultArray();
                $versionItem['revision_history'] = $db->table('psych_item_revision')
                    ->select('id, revision_no, change_kind, change_note, created_at, created_by')
                    ->where('psych_item_id', (int) $versionItem['psych_item_id'])
                    ->orderBy('revision_no', 'DESC')->get()->getResultArray();
                $currentRevision = $db->table('psych_item_revision')->select('revision_no')
                    ->where('id', (int) $versionItem['psych_item_revision_id'])->get()->getRowArray();
                $versionItem['current_revision_no'] = (int) ($currentRevision['revision_no'] ?? 0);
                $versionItem['scoring_matrix'] = $db->table('psych_scoring_matrix AS sm')
                    ->select('sm.psych_option_id, o.option_key, sm.psych_dimension_id, d.code AS dimension_code, sm.response_role, sm.points')
                    ->join('psych_option AS o', 'o.id = sm.psych_option_id')
                    ->join('psych_dimension AS d', 'd.id = sm.psych_dimension_id')
                    ->where('sm.psych_item_revision_id', (int) $versionItem['psych_item_revision_id'])
                    ->get()->getResultArray();
            }
            unset($versionItem);
        }
        unset($section);
        $version['sections'] = $sections;
        $version['dimensions'] = $db->table('psych_version_dimension AS vd')
            ->select('d.id, d.psych_instrument_id, '
                . 'COALESCE(vd.dimension_code_snapshot, d.code) AS code, '
                . 'COALESCE(vd.dimension_name_snapshot, d.name) AS name, '
                . 'd.description, vd.sort_order', false)
            ->join('psych_dimension AS d', 'd.id = vd.psych_dimension_id')
            ->where('vd.psych_instrument_version_id', $versionId)
            ->orderBy('vd.sort_order', 'ASC')->get()->getResultArray();
        $version['norms'] = $db->table('psych_version_norm')
            ->where('psych_instrument_version_id', $versionId)
            ->orderBy('sort_order', 'ASC')->get()->getResultArray();
        return ['ok' => true, 'status' => 200, 'data' => $version];
    }

    public function saveSection(int $versionId, ?int $sectionId, array $payload, array $actor): array
    {
        $key = trim($this->scalar($payload['section_key'] ?? ''));
        $name = trim($this->scalar($payload['name'] ?? ''));
        $type = strtoupper(trim($this->scalar($payload['section_type'] ?? '')));
        $responseMode = strtoupper(trim($this->scalar($payload['response_mode'] ?? '')));
        $order = filter_var($payload['sort_order'] ?? 0, FILTER_VALIDATE_INT);
        $required = $payload['is_required'] ?? true;
        $allowedModes = $type === 'OBJECTIVE'
            ? ['LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST', 'SINGLE_CHOICE', 'MULTIPLE_CHOICE']
            : ['TEXT'];
        if ($key === '' || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $key)
            || $name === '' || mb_strlen($name) > 180
            || !in_array($type, ['OBJECTIVE', 'WRITTEN'], true)
            || !in_array($responseMode, $allowedModes, true)
            || !is_int($order) || $order < 0 || !is_bool($required)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Data bagian instrumen belum valid.');
        }
        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah dipublikasikan atau digunakan Preparation.');
            }

            $existing = null;
            if ($sectionId !== null) {
                $existing = $db->table('psych_section')->where('id', $sectionId)
                    ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
                if ($existing === null) {
                    $db->transRollback();
                    return $this->error(404, 'NOT_FOUND', 'Bagian instrumen tidak ditemukan.');
                }
            }
            $existingMeta = json_decode((string) ($existing['metadata_json'] ?? ''), true);
            $fallbackPlanned = is_array($existingMeta)
                ? (int) ($existingMeta['planned_item_count'] ?? 5) : 5;
            $plannedItemCount = array_key_exists('planned_item_count', $payload)
                ? filter_var($payload['planned_item_count'], FILTER_VALIDATE_INT)
                : $fallbackPlanned;
            if (!is_int($plannedItemCount) || $plannedItemCount < 1 || $plannedItemCount > 200) {
                $db->transRollback();
                return $this->error(422, 'VALIDATION_FAILED', 'Jumlah butir yang direncanakan harus 1–200 per bagian.');
            }
            $existingItemCount = $sectionId === null ? 0 : (int) $db->table('psych_version_item')
                ->where('psych_section_id', $sectionId)->countAllResults();
            if ($plannedItemCount < $existingItemCount) {
                $db->transRollback();
                return $this->error(422, 'VALIDATION_FAILED', 'Jumlah rencana tidak boleh lebih kecil dari butir yang sudah tersusun.');
            }

            $otherSections = $db->table('psych_section')->select('id, metadata_json')
                ->where('psych_instrument_version_id', $versionId)->get()->getResultArray();
            $plannedTotal = 0;
            foreach ($otherSections as $other) {
                if ($sectionId !== null && (int) $other['id'] === $sectionId) continue;
                $meta = json_decode((string) ($other['metadata_json'] ?? ''), true);
                $otherPlanned = max(1, min(200, (int) (is_array($meta) ? ($meta['planned_item_count'] ?? 5) : 5)));
                $otherActual = (int) $db->table('psych_version_item')
                    ->where('psych_section_id', (int) $other['id'])->countAllResults();
                $plannedTotal += max($otherPlanned, $otherActual);
            }
            if ($plannedTotal + $plannedItemCount > 200) {
                $db->transRollback();
                return $this->error(422, 'VALIDATION_FAILED', 'Total rencana butir seluruh bagian tidak boleh melebihi 200.');
            }

            $values = [
                'psych_instrument_version_id' => $versionId,
                'section_key' => $key,
                'name' => $name,
                'section_type' => $type,
                'response_mode' => $responseMode ?: null,
                'instructions_html' => $this->scalar($payload['instructions_html'] ?? ''),
                'sort_order' => $order,
                'is_required' => $required ? 1 : 0,
                'metadata_json' => json_encode(['planned_item_count' => $plannedItemCount], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ];
            if ($sectionId === null) {
                $db->table('psych_section')->insert($values);
                $sectionId = (int) $db->insertID();
            } else {
                $db->table('psych_section')->where('id', $sectionId)->update($values);
            }
            $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Penyimpanan bagian instrumen gagal.');
            return ['ok' => true, 'status' => 200, 'data' => [
                'section_id' => $sectionId,
                'planned_item_count' => $plannedItemCount,
                'planned_total' => $plannedTotal + $plannedItemCount,
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Save Psychology section failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Bagian instrumen tidak dapat disimpan.');
        }
    }

    public function assignItem(int $versionId, array $payload, array $actor): array
    {
        $sectionId = $this->positive($payload['section_id'] ?? null);
        $itemId = $this->positive($payload['psych_item_id'] ?? null);
        $revisionId = $this->positive($payload['psych_item_revision_id'] ?? null);
        $sequence = $this->positive($payload['sequence_no'] ?? null);
        $maxPoint = is_numeric($payload['max_point'] ?? null) ? (float) $payload['max_point'] : 1.0;
        $dimensionMap = $payload['dimension_map'] ?? [];
        if ($sectionId < 1 || $itemId < 1 || $revisionId < 1 || $sequence < 1 || $maxPoint < 0
            || !is_array($dimensionMap))
            return $this->error(422, 'VALIDATION_FAILED', 'Item, revisi, section, urutan, atau bobot maksimal tidak valid.');
        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah dipublikasikan atau digunakan Preparation.');
            }
            if (!$this->isScoringModelConfirmed($db, $version)) {
                $db->transRollback();
                return $this->error(409, 'SCORING_MODEL_NOT_CONFIRMED', 'Pilih dan simpan model penskoran sebelum menyusun butir.');
            }
            $section = $db->table('psych_section')->where('id', $sectionId)
                ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
            $item = $db->table('psych_item')->where('id', $itemId)
                ->where('psych_instrument_id', (int) $version['psych_instrument_id'])->get()->getRowArray();
            $revision = $db->table('psych_item_revision')->where('id', $revisionId)
                ->where('psych_item_id', $itemId)->get()->getRowArray();
            if ($section === null || $item === null || $revision === null) {
                $db->transRollback(); return $this->error(422, 'ITEM_VERSION_MISMATCH', 'Item, revisi, dan section harus berasal dari instrumen/versi yang sama.');
            }
            if ((string) $revision['item_type'] !== (string) $section['response_mode']) {
                $db->transRollback(); return $this->error(422, 'ITEM_TYPE_MISMATCH', 'Tipe revisi item harus sama dengan tipe respons section.');
            }
            $optionCount = $db->table('psych_option')->where('psych_item_revision_id', $revisionId)->countAllResults();
            if ($section['section_type'] === 'OBJECTIVE' && $optionCount < 2) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_REQUIRED', 'Item objektif memerlukan minimal dua opsi respons.');
            }
            if ($section['section_type'] === 'WRITTEN' && $optionCount > 0) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_NOT_ALLOWED', 'Item isian tidak menggunakan opsi respons.');
            }
            $db->table('psych_version_item')->insert([
                'psych_instrument_version_id' => $versionId, 'psych_section_id' => $sectionId,
                'psych_item_id' => $itemId, 'psych_item_revision_id' => $revisionId,
                'sequence_no' => $sequence, 'max_point' => $maxPoint,
            ]);
            $versionItemId = (int) $db->insertID();
            $this->saveItemDimensionMap($db, $versionItemId, $versionId, $dimensionMap);
            $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit item version gagal.');
            return ['ok' => true, 'status' => 201, 'data' => ['version_item_id' => (int) $db->insertID()]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Assign Psychology item failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Item tidak dapat dimasukkan ke versi instrumen. Periksa duplikasi urutan/item.');
        }
    }

    public function createItem(int $versionId, array $payload, array $actor, bool $refreshFingerprint = true): array
    {
        $sectionId = $this->positive($payload['section_id'] ?? null);
        $stableKey = trim($this->scalar($payload['stable_key'] ?? ''));
        $itemType = strtoupper(trim($this->scalar($payload['item_type'] ?? '')));
        $content = $this->scalar($payload['content_html'] ?? '');
        $sequence = $this->positive($payload['sequence_no'] ?? null);
        $maxPoint = $payload['max_point'] ?? null;
        if (is_numeric($maxPoint)) $maxPoint = (float) $maxPoint;
        $reverse = $payload['reverse_scoring'] ?? false;
        $options = $payload['options'] ?? [];
        $scoreMap = $payload['score_map'] ?? [];
        $dimensionMap = $payload['dimension_map'] ?? [];
        if ($sectionId < 1 || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $stableKey)
            || !preg_match('/^[A-Z][A-Z0-9_]{1,29}$/D', $itemType)
            || trim($content) === '' || $sequence < 1 || $maxPoint < 0 || !is_bool($reverse)
            || !is_array($options) || !is_array($scoreMap) || !is_array($dimensionMap)
            || ($itemType === 'MOST_LEAST' && count($options) < 2)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Data item psikologi belum valid.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            $section = $db->table('psych_section')->where('id', $sectionId)
                ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
            if ($version === null || $section === null) {
                $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi atau section tidak ditemukan.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah dipublikasikan atau digunakan Preparation.');
            }
            if (!$this->isScoringModelConfirmed($db, $version)) {
                $db->transRollback();
                return $this->error(409, 'SCORING_MODEL_NOT_CONFIRMED', 'Pilih dan simpan model penskoran sebelum menyusun butir.');
            }
            $expectedItemType = (string) $section['response_mode'];
            if ($itemType !== $expectedItemType) {
                $db->transRollback(); return $this->error(422, 'ITEM_TYPE_MISMATCH', 'Tipe item harus sama dengan tipe respons section.');
            }
            $dimensionIds = array_map('intval', array_column(
                $db->table('psych_version_dimension')->select('psych_dimension_id')
                    ->where('psych_instrument_version_id', $versionId)->get()->getResultArray(),
                'psych_dimension_id'
            ));
            $contractErrors = PsychologyItemContractValidator::validate([
                'item_type' => $itemType, 'options' => $options, 'score_map' => $scoreMap,
                'dimension_map' => $dimensionMap, 'reverse_scoring' => $reverse, 'max_point' => $maxPoint,
            ], $section, $dimensionIds, (string) $version['scoring_model']);
            if ($contractErrors) {
                $db->transRollback();
                return $this->error(422, 'ITEM_CONTRACT_INVALID', implode(' ', $contractErrors));
            }
            if ($section['section_type'] === 'OBJECTIVE' && count($options) < 2) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_REQUIRED', 'Item objektif memerlukan minimal dua opsi respons.');
            }
            if ($section['section_type'] === 'WRITTEN' && $options) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_NOT_ALLOWED', 'Item isian tidak menggunakan opsi respons.');
            }
            $db->table('psych_item')->insert([
                'psych_instrument_id' => (int) $version['psych_instrument_id'],
                'stable_key' => $stableKey, 'current_revision_no' => 1,
                'status' => 'ACTIVE', 'sort_order' => $sequence,
            ]);
            $itemId = (int) $db->insertID();
            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $itemId, 'revision_no' => 1, 'item_type' => $itemType,
                'content_html' => $content, 'reverse_scoring' => $reverse ? 1 : 0,
                'randomization_allowed' => 0, 'metadata_json' => null,
                'change_kind' => 'INITIAL', 'change_note' => null,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $revisionId = (int) $db->insertID();
            $optionIds = [];
            foreach ($options as $index => $option) {
                if (!is_array($option)) throw new RuntimeException('Option format invalid.');
                $key = trim($this->scalar($option['option_key'] ?? ''));
                $html = $this->scalar($option['content_html'] ?? '');
                if ($key === '' || mb_strlen($key) > 64 || trim($html) === '')
                    throw new RuntimeException('Option content invalid.');
                $db->table('psych_option')->insert([
                    'psych_item_revision_id' => $revisionId, 'option_key' => $key,
                    'content_html' => $html, 'sort_order' => (int) $index,
                    'metadata_json' => null,
                ]);
                $optionIds[$key] = (int) $db->insertID();
            }
            (new QuestionMediaService())->attachPsychology($db, $revisionId, [
                'content_html' => $content, 'options' => $options,
            ], $actor);
            foreach ($scoreMap as $score) {
                if (!is_array($score)) throw new RuntimeException('Scoring matrix format invalid.');
                $optionKey = $this->scalar($score['option_key'] ?? '');
                $dimensionId = $this->positive($score['dimension_id'] ?? null);
                $points = $score['points'] ?? null;
                $role = strtoupper(trim($this->scalar($score['response_role'] ?? 'SELECT')));
                $allowedRoles = $section['response_mode'] === 'MOST_LEAST'
                    ? ['MOST', 'LEAST', 'IGNORE'] : ['SELECT', 'REVERSE', 'IGNORE'];
                if (!isset($optionIds[$optionKey]) || $dimensionId < 1
                    || !$this->isValidScoringPoints($points, (string) $section['response_mode'], $role, $itemType)
                    || !in_array($role, $allowedRoles, true)) {
                    throw new RuntimeException('Scoring matrix row invalid.');
                }
                $dimension = $db->table('psych_dimension')->where('id', $dimensionId)
                    ->where('psych_instrument_id', (int) $version['psych_instrument_id'])->get()->getRowArray();
                $dimensionInVersion = $db->table('psych_version_dimension')
                    ->where('psych_instrument_version_id', $versionId)->where('psych_dimension_id', $dimensionId)
                    ->countAllResults();
                if ($dimension === null || $dimensionInVersion < 1)
                    throw new RuntimeException('Scoring dimension not part of this instrument version.');
                $db->table('psych_scoring_matrix')->insert([
                    'psych_item_revision_id' => $revisionId, 'psych_option_id' => $optionIds[$optionKey],
                    'psych_dimension_id' => $dimensionId, 'response_role' => $role, 'points' => (float) $points,
                ]);
            }
            $db->table('psych_version_item')->insert([
                'psych_instrument_version_id' => $versionId, 'psych_section_id' => $sectionId,
                'psych_item_id' => $itemId, 'psych_item_revision_id' => $revisionId,
                'sequence_no' => $sequence, 'max_point' => $maxPoint,
            ]);
            $versionItemId = (int) $db->insertID();
            $this->saveItemDimensionMap($db, $versionItemId, $versionId, $dimensionMap);
            if ($refreshFingerprint) $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit psychology item failed.');
            return ['ok' => true, 'status' => 201, 'data' => [
                'psych_item_id' => $itemId, 'psych_item_revision_id' => $revisionId,
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Create Psychology item failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(422, 'ITEM_CREATE_FAILED', 'Item tidak dapat dibuat. Periksa stable key, opsi, dan matriks scoring.');
        }
    }

    public function reviseItem(int $versionId, array $payload, array $actor): array
    {
        $itemId = $this->positive($payload['psych_item_id'] ?? null);
        $sectionId = $this->positive($payload['section_id'] ?? null);
        $sequence = $this->positive($payload['sequence_no'] ?? null);
        $content = $this->scalar($payload['content_html'] ?? '');
        $itemType = strtoupper(trim($this->scalar($payload['item_type'] ?? '')));
        $maxPoint = $payload['max_point'] ?? null;
        if (is_numeric($maxPoint)) $maxPoint = (float) $maxPoint;
        $reverse = $payload['reverse_scoring'] ?? false;
        $options = $payload['options'] ?? [];
        $scoreMap = $payload['score_map'] ?? [];
        $dimensionMap = $payload['dimension_map'] ?? [];
        if ($itemId < 1 || $sectionId < 1 || $sequence < 1 || trim($content) === ''
            || !preg_match('/^[A-Z][A-Z0-9_]{1,29}$/D', $itemType)
            || $maxPoint < 0 || !is_bool($reverse) || !is_array($options) || !is_array($scoreMap) || !is_array($dimensionMap)
            || ($itemType === 'MOST_LEAST' && count($options) < 2)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Revisi item Psikologi belum valid.');
        }

        $db = Database::connect(); $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah dipublikasikan atau digunakan Preparation.');
            }
            if (!$this->isScoringModelConfirmed($db, $version)) {
                $db->transRollback();
                return $this->error(409, 'SCORING_MODEL_NOT_CONFIRMED', 'Pilih dan simpan model penskoran sebelum menyusun butir.');
            }
            $section = $db->table('psych_section')->where('id', $sectionId)
                ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
            $item = $db->table('psych_item')->where('id', $itemId)
                ->where('psych_instrument_id', (int) $version['psych_instrument_id'])->get()->getRowArray();
            $mapping = $db->table('psych_version_item')->where('psych_instrument_version_id', $versionId)
                ->where('psych_item_id', $itemId)->get()->getRowArray();
            if ($section === null || $item === null || $mapping === null) {
                $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Item tidak termasuk versi instrumen ini.');
            }
            $expectedItemType = (string) $section['response_mode'];
            if ($itemType !== $expectedItemType) {
                $db->transRollback(); return $this->error(422, 'ITEM_TYPE_MISMATCH', 'Tipe item harus sama dengan tipe respons section.');
            }
            $dimensionIds = array_map('intval', array_column(
                $db->table('psych_version_dimension')->select('psych_dimension_id')
                    ->where('psych_instrument_version_id', $versionId)->get()->getResultArray(),
                'psych_dimension_id'
            ));
            $contractErrors = PsychologyItemContractValidator::validate([
                'item_type' => $itemType, 'options' => $options, 'score_map' => $scoreMap,
                'dimension_map' => $dimensionMap, 'reverse_scoring' => $reverse, 'max_point' => $maxPoint,
            ], $section, $dimensionIds, (string) $version['scoring_model']);
            if ($contractErrors) {
                $db->transRollback();
                return $this->error(422, 'ITEM_CONTRACT_INVALID', implode(' ', $contractErrors));
            }
            if ($section['section_type'] === 'OBJECTIVE' && count($options) < 2) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_REQUIRED', 'Item objektif memerlukan minimal dua opsi respons.');
            }
            if ($section['section_type'] === 'WRITTEN' && $options) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_NOT_ALLOWED', 'Item isian tidak menggunakan opsi respons.');
            }
            $latest = (int) $db->table('psych_item_revision')->selectMax('revision_no', 'latest')
                ->where('psych_item_id', $itemId)->get()->getRowArray()['latest'];
            $revisionNo = $latest + 1;
            $db->table('psych_item_revision')->insert([
                'psych_item_id' => $itemId, 'revision_no' => $revisionNo,
                'item_type' => $itemType, 'content_html' => $content,
                'reverse_scoring' => $reverse ? 1 : 0, 'randomization_allowed' => 0,
                'metadata_json' => null, 'change_kind' => 'CONTENT',
                'change_note' => trim($this->scalar($payload['change_note'] ?? '')) ?: null,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $revisionId = (int) $db->insertID();
            $optionIds = [];
            foreach ($options as $index => $option) {
                if (!is_array($option)) throw new RuntimeException('Option format invalid.');
                $key = trim($this->scalar($option['option_key'] ?? ''));
                $html = $this->scalar($option['content_html'] ?? '');
                if ($key === '' || mb_strlen($key) > 64 || trim($html) === '')
                    throw new RuntimeException('Option content invalid.');
                $db->table('psych_option')->insert([
                    'psych_item_revision_id' => $revisionId, 'option_key' => $key,
                    'content_html' => $html, 'sort_order' => (int) $index, 'metadata_json' => null,
                ]);
                $optionIds[$key] = (int) $db->insertID();
            }
            (new QuestionMediaService())->attachPsychology($db, $revisionId, [
                'content_html' => $content, 'options' => $options,
            ], $actor);
            foreach ($scoreMap as $score) {
                if (!is_array($score)) throw new RuntimeException('Scoring matrix format invalid.');
                $key = $this->scalar($score['option_key'] ?? '');
                $dimensionId = $this->positive($score['dimension_id'] ?? null);
                $points = $score['points'] ?? null;
                $role = strtoupper(trim($this->scalar($score['response_role'] ?? 'SELECT')));
                $allowedRoles = $section['response_mode'] === 'MOST_LEAST'
                    ? ['MOST', 'LEAST', 'IGNORE'] : ['SELECT', 'REVERSE', 'IGNORE'];
                if (!isset($optionIds[$key]) || $dimensionId < 1
                    || !$this->isValidScoringPoints($points, (string) $section['response_mode'], $role, $itemType)
                    || !in_array($role, $allowedRoles, true)
                    || $db->table('psych_version_dimension')->where('psych_instrument_version_id', $versionId)
                        ->where('psych_dimension_id', $dimensionId)->countAllResults() < 1) {
                    throw new RuntimeException('Scoring matrix row invalid.');
                }
                $db->table('psych_scoring_matrix')->insert([
                    'psych_item_revision_id' => $revisionId, 'psych_option_id' => $optionIds[$key],
                    'psych_dimension_id' => $dimensionId, 'response_role' => $role, 'points' => (float) $points,
                ]);
            }
            $db->table('psych_item')->where('id', $itemId)->update(['current_revision_no' => $revisionNo]);
            $db->table('psych_version_item')->where('id', (int) $mapping['id'])->update([
                'psych_section_id' => $sectionId, 'psych_item_revision_id' => $revisionId,
                'sequence_no' => $sequence, 'max_point' => $maxPoint,
            ]);
            $db->table('psych_version_item_dimension')->where('psych_version_item_id', (int) $mapping['id'])->delete();
            $this->saveItemDimensionMap($db, (int) $mapping['id'], $versionId, $dimensionMap);
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'REVISE_PSYCHOLOGY_ITEM', 'MASTER_UJIAN',
                'Membuat revisi item psikologi ' . $item['stable_key'] . ' dari revisi #' . (int) $mapping['psych_item_revision_id'] . ' ke #' . $revisionNo,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_item_revision', $revisionId,
                ['version_id' => $versionId, 'item_id' => $itemId, 'previous_revision_id' => (int) $mapping['psych_item_revision_id']],
                ['revision_no' => $revisionNo, 'change_note' => trim($this->scalar($payload['change_note'] ?? ''))]);
            $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit psychology item revision failed.');
            return ['ok' => true, 'status' => 200, 'data' => [
                'psych_item_id' => $itemId, 'psych_item_revision_id' => $revisionId, 'revision_no' => $revisionNo,
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Revise Psychology item failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(422, 'ITEM_REVISION_FAILED', 'Revisi item tidak dapat disimpan. Periksa opsi dan matriks scoring.');
        }
    }

    public function createDimension(int $versionId, array $payload): array
    {
        $code = strtoupper(trim($this->scalar($payload['code'] ?? '')));
        $name = trim($this->scalar($payload['name'] ?? ''));
        $description = $this->scalar($payload['description'] ?? '');
        $order = filter_var($payload['sort_order'] ?? 0, FILTER_VALIDATE_INT);
        if (!preg_match('/^[A-Z0-9_-]{1,50}$/D', $code) || $name === ''
            || mb_strlen($name) > 150 || !is_int($order) || $order < 0)
            return $this->error(422, 'VALIDATION_FAILED', 'Dimensi psikologi belum valid.');

        $db = Database::connect(); $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah terkunci.');
            }
            $db->table('psych_dimension')->insert([
                'psych_instrument_id' => (int) $version['psych_instrument_id'],
                'code' => $code, 'name' => $name,
                'description' => $description === '' ? null : $description, 'sort_order' => $order,
            ]);
            $dimensionId = (int) $db->insertID();
            $db->table('psych_version_dimension')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_dimension_id' => $dimensionId,
                'dimension_code_snapshot' => $code,
                'dimension_name_snapshot' => $name,
                'sort_order' => $order,
            ]);
            $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit psychology dimension failed.');
            return ['ok' => true, 'status' => 201, 'data' => ['dimension_id' => $dimensionId]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Create Psychology dimension failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'DIMENSION_CREATE_FAILED', 'Dimensi tidak dapat dibuat.');
        }
    }

    public function saveNorm(int $versionId, array $payload): array
    {
        $dimensionId = $this->positive($payload['dimension_id'] ?? null);
        $group = strtoupper(trim($this->scalar($payload['norm_group'] ?? '')));
        $category = trim($this->scalar($payload['category'] ?? ''));
        $interpretation = trim($this->scalar($payload['interpretation'] ?? ''));
        $min = $payload['min_score'] ?? null;
        $max = $payload['max_score'] ?? null;
        $order = filter_var($payload['sort_order'] ?? 0, FILTER_VALIDATE_INT);
        if ($category === '' || mb_strlen($category) > 100 || mb_strlen($interpretation) > 2000 || !$this->isValidNormGroup($group)
            || !is_int($order) || $order < 0
            || ($min !== null && !is_numeric($min)) || ($max !== null && !is_numeric($max))
            || ($min !== null && $max !== null && (float) $min > (float) $max)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Rentang norma belum valid.');
        }
        $db = Database::connect(); $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah terkunci.');
            }
            if ($dimensionId > 0 && $db->table('psych_version_dimension')
                ->where('psych_instrument_version_id', $versionId)->where('psych_dimension_id', $dimensionId)
                ->countAllResults() === 0) {
                $db->transRollback(); return $this->error(422, 'DIMENSION_NOT_IN_VERSION', 'Dimensi norma tidak termasuk versi ini.');
            }
            $normQuery = $db->table('psych_version_norm')
                ->where('psych_instrument_version_id', $versionId);
            if ($dimensionId > 0) $normQuery->where('psych_dimension_id', $dimensionId);
            else $normQuery->where('psych_dimension_id', null);
            if ($group === '') $normQuery->where('norm_group', null);
            else $normQuery->where('norm_group', $group);
            $existingNorms = $normQuery->get()->getResultArray();
            $newMin = $min === null ? -INF : (float) $min;
            $newMax = $max === null ? INF : (float) $max;
            foreach ($existingNorms as $existingNorm) {
                $existingMin = $existingNorm['min_score'] === null ? -INF : (float) $existingNorm['min_score'];
                $existingMax = $existingNorm['max_score'] === null ? INF : (float) $existingNorm['max_score'];
                if ($newMin <= $existingMax && $existingMin <= $newMax) {
                    $db->transRollback();
                    return $this->error(422, 'NORM_RANGE_OVERLAP',
                        'Rentang norma bertumpang tindih dalam kelompok dan dimensi yang sama.');
                }
            }
            $db->table('psych_version_norm')->insert([
                'psych_instrument_version_id' => $versionId,
                'psych_dimension_id' => $dimensionId > 0 ? $dimensionId : null,
                'norm_group' => $group === '' ? null : $group,
                'min_score' => $min === null ? null : (float) $min,
                'max_score' => $max === null ? null : (float) $max,
                'category' => $category,
                'interpretation' => $interpretation,
                'sort_order' => $order,
            ]);
            $normId = (int) $db->insertID();
            $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit psychology norm failed.');
            return ['ok' => true, 'status' => 201, 'data' => ['norm_id' => $normId]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Create Psychology norm failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'NORM_CREATE_FAILED', 'Norma tidak dapat disimpan.');
        }
    }

    public function saveScoringConfig(int $versionId, array $payload, array $actor = []): array
    {
        $scoring = $payload['scoring'] ?? null;
        if ($scoring !== null && !is_array($scoring)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Konfigurasi scoring harus berupa objek scoring.');
        }
        $hasNormalization = is_array($scoring) && array_key_exists('normalization', $scoring);
        $normalization = $hasNormalization ? $scoring['normalization'] : [];
        if ($hasNormalization && !is_array($normalization)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Konfigurasi normalisasi tidak valid.');
        }
        $formula = $hasNormalization
            ? strtoupper(trim($this->scalar($normalization['formula'] ?? '')))
            : null;
        if ($hasNormalization && !in_array($formula, ['', 'PERCENT_OF_MAX'], true)) {
            return $this->error(422, 'UNSUPPORTED_NORMALIZATION', 'Formula normalisasi yang didukung saat ini hanya PERCENT_OF_MAX.');
        }
        $requestedModel = array_key_exists('scoring_model', $payload)
            ? strtoupper(trim($this->scalar($payload['scoring_model'])))
            : null;
        if ($requestedModel !== null && !in_array($requestedModel, ['MATRIX', 'MANUAL'], true)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Model penskoran harus MATRIX atau MANUAL.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'VERSION_LOCKED', 'Konfigurasi penskoran hanya dapat diubah pada versi DRAFT yang belum terkunci.');
            }

            $currentModel = strtoupper((string) ($version['scoring_model'] ?? 'MATRIX'));
            if ($requestedModel !== null && $requestedModel !== $currentModel) {
                $assignedItems = (int) $db->table('psych_version_item')
                    ->where('psych_instrument_version_id', $versionId)->countAllResults();
                $activeImportJobs = (int) $db->table('psych_import_jobs')
                    ->where('psych_instrument_version_id', $versionId)
                    ->where('status <>', 'COMMITTED')->countAllResults();
                if ($assignedItems > 0 || $activeImportJobs > 0) {
                    $db->transRollback();
                    return $this->error(409, 'SCORING_MODEL_LOCKED', 'Model penskoran tidak dapat diganti setelah butir disusun atau dokumen masuk staging. Selesaikan proses impor atau buat versi DRAFT baru.');
                }
            }

            $config = json_decode((string) ($version['config_json'] ?? ''), true);
            $config = is_array($config) ? $config : [];
            if ($hasNormalization && $formula === '') {
                unset($config['scoring']['normalization']);
                if (isset($config['scoring']) && $config['scoring'] === []) unset($config['scoring']);
            } elseif ($hasNormalization) {
                $config['scoring'] = is_array($config['scoring'] ?? null) ? $config['scoring'] : [];
                $config['scoring']['normalization'] = ['formula' => $formula, 'scale_min' => 0, 'scale_max' => 100];
            }

            if ($requestedModel !== null) {
                $config['scoring'] = is_array($config['scoring'] ?? null) ? $config['scoring'] : [];
                $config['scoring']['model_confirmed'] = true;
            }
            $updates = [
                'config_json' => $config ? json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'fingerprint' => null,
            ];
            if ($requestedModel !== null) {
                $updates['scoring_model'] = $requestedModel;
            }
            $db->table('psych_instrument_version')->where('id', $versionId)->update($updates);

            if ($requestedModel !== null && $requestedModel !== $currentModel) {
                $latest = $db->table('psych_instrument_version')
                    ->where('psych_instrument_id', (int) $version['psych_instrument_id'])
                    ->orderBy('version_no', 'DESC')->get()->getRowArray();
                if ((int) ($latest['id'] ?? 0) === $versionId) {
                    $db->table('psych_instrument')->where('id', (int) $version['psych_instrument_id'])
                        ->update(['scoring_model' => $requestedModel]);
                }
            }

            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'UPDATE_PSYCHOLOGY_SCORING_CONFIG', 'MASTER_UJIAN',
                'Mengubah konfigurasi penskoran versi psikologi #' . $versionId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_instrument_version', $versionId,
                [
                    'scoring_model' => $currentModel,
                    'config_json' => $version['config_json'] ?? null,
                ],
                [
                    'scoring_model' => $requestedModel ?? $currentModel,
                    'config_json' => $config,
                ]);
            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Commit scoring configuration failed.');
            }
            return ['ok' => true, 'status' => 200, 'data' => [
                'version_id' => $versionId,
                'scoring_model' => $requestedModel ?? $currentModel,
                'normalization' => $config['scoring']['normalization'] ?? null,
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Save Psychology scoring config failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'SCORING_CONFIG_FAILED', 'Konfigurasi penskoran tidak dapat disimpan.');
        }
    }

    public function preflight(int $versionId): array
    {
        $db = Database::connect();
        $version = $db->table('psych_instrument_version')->where('id', $versionId)->get()->getRowArray();
        if ($version === null) return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
        $sections = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)
            ->orderBy('sort_order', 'ASC')->get()->getResultArray();
        $items = $db->table('psych_version_item AS vi')
            ->select('vi.*, s.section_type, s.response_mode, pi.status AS item_status, pir.item_type, pir.content_html, pir.reverse_scoring')
            ->join('psych_section AS s', 's.id = vi.psych_section_id')
            ->join('psych_item AS pi', 'pi.id = vi.psych_item_id')
            ->join('psych_item_revision AS pir', 'pir.id = vi.psych_item_revision_id')
            ->where('vi.psych_instrument_version_id', $versionId)
            ->orderBy('vi.sequence_no', 'ASC')->get()->getResultArray();
        $errors = [];
        $warnings = [];
        $pendingImportJobs = (int) $db->table('psych_import_jobs')
            ->where('psych_instrument_version_id', $versionId)
            ->where('status <>', 'COMMITTED')->countAllResults();
        if ($pendingImportJobs > 0) {
            $errors[] = 'Masih ada dokumen impor pada staging yang belum di-commit. Selesaikan atau keluarkan seluruh staging sebelum publikasi.';
        }
        if (!$sections) $errors[] = 'Instrumen belum memiliki section.';
        if (!$items) $errors[] = 'Instrumen belum memiliki item.';
        foreach ($sections as $section) {
            $validMode = $section['section_type'] === 'OBJECTIVE'
                ? in_array($section['response_mode'], ['LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST', 'SINGLE_CHOICE', 'MULTIPLE_CHOICE'], true)
                : ($section['section_type'] === 'WRITTEN' && $section['response_mode'] === 'TEXT');
            if (!$validMode) $errors[] = 'Response mode section ' . $section['section_key'] . ' tidak valid.';
        }
        $types = array_column($sections, 'section_type');
        if (in_array('WRITTEN', $types, true) && in_array('OBJECTIVE', $types, true)) {
            $firstWritten = null; $lastObjective = null;
            foreach ($sections as $index => $section) {
                if ($section['section_type'] === 'WRITTEN' && $firstWritten === null) $firstWritten = $index;
                if ($section['section_type'] === 'OBJECTIVE') $lastObjective = $index;
            }
            if ($firstWritten !== null && $lastObjective !== null && $firstWritten < $lastObjective)
                $errors[] = 'Section OBJECTIVE harus ditempatkan sebelum WRITTEN.';
        }
        $seen = [];
        foreach ($items as $item) {
            $itemResponseMode = (string) $item['response_mode'];
            $legacySingleChoiceMode = $itemResponseMode === 'SINGLE_CHOICE'
                && in_array(strtoupper((string) $item['item_type']), ['LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST'], true);
            if (strtoupper((string) $item['item_type']) !== $itemResponseMode && !$legacySingleChoiceMode) {
                $errors[] = 'Tipe item #' . $item['psych_item_id'] . ' tidak sesuai dengan tipe respons section.';
            }
            if ($item['item_status'] !== 'ACTIVE') $errors[] = 'Item #' . $item['psych_item_id'] . ' tidak aktif.';
            if (trim((string) $item['content_html']) === '') $errors[] = 'Konten item #' . $item['psych_item_id'] . ' kosong.';
            if (isset($seen[(int) $item['sequence_no']])) $errors[] = 'Urutan item duplikat.';
            $seen[(int) $item['sequence_no']] = true;
            $itemType = strtoupper((string) $item['item_type']);
            if ($itemType === 'MOST_LEAST') {
                if ($item['section_type'] !== 'OBJECTIVE'
                    || !in_array((string) $item['response_mode'], ['MOST_LEAST', 'SINGLE_CHOICE'], true)) {
                    $errors[] = 'MOST_LEAST #' . $item['psych_item_id'] . ' harus berada pada section OBJECTIVE dengan response mode MOST_LEAST.';
                }
                if ((string) $version['scoring_model'] !== 'MATRIX') {
                    $errors[] = 'MOST_LEAST #' . $item['psych_item_id'] . ' memerlukan model scoring MATRIX.';
                }
            }
        }
        $versionDimensionIds = array_map('intval', array_column(
            $db->table('psych_version_dimension')->select('psych_dimension_id')
                ->where('psych_instrument_version_id', $versionId)->get()->getResultArray(),
            'psych_dimension_id'
        ));
        foreach ($items as $item) {
            // Re-run the exact normalized contract used by Manual Editor and DOCX
            // import. Preflight is the final publication boundary, not a weaker
            // second implementation of the same scoring rules.
            $revisionId = (int) $item['psych_item_revision_id'];
            $optionRows = $db->table('psych_option')
                ->select('option_key, content_html')
                ->where('psych_item_revision_id', $revisionId)
                ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();
            $matrixRows = $db->table('psych_scoring_matrix AS sm')
                ->select('o.option_key, sm.psych_dimension_id AS dimension_id, sm.response_role, sm.points')
                ->join('psych_option AS o', 'o.id = sm.psych_option_id')
                ->where('sm.psych_item_revision_id', $revisionId)
                ->orderBy('sm.id', 'ASC')->get()->getResultArray();
            $allocationRows = $db->table('psych_version_item_dimension')
                ->where('psych_version_item_id', (int) $item['id'])
                ->orderBy('psych_dimension_id', 'ASC')->get()->getResultArray();
            $validationSection = [
                'section_type' => (string) $item['section_type'],
                'response_mode' => (string) $item['response_mode'],
            ];
            $legacySingleChoiceMode = (string) $item['response_mode'] === 'SINGLE_CHOICE'
                && in_array(strtoupper((string) $item['item_type']), ['LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST'], true);
            if ($legacySingleChoiceMode) {
                $validationSection['response_mode'] = strtoupper((string) $item['item_type']);
            }
            $contractErrors = PsychologyItemContractValidator::validate([
                'item_type' => strtoupper((string) $item['item_type']),
                'options' => $optionRows,
                'score_map' => $matrixRows,
                'dimension_map' => array_map(static fn(array $row): array => [
                    'dimension_id' => (int) $row['psych_dimension_id'],
                    'weight_percent' => (float) $row['weight_percent'],
                ], $allocationRows),
                'reverse_scoring' => (bool) $item['reverse_scoring'],
                'max_point' => $item['max_point'],
            ], $validationSection, $versionDimensionIds, (string) $version['scoring_model']);
            foreach ($contractErrors as $contractError) {
                $errors[] = 'Butir #' . $item['psych_item_id'] . ': ' . $contractError;
            }

            $mapRows = $allocationRows;
            if (!$mapRows && ($item['section_type'] === 'WRITTEN' || (string) $version['scoring_model'] === 'MANUAL')) {
                $warnings[] = 'Item #' . $item['psych_item_id'] . ' belum dialokasikan ke dimensi; skornya tidak akan menambah skor dimensi.';
            }
            if ($mapRows) {
                $mapTotal = array_sum(array_map(static fn(array $row): float => (float) $row['weight_percent'], $mapRows));
                if (abs($mapTotal - 100.0) > 0.001) $errors[] = 'Bobot alokasi dimensi item #' . $item['psych_item_id'] . ' harus 100%.';
                foreach ($mapRows as $mapRow) {
                    if (!in_array((int) $mapRow['psych_dimension_id'], $versionDimensionIds, true)) {
                        $errors[] = 'Alokasi item #' . $item['psych_item_id'] . ' menunjuk dimensi di luar versi instrumen.';
                    }
                    if ((float) $mapRow['weight_percent'] < 0 || (float) $mapRow['weight_percent'] > 100) {
                        $errors[] = 'Bobot alokasi dimensi item #' . $item['psych_item_id'] . ' harus antara 0–100%.';
                    }
                }
            }
            if ((string) $version['scoring_model'] === 'MATRIX' && $item['section_type'] === 'OBJECTIVE') {
                $matrixDimensions = $db->table('psych_scoring_matrix')
                    ->distinct()->select('psych_dimension_id')
                    ->where('psych_item_revision_id', (int) $item['psych_item_revision_id'])
                    ->where('psych_dimension_id IS NOT NULL', null, false)
                    ->get()->getResultArray();
                foreach ($matrixDimensions as $matrixDimension) {
                    if (!in_array((int) $matrixDimension['psych_dimension_id'], $versionDimensionIds, true)) {
                        $errors[] = 'Matriks item #' . $item['psych_item_id'] . ' menunjuk dimensi di luar versi instrumen.';
                    }
                }
            }
        }
        $versionConfig = json_decode((string) ($version['config_json'] ?? ''), true);
        $modelConfirmed = ($versionConfig['scoring']['model_confirmed'] ?? false) === true
            || count($items) > 0 || $pendingImportJobs > 0;
        if (!$modelConfirmed) {
            $errors[] = 'Pilih dan simpan model penskoran pada tahap Konfigurasi Penskoran sebelum melanjutkan.';
        }
        $normalizationFormula = strtoupper((string) ($versionConfig['scoring']['normalization']['formula'] ?? ''));
        if ($normalizationFormula !== '' && $normalizationFormula !== 'PERCENT_OF_MAX') {
            $errors[] = 'Formula normalisasi scoring tidak didukung.';
        }
        $dimensionCount = count($versionDimensionIds);
        if ((string) $version['scoring_model'] === 'MATRIX') {
            if ($dimensionCount < 1) $errors[] = 'Model scoring MATRIX memerlukan minimal satu dimensi.';
            foreach ($items as $item) {
                if ($item['section_type'] !== 'OBJECTIVE') continue;
                $optionRows = $db->table('psych_option')->select('id')
                    ->where('psych_item_revision_id', (int) $item['psych_item_revision_id'])
                    ->get()->getResultArray();
                if (!$optionRows) {
                    $errors[] = 'Item objektif #' . $item['psych_item_id'] . ' belum memiliki opsi.';
                    continue;
                }
                $matrixRows = $db->table('psych_scoring_matrix')
                    ->select('psych_option_id, psych_dimension_id, points, response_role')
                    ->where('psych_item_revision_id', (int) $item['psych_item_revision_id'])
                    ->get()->getResultArray();
                $hasReverseRole = (bool) array_filter($matrixRows,
                    static fn(array $row): bool => (string) $row['response_role'] === 'REVERSE');
                if ((int) ($item['reverse_scoring'] ?? 0) === 1 && $hasReverseRole) {
                    $errors[] = 'Item #' . $item['psych_item_id']
                        . ' tidak boleh mengaktifkan reverse_scoring item dan response_role REVERSE sekaligus.';
                }
                if (($hasReverseRole || (int) ($item['reverse_scoring'] ?? 0) === 1)
                    && !in_array((string) $item['response_mode'], ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)) {
                    $errors[] = 'Reverse scoring hanya didukung pada item pilihan tunggal (#' . $item['psych_item_id'] . ').';
                }
                if (strtoupper((string) $item['item_type']) === 'MOST_LEAST'
                    && ($hasReverseRole || (int) ($item['reverse_scoring'] ?? 0) === 1)) {
                    $errors[] = 'MOST_LEAST tidak boleh menggunakan reverse scoring.';
                }
                $optionPoints = [];
                $seenMatrixTuples = [];
                $validOptionIds = array_fill_keys(array_map(
                    static fn(array $option): int => (int) $option['id'], $optionRows
                ), true);
                $dimensionScaleMaxima = [];
                foreach ($matrixRows as $matrixRow) {
                    if ((string) $matrixRow['response_role'] === 'SELECT') {
                        $dimensionId = (int) $matrixRow['psych_dimension_id'];
                        $dimensionScaleMaxima[$dimensionId] = max(
                            (float) ($dimensionScaleMaxima[$dimensionId] ?? 0),
                            (float) $matrixRow['points']
                        );
                    }
                }
                foreach ($matrixRows as $matrixRow) {
                    $optionId = (int) $matrixRow['psych_option_id'];
                    $dimensionId = (int) ($matrixRow['psych_dimension_id'] ?? 0);
                    $role = strtoupper((string) $matrixRow['response_role']);
                    $points = (float) $matrixRow['points'];
                    if (!isset($validOptionIds[$optionId])) {
                        $errors[] = 'Matriks item #' . $item['psych_item_id']
                            . ' menunjuk opsi yang bukan bagian dari revisi item.';
                    }
                    if (!in_array($role, ['SELECT', 'IGNORE', 'MOST', 'LEAST', 'REVERSE'], true)
                        || !$this->isValidScoringPoints($points, (string) $item['response_mode'], $role, $itemType)) {
                        $errors[] = 'Matriks item #' . $item['psych_item_id'] . ' memiliki response role/poin tidak valid.';
                    }
                    $tuple = $optionId . ':' . $dimensionId;
                    $tupleKey = (string) $item['response_mode'] === 'MOST_LEAST' ? $tuple . ':' . $role : $tuple;
                    if (isset($seenMatrixTuples[$tupleKey])) {
                        $errors[] = 'Matriks item #' . $item['psych_item_id']
                            . ' memiliki aturan ganda untuk opsi, dimensi, dan peran yang sama.';
                    }
                    $seenMatrixTuples[$tupleKey] = true;
                    if ($role !== 'IGNORE') {
                        if ($role === 'REVERSE') {
                            $points = max(0.0, (float) ($dimensionScaleMaxima[$dimensionId] ?? 0) - $points);
                            $role = 'SELECT';
                        }
                        $optionPoints[$optionId][$role] = ($optionPoints[$optionId][$role] ?? 0.0) + $points;
                    }
                }
                $responseMode = (string) ($item['response_mode'] ?? '');
                foreach ($optionRows as $option) {
                    $optionId = (int) $option['id'];
                    if ($responseMode === 'MOST_LEAST') {
                        if (!isset($optionPoints[$optionId]['MOST']) || !isset($optionPoints[$optionId]['LEAST'])) {
                            $errors[] = 'Opsi ' . $optionId . ' pada item MOST_LEAST #' . $item['psych_item_id']
                                . ' harus memiliki aturan skor MOST dan LEAST.';
                        }
                    } elseif (!isset($optionPoints[$optionId]['SELECT']) && !isset($optionPoints[$optionId]['REVERSE'])) {
                        $errors[] = 'Opsi ' . $optionId . ' pada item #' . $item['psych_item_id'] . ' belum memiliki aturan skor.';
                    }
                }
                if ($responseMode === 'MOST_LEAST') {
                    $maximumPossible = 0.0;
                    foreach ($optionRows as $mostOption) foreach ($optionRows as $leastOption) {
                        if ((int) $mostOption['id'] === (int) $leastOption['id']) continue;
                        $pairScore = (float) ($optionPoints[(int) $mostOption['id']]['MOST'] ?? 0)
                            + (float) ($optionPoints[(int) $leastOption['id']]['LEAST'] ?? 0);
                        $maximumPossible = max($maximumPossible, $pairScore);
                    }
                } else {
                    $possibleScores = array_map(static function (array $roles): float {
                        return (float) ($roles['SELECT'] ?? 0.0);
                    }, $optionPoints);
                    if ((int) ($item['reverse_scoring'] ?? 0) === 1) {
                        $scaleMaximum = array_sum($dimensionScaleMaxima);
                        $maximumPossible = $possibleScores
                            ? max(0.0, $scaleMaximum - min($possibleScores)) : 0.0;
                    } elseif (in_array($responseMode, ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)) {
                        $maximumPossible = max([0.0, ...$possibleScores]);
                    } else {
                        $maximumPossible = array_sum(array_map(static fn(float $score): float => max(0.0, $score), $possibleScores));
                    }
                }
                if (abs($maximumPossible - (float) $item['max_point']) > 0.0001) {
                    $errors[] = 'Skor maksimum matriks item #' . $item['psych_item_id']
                        . ' melebihi Max Point yang ditetapkan (' . $item['max_point'] . ').';
                }
            }
        }
        $data = ['version_id' => $versionId, 'version_status' => $version['status'],
            'section_count' => count($sections), 'item_count' => count($items),
            'dimension_count' => $dimensionCount, 'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'pass' => $errors === []];
        return ['ok' => true, 'status' => 200, 'data' => $data];
    }

    public function publish(int $versionId, array $actor): array
    {
        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat dipublikasikan ulang.');
            }
            $check = $this->preflight($versionId);
            if (!($check['data']['pass'] ?? false)) {
                $db->transRollback();
                return $this->error(422, 'PREFLIGHT_FAILED', 'Preflight instrumen belum lulus: ' . implode(' ', $check['data']['errors']));
            }
            $fingerprint = $this->fingerprint($db, $versionId);
            $db->table('psych_instrument_version')->where('id', $versionId)->update([
                'status' => 'READY', 'fingerprint' => $fingerprint,
            ]);
            $db->table('psych_instrument')->where('id', (int) $version['psych_instrument_id'])->update([
                'status' => 'READY', 'version_label' => $version['version_label'],
                'updated_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'PUBLISH_PSYCH_VERSION', 'MASTER_UJIAN', 'Publikasi versi psikologi ' . $version['version_label'],
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_instrument_version', $versionId, ['status' => 'DRAFT'],
                ['status' => 'READY', 'fingerprint' => $fingerprint]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit publish Psychology version failed.');
            return ['ok' => true, 'status' => 200, 'data' => ['version_id' => $versionId, 'status' => 'READY', 'fingerprint' => $fingerprint]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Publish Psychology version failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Versi instrumen tidak dapat dipublikasikan.');
        }
    }

    public function lockForPreparation($db, int $versionId): array
    {
        $version = $this->versionForUpdate($db, $versionId);
        if ($version === null || !in_array($version['status'], ['READY', 'LOCKED'], true)
            || trim((string) ($version['fingerprint'] ?? '')) === '') {
            throw new RuntimeException('Versi instrumen Psikologi belum READY.');
        }
        if ($version['locked_at'] === null) {
            $db->table('psych_instrument_version')->where('id', $versionId)->update([
                'status' => 'LOCKED', 'locked_at' => date('Y-m-d H:i:s'),
            ]);
        }
        return $version;
    }

    private function versionForUpdate($db, int $id): ?array
    {
        return $id > 0 ? ($db->query('SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE', [$id])->getRowArray() ?: null) : null;
    }

    private function saveItemDimensionMap($db, int $versionItemId, int $versionId, array $map): void
    {
        if (!$map) return;
        $normalized = []; $sum = 0.0;
        foreach ($map as $row) {
            if (!is_array($row)) throw new RuntimeException('Item dimension mapping invalid.');
            $dimensionId = $this->positive($row['dimension_id'] ?? null);
            $weight = $row['weight_percent'] ?? null;
            if ($dimensionId < 1 || !is_numeric($weight) || (float) $weight < 0
                || $db->table('psych_version_dimension')->where('psych_instrument_version_id', $versionId)
                    ->where('psych_dimension_id', $dimensionId)->countAllResults() < 1) {
                throw new RuntimeException('Item dimension mapping is outside instrument version.');
            }
            if (isset($normalized[$dimensionId])) throw new RuntimeException('Duplicate item dimension mapping.');
            $normalized[$dimensionId] = (float) $weight;
            $sum += (float) $weight;
        }
        if (abs($sum - 100.0) > 0.001)
            throw new RuntimeException('Item dimension mapping weights must total 100%.');
        foreach ($normalized as $dimensionId => $weight) {
            $db->table('psych_version_item_dimension')->insert([
                'psych_version_item_id' => $versionItemId,
                'psych_dimension_id' => $dimensionId,
                'weight_percent' => $weight,
            ]);
        }
    }

    private function refreshDraftFingerprint($db, int $versionId): void
    {
        $db->table('psych_instrument_version')->where('id', $versionId)->update([
            'fingerprint' => null,
        ]);
    }

    private function fingerprint($db, int $versionId): string
    {
        $version = $db->table('psych_instrument_version')->where('id', $versionId)->get()->getRowArray();
        $sections = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)
            ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();
        $items = $db->table('psych_version_item')->where('psych_instrument_version_id', $versionId)
            ->orderBy('sequence_no', 'ASC')->get()->getResultArray();
        $itemDimensionMap = $db->table('psych_version_item_dimension AS im')
            ->select('im.psych_version_item_id, im.psych_dimension_id, im.weight_percent')
            ->join('psych_version_item AS vi', 'vi.id = im.psych_version_item_id')
            ->where('vi.psych_instrument_version_id', $versionId)
            ->orderBy('im.psych_version_item_id', 'ASC')->orderBy('im.psych_dimension_id', 'ASC')
            ->get()->getResultArray();
        $mediaRefs = $db->table('psych_item_revision_media AS prm')
            ->select('vi.id AS psych_version_item_id, prm.psych_item_revision_id, prm.media_asset_id, prm.media_role, prm.sort_order')
            ->join('psych_version_item AS vi', 'vi.psych_item_revision_id = prm.psych_item_revision_id')
            ->where('vi.psych_instrument_version_id', $versionId)
            ->orderBy('vi.id', 'ASC')->orderBy('prm.sort_order', 'ASC')
            ->get()->getResultArray();
        $dimensions = $db->table('psych_version_dimension')->where('psych_instrument_version_id', $versionId)
            ->orderBy('sort_order', 'ASC')->get()->getResultArray();
        $norms = $db->table('psych_version_norm')->where('psych_instrument_version_id', $versionId)
            ->orderBy('sort_order', 'ASC')->get()->getResultArray();
        return hash('sha256', json_encode([
            'version' => [$version['psych_instrument_id'], $version['version_no'], $version['version_label'], $version['scoring_model'], $version['config_json']],
            'sections' => $sections, 'items' => $items, 'item_dimension_map' => $itemDimensionMap,
            'media' => $mediaRefs, 'dimensions' => $dimensions, 'norms' => $norms,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function isScoringModelConfirmed($db, array $version): bool
    {
        $config = json_decode((string) ($version['config_json'] ?? ''), true);
        if (($config['scoring']['model_confirmed'] ?? false) === true) return true;
        if ((int) $db->table('psych_version_item')
            ->where('psych_instrument_version_id', (int) $version['id'])->countAllResults() > 0) return true;
        return (int) $db->table('psych_import_jobs')
            ->where('psych_instrument_version_id', (int) $version['id'])
            ->where('status <>', 'COMMITTED')->countAllResults() > 0;
    }

    private function isValidScoringPoints(
        mixed $points,
        string $responseMode,
        string $role,
        string $itemType = ''
    ): bool {
        if (!is_numeric($points)) return false;
        $value = (float) $points;
        if (!is_finite($value)) return false;
        $isMostLeast = strtoupper($responseMode) === 'MOST_LEAST' || strtoupper($itemType) === 'MOST_LEAST';
        return $value >= 0 || ($isMostLeast && strtoupper($role) === 'LEAST');
    }

    private function isValidNormGroup(string $group): bool
    {
        return $group === '' || preg_match('/^[A-Z0-9][A-Z0-9_.-]{0,63}$/D', $group) === 1;
    }

    private function positive(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return is_int($id) ? $id : 0;
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function error(int $status, string $code, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'code' => $code, 'message' => $message];
    }
}
