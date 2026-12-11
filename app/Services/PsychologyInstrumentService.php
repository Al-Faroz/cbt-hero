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
            ->select('pi.id, pi.nama, pi.status, pi.scoring_model, pi.version_label, pi.notes, pi.updated_at')
            ->where('pi.kegiatan_id', $kegiatanId)->orderBy('pi.nama', 'ASC')->get()->getResultArray();
        foreach ($items as &$item) {
            $item['versions'] = $db->table('psych_instrument_version')
                ->select('id, version_no, version_label, status, fingerprint, locked_at, created_at, config_json')
                ->where('psych_instrument_id', (int) $item['id'])
                ->orderBy('version_no', 'DESC')->get()->getResultArray();
            $latestConfig = json_decode((string) ($item['versions'][0]['config_json'] ?? ''), true);
            $item['category'] = $latestConfig['identity']['category'] ?? null;
            $item['purpose'] = $latestConfig['identity']['purpose'] ?? null;
        }
        unset($item);
        return ['ok' => true, 'status' => 200, 'data' => ['kegiatan' => $kegiatan, 'items' => $items]];
    }

    public function create(int $kegiatanId, array $payload, array $actor): array
    {
        $name = trim($this->scalar($payload['nama'] ?? null));
        $notes = trim($this->scalar($payload['notes'] ?? null));
        $model = strtoupper(trim($this->scalar($payload['scoring_model'] ?? 'MATRIX')));
        $category = trim($this->scalar($payload['category'] ?? ''));
        $purpose = trim($this->scalar($payload['purpose'] ?? ''));
        $allowedCategories = ['KEPRIBADIAN', 'MINAT', 'SIKAP', 'MOTIVASI', 'GAYA_KEBIASAAN_BELAJAR'];
        if ($kegiatanId < 1 || $name === '' || mb_strlen($name) > 180
            || !in_array($model, ['MATRIX', 'MANUAL'], true)
            || !in_array($category, $allowedCategories, true)
            || $purpose === '' || mb_strlen($purpose) > 2000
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
                'kegiatan_id' => $kegiatanId, 'nama' => $name, 'version_label' => 'v1',
                'status' => 'DRAFT', 'scoring_model' => $model, 'allow_shuffle' => 0,
                'notes' => $notes === '' ? null : $notes,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
                'updated_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $instrumentId = (int) $db->insertID();
            $db->table('psych_instrument_version')->insert([
                'psych_instrument_id' => $instrumentId, 'version_no' => 1,
                'version_label' => 'v1', 'status' => 'DRAFT', 'scoring_model' => $model,
                'config_json' => json_encode(['identity' => [
                    'category' => $category, 'purpose' => $purpose,
                ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
        $category = trim($this->scalar($payload['category'] ?? ''));
        $purpose = trim($this->scalar($payload['purpose'] ?? ''));
        $allowedCategories = ['KEPRIBADIAN', 'MINAT', 'SIKAP', 'MOTIVASI', 'GAYA_KEBIASAAN_BELAJAR'];
        if ($versionId < 1 || !in_array($category, $allowedCategories, true)
            || $purpose === '' || mb_strlen($purpose) > 2000) {
            return $this->error(422, 'VALIDATION_FAILED', 'Kategori dan tujuan instrumen wajib diisi dengan benar.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $db->query(
                'SELECT v.*, i.nama AS instrument_name FROM psych_instrument_version v '
                . 'INNER JOIN psych_instrument i ON i.id = v.psych_instrument_id WHERE v.id = ? FOR UPDATE',
                [$versionId]
            )->getRowArray();
            if ($version === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'VERSION_LOCKED', 'Identitas hanya dapat diubah pada versi DRAFT yang belum terkunci.');
            }
            $config = json_decode((string) ($version['config_json'] ?? ''), true);
            if (!is_array($config)) $config = [];
            $previous = is_array($config['identity'] ?? null) ? $config['identity'] : [];
            $config['identity'] = ['category' => $category, 'purpose' => $purpose];
            $db->table('psych_instrument_version')->where('id', $versionId)->update([
                'config_json' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]);
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'UPDATE_PSYCH_INSTRUMENT_IDENTITY', 'MASTER_UJIAN',
                'Memperbarui identitas instrumen ' . $version['instrument_name'],
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_instrument_version', $versionId, $previous, $config['identity']);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit identitas instrumen gagal.');
            return ['ok' => true, 'status' => 200, 'data' => ['identity' => $config['identity']]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Update Psychology identity failed: {message}', ['message' => $e->getMessage()]);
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
                $versionItem['current_revision_no'] = (int) $db->table('psych_item_revision')
                    ->select('revision_no')->where('id', (int) $versionItem['psych_item_revision_id'])
                    ->get()->getRowArray()['revision_no'];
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
        $versionConfig = json_decode((string) ($version['config_json'] ?? ''), true);
        $version['identity'] = is_array($versionConfig['identity'] ?? null) ? $versionConfig['identity'] : [];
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
        $plannedCount = filter_var($payload['planned_item_count'] ?? 5, FILTER_VALIDATE_INT);
        $allowedModes = $type === 'OBJECTIVE' ? ['SINGLE_CHOICE', 'MULTIPLE_CHOICE'] : ['TEXT'];
        if ($key === '' || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $key)
            || $name === '' || mb_strlen($name) > 180
            || !in_array($type, ['OBJECTIVE', 'WRITTEN'], true)
            || !in_array($responseMode, $allowedModes, true)
            || !is_int($order) || $order < 0 || !is_bool($required)
            || !is_int($plannedCount) || $plannedCount < 1 || $plannedCount > 200) {
            return $this->error(422, 'VALIDATION_FAILED', 'Data section belum valid.');
        }
        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $this->versionForUpdate($db, $versionId);
            if ($version === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi tidak ditemukan.'); }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah dipublikasikan atau digunakan Preparation.');
            }
            $plannedTotal = $plannedCount;
            $existingSections = $db->table('psych_section')
                ->select('id, metadata_json')
                ->where('psych_instrument_version_id', $versionId)
                ->get()->getResultArray();
            foreach ($existingSections as $existingSection) {
                if ($sectionId !== null && (int) $existingSection['id'] === $sectionId) continue;
                $existingMeta = json_decode((string) ($existingSection['metadata_json'] ?? ''), true);
                $plannedTotal += max(1, min(200, (int) ($existingMeta['planned_item_count'] ?? 5)));
            }
            if ($plannedTotal > 200) {
                $db->transRollback();
                return $this->error(422, 'TEMPLATE_ITEM_LIMIT',
                    'Total butir yang direncanakan untuk seluruh bagian maksimal 200.');
            }
            $values = ['psych_instrument_version_id' => $versionId, 'section_key' => $key,
                'name' => $name, 'section_type' => $type, 'response_mode' => $responseMode ?: null,
                'instructions_html' => $this->scalar($payload['instructions_html'] ?? ''),
                'sort_order' => $order, 'is_required' => $required ? 1 : 0,
                'metadata_json' => json_encode(['planned_item_count' => $plannedCount], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
            if ($sectionId === null) {
                $db->table('psych_section')->insert($values);
                $sectionId = (int) $db->insertID();
            } else {
                $exists = $db->table('psych_section')->where('id', $sectionId)
                    ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
                if ($exists === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Bagian instrumen tidak ditemukan.'); }
                $db->table('psych_section')->where('id', $sectionId)->update($values);
            }
            $this->refreshDraftFingerprint($db, $versionId);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit section gagal.');
            return ['ok' => true, 'status' => 200, 'data' => ['section_id' => $sectionId]];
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
            $section = $db->table('psych_section')->where('id', $sectionId)
                ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
            $item = $db->table('psych_item')->where('id', $itemId)
                ->where('psych_instrument_id', (int) $version['psych_instrument_id'])->get()->getRowArray();
            $revision = $db->table('psych_item_revision')->where('id', $revisionId)
                ->where('psych_item_id', $itemId)->get()->getRowArray();
            if ($section === null || $item === null || $revision === null) {
                $db->transRollback(); return $this->error(422, 'ITEM_VERSION_MISMATCH', 'Item, revisi, dan section harus berasal dari instrumen/versi yang sama.');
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
        $maxPoint = is_numeric($payload['max_point'] ?? null) ? (float) $payload['max_point'] : 1.0;
        $reverse = $payload['reverse_scoring'] ?? false;
        $options = $payload['options'] ?? [];
        $scoreMap = $payload['score_map'] ?? [];
        $dimensionMap = $payload['dimension_map'] ?? [];
        [$options, $scoreMap] = $this->normalizeOptionKeys($options, $scoreMap);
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
            if ($section['section_type'] === 'OBJECTIVE' && !$options) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_REQUIRED', 'Bagian Pilihan Respons memerlukan pilihan jawaban.');
            }
            $itemContractError = $this->itemSectionContractError(
                $section, $itemType, (string) $version['scoring_model'], $dimensionMap
            );
            if ($itemContractError !== null) {
                $db->transRollback();
                return $this->error(422, 'ITEM_CONTRACT_INVALID', $itemContractError);
            }
            $scoringError = $this->scoringMatrixPayloadError(
                $db, $versionId, $version, $section, $itemType, $reverse, $options, $scoreMap, $dimensionMap, $maxPoint
            );
            if ($scoringError !== null) {
                $db->transRollback();
                return $this->error(422, 'SCORING_MATRIX_INVALID', $scoringError);
            }
            $optionKeys = [];
            foreach ($options as $option) {
                if (!is_array($option)) {
                    $db->transRollback();
                    return $this->error(422, 'OPTIONS_INVALID', 'Format pilihan respons tidak valid.');
                }
                $optionKey = strtoupper(trim($this->scalar($option['option_key'] ?? '')));
                if ($optionKey === '' || isset($optionKeys[$optionKey])) {
                    $db->transRollback();
                    return $this->error(422, 'OPTIONS_DUPLICATE', 'Kode pilihan respons wajib unik dalam satu butir.');
                }
                $optionKeys[$optionKey] = true;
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
                if (!isset($optionIds[$optionKey]) || $dimensionId < 1 || !is_numeric($points)
                    || !in_array($role, ['SELECT', 'REVERSE', 'IGNORE'], true)) {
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
            return $this->error(422, 'ITEM_CREATE_FAILED', 'Butir tidak dapat dibuat. Periksa Kode Butir, pilihan respons, dan matriks skor.');
        }
    }

    public function reviseItem(int $versionId, array $payload, array $actor): array
    {
        $itemId = $this->positive($payload['psych_item_id'] ?? null);
        $sectionId = $this->positive($payload['section_id'] ?? null);
        $sequence = $this->positive($payload['sequence_no'] ?? null);
        $content = $this->scalar($payload['content_html'] ?? '');
        $itemType = strtoupper(trim($this->scalar($payload['item_type'] ?? '')));
        $maxPoint = is_numeric($payload['max_point'] ?? null) ? (float) $payload['max_point'] : 1.0;
        $reverse = $payload['reverse_scoring'] ?? false;
        $options = $payload['options'] ?? [];
        $scoreMap = $payload['score_map'] ?? [];
        $dimensionMap = $payload['dimension_map'] ?? [];
        [$options, $scoreMap] = $this->normalizeOptionKeys($options, $scoreMap);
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
            $section = $db->table('psych_section')->where('id', $sectionId)
                ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
            $item = $db->table('psych_item')->where('id', $itemId)
                ->where('psych_instrument_id', (int) $version['psych_instrument_id'])->get()->getRowArray();
            $mapping = $db->table('psych_version_item')->where('psych_instrument_version_id', $versionId)
                ->where('psych_item_id', $itemId)->get()->getRowArray();
            if ($section === null || $item === null || $mapping === null) {
                $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Item tidak termasuk versi instrumen ini.');
            }
            if ($section['section_type'] === 'OBJECTIVE' && !$options) {
                $db->transRollback(); return $this->error(422, 'OPTIONS_REQUIRED', 'Bagian Pilihan Respons memerlukan pilihan jawaban.');
            }
            $itemContractError = $this->itemSectionContractError(
                $section, $itemType, (string) $version['scoring_model'], $dimensionMap
            );
            if ($itemContractError !== null) {
                $db->transRollback();
                return $this->error(422, 'ITEM_CONTRACT_INVALID', $itemContractError);
            }
            $scoringError = $this->scoringMatrixPayloadError(
                $db, $versionId, $version, $section, $itemType, $reverse, $options, $scoreMap, $dimensionMap, $maxPoint
            );
            if ($scoringError !== null) {
                $db->transRollback();
                return $this->error(422, 'SCORING_MATRIX_INVALID', $scoringError);
            }
            $optionKeys = [];
            foreach ($options as $option) {
                if (!is_array($option)) {
                    $db->transRollback();
                    return $this->error(422, 'OPTIONS_INVALID', 'Format pilihan respons tidak valid.');
                }
                $optionKey = strtoupper(trim($this->scalar($option['option_key'] ?? '')));
                if ($optionKey === '' || isset($optionKeys[$optionKey])) {
                    $db->transRollback();
                    return $this->error(422, 'OPTIONS_DUPLICATE', 'Kode pilihan respons wajib unik dalam satu butir.');
                }
                $optionKeys[$optionKey] = true;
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
                if (!isset($optionIds[$key]) || $dimensionId < 1 || !is_numeric($points)
                    || !in_array($role, ['SELECT', 'REVERSE', 'IGNORE'], true)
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
        $dimensionRaw = $payload['dimension_id'] ?? null;
        $dimensionId = $this->positive($dimensionRaw);
        $dimensionIsValid = $dimensionRaw === null || $dimensionRaw === ''
            || (filter_var($dimensionRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false);
        // norm_group is an explicit population key, not a free-form fallback label.
        $group = strtoupper(trim($this->scalar($payload['norm_group'] ?? '')));
        $category = trim($this->scalar($payload['category'] ?? ''));
        $interpretation = trim($this->scalar($payload['interpretation'] ?? ''));
        $min = $payload['min_score'] ?? null;
        $max = $payload['max_score'] ?? null;
        $order = filter_var($payload['sort_order'] ?? 0, FILTER_VALIDATE_INT);
        if (!$dimensionIsValid || !$this->isValidNormGroup($group)
            || $category === '' || mb_strlen($category) > 100 || mb_strlen($interpretation) > 2000
            || !is_int($order) || $order < 0
            || ($min !== null && (!is_numeric($min) || !is_finite((float) $min)))
            || ($max !== null && (!is_numeric($max) || !is_finite((float) $max)))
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
        if (!is_array($scoring)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Konfigurasi scoring harus berupa objek scoring.');
        }
        $normalization = $scoring['normalization'] ?? [];
        if (!is_array($normalization)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Konfigurasi normalisasi tidak valid.');
        }
        $formula = strtoupper(trim($this->scalar($normalization['formula'] ?? '')));
        if (!in_array($formula, ['', 'PERCENT_OF_MAX'], true)) {
            return $this->error(422, 'UNSUPPORTED_NORMALIZATION', 'Formula normalisasi yang didukung saat ini hanya PERCENT_OF_MAX.');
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
                return $this->error(423, 'VERSION_LOCKED', 'Konfigurasi scoring hanya dapat diubah pada versi DRAFT yang belum terkunci.');
            }
            $config = json_decode((string) ($version['config_json'] ?? ''), true);
            $config = is_array($config) ? $config : [];
            if ($formula === '') {
                unset($config['scoring']['normalization']);
                if (isset($config['scoring']) && $config['scoring'] === []) unset($config['scoring']);
            } else {
                $config['scoring'] = is_array($config['scoring'] ?? null) ? $config['scoring'] : [];
                $config['scoring']['normalization'] = ['formula' => $formula, 'scale_min' => 0, 'scale_max' => 100];
            }
            $db->table('psych_instrument_version')->where('id', $versionId)->update([
                'config_json' => $config ? json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'fingerprint' => null,
            ]);
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'UPDATE_PSYCHOLOGY_SCORING_CONFIG', 'MASTER_UJIAN',
                'Mengubah konfigurasi scoring versi psikologi #' . $versionId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_instrument_version', $versionId,
                ['config_json' => $version['config_json'] ?? null],
                ['config_json' => $config]);
            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Commit scoring configuration failed.');
            }
            return ['ok' => true, 'status' => 200, 'data' => [
                'version_id' => $versionId,
                'normalization' => $formula === '' ? null : $config['scoring']['normalization'],
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Save Psychology scoring config failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'SCORING_CONFIG_FAILED', 'Konfigurasi scoring tidak dapat disimpan.');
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
            ->select('vi.*, s.section_type, s.response_mode, pi.status AS item_status, pir.item_type, pir.content_html')
            ->join('psych_section AS s', 's.id = vi.psych_section_id')
            ->join('psych_item AS pi', 'pi.id = vi.psych_item_id')
            ->join('psych_item_revision AS pir', 'pir.id = vi.psych_item_revision_id')
            ->where('vi.psych_instrument_version_id', $versionId)
            ->orderBy('vi.sequence_no', 'ASC')->get()->getResultArray();
        $errors = [];
        $warnings = [];
        if (!$sections) $errors[] = 'Instrumen belum memiliki section.';
        if (!$items) $errors[] = 'Instrumen belum memiliki item.';
        foreach ($sections as $section) {
            $validMode = $section['section_type'] === 'OBJECTIVE'
                ? in_array($section['response_mode'], ['SINGLE_CHOICE', 'MULTIPLE_CHOICE'], true)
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
                $errors[] = 'Bagian Pilihan Respons harus ditempatkan sebelum bagian Isian / Uraian.';
        }
        $seen = [];
        foreach ($items as $item) {
            if ($item['item_status'] !== 'ACTIVE') $errors[] = 'Butir #' . $item['psych_item_id'] . ' tidak aktif.';
            if (trim((string) $item['content_html']) === '') $errors[] = 'Konten butir #' . $item['psych_item_id'] . ' kosong.';
            if (isset($seen[(int) $item['sequence_no']])) $errors[] = 'Urutan butir duplikat.';
            $seen[(int) $item['sequence_no']] = true;
            $itemType = strtoupper((string) $item['item_type']);
            $contractError = $this->itemSectionContractError(
                ['section_type' => $item['section_type'], 'response_mode' => $item['response_mode']],
                $itemType,
                (string) $version['scoring_model'],
                []
            );
            if ($contractError !== null) {
                $errors[] = 'Butir #' . $item['psych_item_id'] . ': ' . $contractError;
            }
            if ($itemType === 'MOST_LEAST') {
                if ($item['section_type'] !== 'OBJECTIVE' || (string) $item['response_mode'] !== 'SINGLE_CHOICE') {
                    $errors[] = 'Butir Sesuai / Tidak Sesuai #' . $item['psych_item_id'] . ' harus berada pada Bagian Pilihan Respons dengan cara menjawab Pilih Satu.';
                }
                if ((string) $version['scoring_model'] !== 'MATRIX') {
                    $errors[] = 'Butir Sesuai / Tidak Sesuai #' . $item['psych_item_id'] . ' memerlukan model penskoran Matriks.';
                }
            }
        }
        $versionDimensionIds = array_map('intval', array_column(
            $db->table('psych_version_dimension')->select('psych_dimension_id')
                ->where('psych_instrument_version_id', $versionId)->get()->getResultArray(),
            'psych_dimension_id'
        ));
        // Mirror PsychologyScoringService theoretical maxima: sum item maxima for
        // the total and accumulate each dimension's maximum contribution per item.
        $theoreticalScoreMaxima = ['total' => 0.0];
        foreach ($versionDimensionIds as $dimensionId) {
            $theoreticalScoreMaxima['dimension:' . $dimensionId] = 0.0;
        }
        foreach ($items as $item) {
            $mapRows = $db->table('psych_version_item_dimension')
                ->where('psych_version_item_id', (int) $item['id'])->get()->getResultArray();
            $itemMaximumValue = $item['max_point'] ?? null;
            $itemMaximumValid = is_numeric($itemMaximumValue)
                && is_finite((float) $itemMaximumValue) && (float) $itemMaximumValue >= 0;
            if (!$itemMaximumValid) {
                $errors[] = 'Skor Maksimum butir #' . $item['psych_item_id'] . ' tidak valid.';
            } else {
                $itemMaximum = (float) $itemMaximumValue;
                $theoreticalScoreMaxima['total'] += $itemMaximum;
                if ((string) $version['scoring_model'] === 'MANUAL') {
                    foreach ($mapRows as $mapRow) {
                        $dimensionId = (int) ($mapRow['psych_dimension_id'] ?? 0);
                        $weight = $mapRow['weight_percent'] ?? null;
                        if (isset($theoreticalScoreMaxima['dimension:' . $dimensionId])
                            && is_numeric($weight) && is_finite((float) $weight)
                            && (float) $weight >= 0 && (float) $weight <= 100) {
                            $theoreticalScoreMaxima['dimension:' . $dimensionId] += $itemMaximum * (float) $weight / 100;
                        }
                    }
                }
            }
            if (!$mapRows && $item['section_type'] === 'WRITTEN' && (string) $version['scoring_model'] === 'MANUAL') {
                $errors[] = 'Butir Isian #' . $item['psych_item_id'] . ' wajib dialokasikan ke dimensi pada model Manual.';
            }
            if ($mapRows) {
                $mapTotal = array_sum(array_map(static fn(array $row): float => (float) $row['weight_percent'], $mapRows));
                if (abs($mapTotal - 100.0) > 0.001) $errors[] = 'Bobot alokasi dimensi butir #' . $item['psych_item_id'] . ' harus 100%.';
                foreach ($mapRows as $mapRow) {
                    if (!in_array((int) $mapRow['psych_dimension_id'], $versionDimensionIds, true)) {
                        $errors[] = 'Alokasi butir #' . $item['psych_item_id'] . ' menunjuk dimensi di luar versi instrumen.';
                    }
                    if ((float) $mapRow['weight_percent'] < 0 || (float) $mapRow['weight_percent'] > 100) {
                        $errors[] = 'Bobot alokasi dimensi butir #' . $item['psych_item_id'] . ' harus antara 0–100%.';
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
                        $errors[] = 'Matriks butir #' . $item['psych_item_id'] . ' menunjuk dimensi di luar versi instrumen.';
                    }
                }
            }
        }
        $versionConfig = json_decode((string) ($version['config_json'] ?? ''), true);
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
                    $errors[] = 'Butir Pilihan Respons #' . $item['psych_item_id'] . ' belum memiliki opsi.';
                    continue;
                }
                if (strtoupper((string) $item['item_type']) === 'MOST_LEAST' && count($optionRows) < 2) {
                    $errors[] = 'Butir Sesuai / Tidak Sesuai #' . $item['psych_item_id'] . ' memerlukan sedikitnya dua pernyataan.';
                }
                $matrixRows = $db->table('psych_scoring_matrix')
                    ->select('psych_option_id, psych_dimension_id, points, response_role')
                    ->where('psych_item_revision_id', (int) $item['psych_item_revision_id'])
                    ->get()->getResultArray();
                $revision = $db->table('psych_item_revision')->select('reverse_scoring')
                    ->where('id', (int) $item['psych_item_revision_id'])->get()->getRowArray();
                $hasReverseRole = (bool) array_filter($matrixRows,
                    static fn(array $row): bool => (string) $row['response_role'] === 'REVERSE');
                if ((int) ($revision['reverse_scoring'] ?? 0) === 1 && $hasReverseRole) {
                    $errors[] = 'Butir #' . $item['psych_item_id']
                        . ' tidak boleh memakai Pembalikan Skor tingkat butir dan pilihan sekaligus.';
                }
                foreach ($matrixRows as $matrixRow) {
                    if (!is_numeric($matrixRow['points']) || (float) $matrixRow['points'] < 0) {
                        $errors[] = 'Matriks butir #' . $item['psych_item_id'] . ' memiliki poin negatif/tidak valid.';
                    }
                }
                if (strtoupper((string) $item['item_type']) === 'MOST_LEAST' && $hasReverseRole) {
                    $errors[] = 'Butir Sesuai / Tidak Sesuai #' . $item['psych_item_id'] . ' tidak mendukung pembalikan skor pada pilihan Tidak Sesuai.';
                }
                if (strtoupper((string) $item['item_type']) === 'MOST_LEAST'
                    && (int) ($revision['reverse_scoring'] ?? 0) === 1) {
                    $errors[] = 'Butir Sesuai / Tidak Sesuai #' . $item['psych_item_id'] . ' tidak menggunakan pembalikan skor tingkat butir.';
                }
                if ($hasReverseRole && (string) $item['response_mode'] !== 'SINGLE_CHOICE') {
                    $errors[] = 'Peran skor Dibalik hanya didukung pada butir dengan cara menjawab Pilih Satu (#' . $item['psych_item_id'] . ').';
                }
                if ((int) ($revision['reverse_scoring'] ?? 0) === 1
                    && (string) $item['response_mode'] !== 'SINGLE_CHOICE') {
                    $errors[] = 'Pembalikan skor butir hanya didukung pada cara menjawab Pilih Satu (#' . $item['psych_item_id'] . ').';
                }
                $optionPoints = [];
                $optionDimensionRows = [];
                $dimensionScaleMaxima = [];
                $seenMatrixTuples = [];
                $validOptionIds = array_fill_keys(array_map(
                    static fn(array $option): int => (int) $option['id'], $optionRows
                ), true);
                foreach ($matrixRows as $matrixRow) {
                    $optionId = (int) $matrixRow['psych_option_id'];
                    $dimensionId = (int) ($matrixRow['psych_dimension_id'] ?? 0);
                    $role = (string) $matrixRow['response_role'];
                    if (!isset($validOptionIds[$optionId])) {
                        $errors[] = 'Matriks butir #' . $item['psych_item_id']
                            . ' menunjuk opsi yang bukan bagian dari revisi item.';
                    }
                    if (!in_array($role, ['SELECT', 'IGNORE', 'REVERSE'], true)) {
                        $errors[] = 'Matriks butir #' . $item['psych_item_id'] . ' memiliki response role tidak dikenal.';
                    }
                    $tuple = $optionId . ':' . $dimensionId;
                    if (isset($seenMatrixTuples[$tuple])) {
                        $errors[] = 'Matriks butir #' . $item['psych_item_id']
                            . ' memiliki aturan ganda untuk opsi dan dimensi yang sama.';
                    }
                    $seenMatrixTuples[$tuple] = true;
                    $optionDimensionRows[$optionId][$dimensionId] = [
                        'points' => (float) $matrixRow['points'], 'role' => $role,
                    ];
                    if ($role === 'SELECT') {
                        if ((string) $item['response_mode'] === 'MULTIPLE_CHOICE') {
                            $dimensionScaleMaxima[$dimensionId] = (float) ($dimensionScaleMaxima[$dimensionId] ?? 0)
                                + (float) $matrixRow['points'];
                        } else {
                            $dimensionScaleMaxima[$dimensionId] = max(
                                (float) ($dimensionScaleMaxima[$dimensionId] ?? 0),
                                (float) $matrixRow['points']
                            );
                        }
                    }
                }
                foreach ($optionRows as $option) {
                    $optionId = (int) $option['id'];
                    if (!isset($optionDimensionRows[$optionId])) {
                        $errors[] = 'Pilihan ' . $optionId . ' pada butir #' . $item['psych_item_id'] . ' belum memiliki aturan skor.';
                        continue;
                    }
                    foreach ($versionDimensionIds as $requiredDimensionId) {
                        if (!isset($optionDimensionRows[$optionId][$requiredDimensionId])) {
                            $errors[] = strtoupper((string) $item['item_type']) === 'MOST_LEAST'
                                ? 'Butir Sesuai / Tidak Sesuai #' . $item['psych_item_id']
                                    . ' harus memiliki aturan skor untuk setiap kombinasi pernyataan dan dimensi.'
                                : 'Matriks butir #' . $item['psych_item_id']
                                    . ' harus memiliki aturan untuk setiap kombinasi pilihan dan dimensi.';
                        }
                    }
                    $optionPoints[$optionId] = 0.0;
                    foreach ($optionDimensionRows[$optionId] as $dimensionId => $scoreRule) {
                        if ($scoreRule['role'] === 'IGNORE') continue;
                        $points = (float) $scoreRule['points'];
                        if ($scoreRule['role'] === 'REVERSE') {
                            $points = max(0.0, (float) ($dimensionScaleMaxima[$dimensionId] ?? 0) - $points);
                        }
                        $optionPoints[$optionId] = (float) ($optionPoints[$optionId] ?? 0) + $points;
                    }
                }
                $itemMapCount = $db->table('psych_version_item_dimension')
                    ->where('psych_version_item_id', (int) $item['id'])->countAllResults();
                if ($itemMapCount > 0) {
                    // Matrix scoring derives dimensions from psych_scoring_matrix;
                    // the separate item allocation map is only used by MANUAL/WRITTEN scoring.
                    $warnings[] = 'Pemetaan dimensi item #' . $item['psych_item_id']
                        . ' tidak digunakan pada model MATRIX; atur dimensi melalui matriks opsi.';
                }
                foreach ($optionRows as $option) {
                    if (!array_key_exists((int) $option['id'], $optionPoints)) {
                        $errors[] = 'Opsi ' . $option['id'] . ' pada item #' . $item['psych_item_id'] . ' belum memiliki aturan skor.';
                    }
                }
                $possibleScores = array_values($optionPoints);
                $responseMode = (string) ($item['response_mode'] ?? '');
                if (strtoupper((string) $item['item_type']) === 'MOST_LEAST') {
                    $maximumPossible = 2 * array_sum(array_values($dimensionScaleMaxima));
                } elseif (!$possibleScores) {
                    $maximumPossible = 0.0;
                } elseif ((int) ($revision['reverse_scoring'] ?? 0) === 1 && $responseMode === 'SINGLE_CHOICE') {
                    $scaleMaximum = array_sum($dimensionScaleMaxima);
                    $maximumPossible = max(0.0, $scaleMaximum - min($possibleScores));
                } else {
                    $maximumPossible = $responseMode === 'SINGLE_CHOICE'
                        ? max([0.0, ...$possibleScores])
                        : array_sum(array_map(static fn(float $score): float => max(0.0, $score), $possibleScores));
                }
                if (abs($maximumPossible - (float) $item['max_point']) > 0.0001) {
                    $errors[] = 'Skor Maksimum butir #' . $item['psych_item_id']
                        . ' harus sama dengan skor maksimum teoretis matriks (' . $maximumPossible . ').';
                }
                foreach ($versionDimensionIds as $dimensionId) {
                    $scaleMaximum = (float) ($dimensionScaleMaxima[$dimensionId] ?? 0);
                    if (strtoupper((string) $item['item_type']) === 'MOST_LEAST') {
                        $dimensionMaximum = 2 * $scaleMaximum;
                    } elseif ((string) $item['response_mode'] === 'MULTIPLE_CHOICE') {
                        // Every selectable option may be selected; REVERSE roles are
                        // already rejected for MULTIPLE_CHOICE by the preflight above.
                        $dimensionMaximum = $scaleMaximum;
                    } else {
                        // SINGLE_CHOICE dimension maximum is the largest reachable
                        // per-option contribution after option-level/item-level reversal.
                        $dimensionMaximum = 0.0;
                        foreach ($optionRows as $option) {
                            $optionId = (int) $option['id'];
                            $rule = $optionDimensionRows[$optionId][$dimensionId] ?? null;
                            if ($rule === null || $rule['role'] === 'IGNORE') {
                                $points = 0.0;
                            } elseif ($rule['role'] === 'REVERSE') {
                                $points = max(0.0, $scaleMaximum - (float) $rule['points']);
                            } else {
                                $points = (float) $rule['points'];
                            }
                            if ((int) ($revision['reverse_scoring'] ?? 0) === 1) {
                                $points = max(0.0, $scaleMaximum - $points);
                            }
                            $dimensionMaximum = max($dimensionMaximum, $points);
                        }
                    }
                    $scope = 'dimension:' . (int) $dimensionId;
                    if (array_key_exists($scope, $theoreticalScoreMaxima)) {
                        $theoreticalScoreMaxima[$scope] += $dimensionMaximum;
                    }
                }
            }
        }
        $normRows = $db->table('psych_version_norm')
            ->where('psych_instrument_version_id', $versionId)
            ->get()->getResultArray();
        $normValidation = $this->validateNormRangeRows(
            $normRows, $versionDimensionIds, $theoreticalScoreMaxima
        );
        array_push($errors, ...$normValidation['errors']);
        array_push($warnings, ...$normValidation['warnings']);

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

    /**
     * Normalize option identifiers consistently before validating or persisting scoring rows.
     * Manual authors may type lowercase keys, while Word parsing emits uppercase keys.
     */
    private function normalizeOptionKeys($options, $scoreMap): array
    {
        if (!is_array($options) || !is_array($scoreMap)) return [$options, $scoreMap];

        foreach ($options as &$option) {
            if (is_array($option) && isset($option['option_key']) && is_scalar($option['option_key'])) {
                $option['option_key'] = strtoupper(trim((string) $option['option_key']));
            }
        }
        unset($option);

        foreach ($scoreMap as &$score) {
            if (is_array($score) && isset($score['option_key']) && is_scalar($score['option_key'])) {
                $score['option_key'] = strtoupper(trim((string) $score['option_key']));
            }
        }
        unset($score);

        return [$options, $scoreMap];
    }

    /**
     * Validate the scoring payload before either Manual Editor write path persists it.
     * This mirrors the immutable version preflight and PsychologyScoringService contract.
     */
    private function scoringMatrixPayloadError(
        $db,
        int $versionId,
        array $version,
        array $section,
        string $itemType,
        bool $reverse,
        array $options,
        array $scoreMap,
        array $dimensionMap,
        float $maxPoint
    ): ?string {
        $model = strtoupper((string) ($version['scoring_model'] ?? ''));
        if ($model === 'MANUAL') {
            if ($scoreMap) return 'Model penskoran Manual tidak menggunakan matriks skor pilihan.';
            return null;
        }
        if ($model !== 'MATRIX' || $section['section_type'] !== 'OBJECTIVE') {
            return 'Kombinasi model penskoran dan bagian instrumen tidak didukung.';
        }
        if ($dimensionMap) {
            return 'Model Matriks mengambil dimensi dari tabel skor pilihan, bukan alokasi dimensi terpisah.';
        }
        if (!$options) return 'Matriks skor memerlukan pilihan respons.';
        if ($itemType === 'MOST_LEAST' && $reverse) {
            return 'Butir Sesuai / Tidak Sesuai tidak mendukung pembalikan skor.';
        }
        if ($reverse && $section['response_mode'] !== 'SINGLE_CHOICE') {
            return 'Pembalikan skor butir hanya didukung pada cara menjawab Pilih Satu.';
        }

        $dimensionRows = $db->table('psych_version_dimension')
            ->select('psych_dimension_id')
            ->where('psych_instrument_version_id', $versionId)->get()->getResultArray();
        $dimensionIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) $row['psych_dimension_id'], $dimensionRows
        )));
        if (!$dimensionIds) return 'Model Matriks memerlukan minimal satu dimensi.';
        $optionKeys = [];
        foreach ($options as $option) {
            if (!is_array($option)) return 'Format pilihan respons tidak valid.';
            $key = trim($this->scalar($option['option_key'] ?? ''));
            if ($key === '' || isset($optionKeys[$key])) return 'Kode pilihan respons wajib unik.';
            $optionKeys[$key] = true;
        }

        $matrix = [];
        $dimensionScaleMaxima = [];
        $hasReverseRole = false;
        foreach ($scoreMap as $row) {
            if (!is_array($row)) return 'Format baris matriks skor tidak valid.';
            $key = trim($this->scalar($row['option_key'] ?? ''));
            $dimensionId = $this->positive($row['dimension_id'] ?? null);
            $points = $row['points'] ?? null;
            $role = strtoupper(trim($this->scalar($row['response_role'] ?? 'SELECT')));
            if (!isset($optionKeys[$key]) || !in_array($dimensionId, $dimensionIds, true)
                || !is_numeric($points) || !is_finite((float) $points) || (float) $points < 0
                || !in_array($role, ['SELECT', 'REVERSE', 'IGNORE'], true)) {
                return 'Matriks memuat pilihan, dimensi, peran, atau nilai skor yang tidak valid.';
            }
            if ($itemType === 'MOST_LEAST' && $role === 'REVERSE') {
                return 'Butir Sesuai / Tidak Sesuai hanya menggunakan peran skor Pilih atau Abaikan.';
            }
            if ($role === 'REVERSE') $hasReverseRole = true;
            $tuple = $key . ':' . $dimensionId;
            if (isset($matrix[$tuple])) return 'Matriks memiliki aturan ganda untuk pilihan dan dimensi yang sama.';
            $matrix[$tuple] = ['points' => (float) $points, 'role' => $role];
            if ($role === 'SELECT') {
                $dimensionScaleMaxima[$dimensionId] = max(
                    (float) ($dimensionScaleMaxima[$dimensionId] ?? 0), (float) $points
                );
            }
        }
        if ($reverse && $hasReverseRole) {
            return 'Pembalikan skor tingkat butir dan tingkat pilihan tidak boleh digunakan bersamaan.';
        }
        if ($hasReverseRole && $section['response_mode'] !== 'SINGLE_CHOICE') {
            return 'Peran skor Dibalik hanya didukung pada cara menjawab Pilih Satu.';
        }

        $optionScores = [];
        foreach (array_keys($optionKeys) as $key) {
            $optionScores[$key] = 0.0;
            foreach ($dimensionIds as $dimensionId) {
                $tuple = $key . ':' . $dimensionId;
                if (!isset($matrix[$tuple])) {
                    return 'Matriks harus lengkap untuk setiap kombinasi pilihan respons dan dimensi.';
                }
                $rule = $matrix[$tuple];
                if ($rule['role'] === 'IGNORE') continue;
                $points = (float) $rule['points'];
                if ($rule['role'] === 'REVERSE') {
                    $points = max(0.0, (float) ($dimensionScaleMaxima[$dimensionId] ?? 0) - $points);
                }
                $optionScores[$key] += $points;
            }
        }

        if ($itemType === 'MOST_LEAST') {
            $theoreticalMaximum = 2 * array_sum(array_values($dimensionScaleMaxima));
        } elseif ($section['response_mode'] === 'SINGLE_CHOICE') {
            $possible = array_values($optionScores);
            $theoreticalMaximum = $reverse
                ? max(0.0, array_sum($dimensionScaleMaxima) - min($possible))
                : max([0.0, ...$possible]);
        } else {
            $theoreticalMaximum = array_sum(array_map(
                static fn(float $score): float => max(0.0, $score), array_values($optionScores)
            ));
        }
        if (abs($theoreticalMaximum - $maxPoint) > 0.0001) {
            return 'Skor Maksimum harus sama dengan skor maksimum teoretis matriks (' . $theoreticalMaximum . ').';
        }
        return null;
    }

    /**
     * Shared item/section contract used by Manual Editor and Word-import commit.
     * Detailed scoring matrix rules remain enforced by the version preflight.
     */
    private function itemSectionContractError(array $section, string $itemType, string $scoringModel, array $dimensionMap): ?string
    {
        $allowedTypes = ['SINGLE_CHOICE', 'MULTIPLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST', 'TEXT'];
        if (!in_array($itemType, $allowedTypes, true)) {
            return 'Jenis butir tidak termasuk kontrak Tes Psikologi V1.';
        }
        if ($section['section_type'] === 'WRITTEN') {
            if ($itemType !== 'TEXT') return 'Bagian Isian / Uraian hanya menerima jenis butir Isian.';
            if ($scoringModel === 'MANUAL' && !$dimensionMap) {
                return 'Butir Isian pada model penskoran Manual wajib dialokasikan ke dimensi.';
            }
            if ($scoringModel === 'MATRIX') {
                return 'Bagian Isian / Uraian harus menggunakan model penskoran Manual.';
            }
            return null;
        }
        if ($section['section_type'] !== 'OBJECTIVE') {
            return 'Jenis bagian instrumen tidak dikenali.';
        }
        if ($itemType === 'TEXT') return 'Jenis butir Isian hanya dapat digunakan pada Bagian Isian / Uraian.';
        if ($itemType === 'MOST_LEAST' && ($scoringModel !== 'MATRIX' || $section['response_mode'] !== 'SINGLE_CHOICE')) {
            return 'Butir Sesuai / Tidak Sesuai memerlukan model Matriks dan cara menjawab Pilih Satu.';
        }
        if (in_array($itemType, ['LIKERT', 'SELECT_ONE', 'FORCED_CHOICE', 'MOST_LEAST', 'SINGLE_CHOICE'], true)
            && $section['response_mode'] !== 'SINGLE_CHOICE') {
            return 'Jenis butir ini harus berada pada Bagian dengan cara menjawab Pilih Satu.';
        }
        if ($itemType === 'MULTIPLE_CHOICE' && $section['response_mode'] !== 'MULTIPLE_CHOICE') {
            return 'Butir Pilih Lebih dari Satu harus berada pada Bagian dengan cara menjawab Pilih Lebih dari Satu.';
        }
        return null;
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

    private function positive(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return is_int($id) ? $id : 0;
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Validate persisted norm ranges, including legacy rows bypassing saveNorm().
     * Bounds are inclusive: touching endpoints overlap and are rejected.
     *
     * @return array{errors: array<int, string>, warnings: array<int, string>}
     */
    private function validateNormRangeRows(
        array $normRows, array $versionDimensionIds, array $theoreticalScoreMaxima = []
    ): array
    {
        $errors = [];
        $warnings = [];
        $allowedDimensions = array_fill_keys(array_map('intval', $versionDimensionIds), true);
        $groups = [];

        foreach ($normRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $group = trim((string) ($row['norm_group'] ?? ''));
            $dimensionValue = $row['psych_dimension_id'] ?? null;
            $dimensionId = $dimensionValue === null ? 0 : (int) $dimensionValue;
            $minValue = $row['min_score'] ?? null;
            $maxValue = $row['max_score'] ?? null;
            $order = filter_var($row['sort_order'] ?? null, FILTER_VALIDATE_INT);
            $category = trim((string) ($row['category'] ?? ''));
            $interpretation = (string) ($row['interpretation'] ?? '');

            if ($group === '' || strtoupper($group) !== $group || !$this->isValidNormGroup($group)) {
                $errors[] = 'Norma #' . $id . ' wajib memiliki kunci populasi eksplisit dengan format baku.';
            }
            if (($dimensionValue !== null && (!is_numeric($dimensionValue) || $dimensionId < 1))
                || ($dimensionId > 0 && !isset($allowedDimensions[$dimensionId]))) {
                $errors[] = 'Norma #' . $id . ' menunjuk dimensi yang tidak termasuk versi instrumen.';
            }
            if ($category === '' || mb_strlen($category) > 100 || mb_strlen($interpretation) > 2000) {
                $errors[] = 'Norma #' . $id . ' memiliki kategori atau interpretasi tidak valid.';
            }
            if (!is_int($order) || $order < 0) {
                $errors[] = 'Norma #' . $id . ' memiliki urutan tidak valid.';
            }

            $validMin = $minValue === null || (is_numeric($minValue) && is_finite((float) $minValue));
            $validMax = $maxValue === null || (is_numeric($maxValue) && is_finite((float) $maxValue));
            if (!$validMin || !$validMax) {
                $errors[] = 'Rentang norma #' . $id . ' memiliki batas angka tidak valid.';
                continue;
            }

            $min = $minValue === null ? -INF : (float) $minValue;
            $max = $maxValue === null ? INF : (float) $maxValue;
            if ($min > $max) {
                $errors[] = 'Rentang norma #' . $id . ' memiliki batas minimum melebihi maksimum.';
                continue;
            }

            if ($theoreticalScoreMaxima !== []) {
                $scoreScope = $dimensionId > 0 ? 'dimension:' . $dimensionId : 'total';
                if (!array_key_exists($scoreScope, $theoreticalScoreMaxima)) {
                    $errors[] = 'Norma #' . $id . ' tidak memiliki batas skor teoretis yang dapat diverifikasi.';
                } else {
                    $scoreMaximum = (float) $theoreticalScoreMaxima[$scoreScope];
                    if (($minValue !== null && (float) $minValue < -0.0001)
                        || ($maxValue !== null && (float) $maxValue < -0.0001)
                        || ($minValue !== null && $min > $scoreMaximum + 0.0001)
                        || ($maxValue !== null && $max > $scoreMaximum + 0.0001)) {
                        $errors[] = 'Rentang norma #' . $id . ' berada di luar batas skor teoretis 0–'
                            . rtrim(rtrim(number_format($scoreMaximum, 4, '.', ''), '0'), '.') . '.';
                    }
                }
            }

            $scope = $group . '|' . $dimensionId;
            $groups[$scope][] = ['id' => $id, 'min' => $min, 'max' => $max];
        }

        foreach ($groups as $ranges) {
            usort($ranges, static fn(array $left, array $right): int =>
                ($left['min'] <=> $right['min']) ?: ($left['max'] <=> $right['max']) ?: ($left['id'] <=> $right['id'])
            );
            $previous = null;
            foreach ($ranges as $range) {
                if ($previous !== null) {
                    if ($range['min'] <= $previous['max']) {
                        $errors[] = 'Rentang norma #' . $range['id'] . ' bertumpang tindih dengan norma #'
                            . $previous['id'] . ' pada kelompok populasi/dimensi yang sama.';
                    } elseif (is_finite($previous['max']) && is_finite($range['min'])) {
                        $warnings[] = 'Ada celah rentang norma antara norma #' . $previous['id']
                            . ' dan #' . $range['id'] . ' pada kelompok populasi/dimensi yang sama.';
                    }
                }
                if ($previous === null || $range['max'] > $previous['max']) $previous = $range;
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    private function isValidNormGroup(string $group): bool
    {
        return $group === '' || preg_match('/^[A-Z0-9][A-Z0-9._-]{0,63}$/D', $group) === 1;
    }

    private function error(int $status, string $code, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'code' => $code, 'message' => $message];
    }
}
