<?php

namespace App\Services;

use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use Throwable;
use ZipArchive;

class PsychologyImportService
{
    private const HEADERS = [
        'section_key', 'stable_key', 'item_type', 'sequence_no', 'max_point',
        'content_html', 'options_json', 'score_map_json', 'dimension_map_json',
    ];
    private const WORD_HEADERS = [
        'kode bagian', 'kode butir', 'format butir', 'urutan', 'skor maksimum',
        'pernyataan / pertanyaan', 'pilihan respons', 'matriks skor per dimensi',
        'alokasi dimensi', 'pembalikan skor',
    ];
    private const MAX_FILE = 5 * 1024 * 1024;
    private const MAX_ROWS = 200;
    private const MAX_UNCOMPRESSED = 30 * 1024 * 1024;
    private const MAX_EMBEDDED_IMAGES = 20;
    private const MAX_EMBEDDED_BYTES = 10 * 1024 * 1024;
    private array $importedMediaIds = [];
    private int $importedMediaBytes = 0;
    private int $currentActorId = 0;

    public function upload(int $versionId, ?UploadedFile $file, array $actor): array
    {
        $db = Database::connect();
        $version = $db->table('psych_instrument_version')->where('id', $versionId)->get()->getRowArray();
        if ($version === null) return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
        if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null)
            return $this->error(423, 'VERSION_LOCKED', 'Impor hanya tersedia untuk versi DRAFT yang belum terkunci.');

        $name = $file?->getClientName() ?? '';
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($file === null || !$file->isValid() || $extension !== 'docx'
            || $file->getSize() < 100 || $file->getSize() > self::MAX_FILE) {
            return $this->error(422, 'VALIDATION_FAILED', 'Pilih file Template Word (.docx) yang valid dengan ukuran maksimal 5 MB.');
        }

        $this->importedMediaIds = [];
        $this->importedMediaBytes = 0;
        $this->currentActorId = (int) ($actor['user_id'] ?? 0);
        try {
            $rows = $this->parseOffice($file->getTempName(), $extension);
        } catch (Throwable $e) {
            $this->discardImportedMedia();
            return $this->error(422, 'IMPORT_INVALID', $e->getMessage());
        }
        if (!$rows || count($rows) > self::MAX_ROWS) {
            $this->discardImportedMedia();
            return $this->error(422, 'IMPORT_INVALID', 'File harus berisi 1–200 baris item.');
        }

        $db->transBegin();
        try {
            // Recheck and lock the version after parsing: it may have been locked
            // while the DOCX was being inspected and its images were imported.
            $lockedVersion = $db->query(
                'SELECT id, status, locked_at FROM psych_instrument_version WHERE id = ? FOR UPDATE',
                [$versionId]
            )->getRowArray();
            if ($lockedVersion === null || $lockedVersion['status'] !== 'DRAFT' || $lockedVersion['locked_at'] !== null) {
                throw new RuntimeException('Versi tidak lagi dapat menerima impor.');
            }
            $db->table('psych_import_jobs')->insert([
                'psych_instrument_version_id' => $versionId,
                'original_filename' => mb_substr(basename($name), 0, 255),
                'file_format' => $extension, 'status' => 'STAGED',
                'total_rows' => count($rows),
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ]);
            $jobId = (int) $db->insertID();
            foreach ($rows as $index => $row) {
                $db->table('psych_import_staging_items')->insert([
                    'psych_import_job_id' => $jobId,
                    'row_no' => (int) ($row['row_no'] ?? ($index + 2)),
                    'payload_json' => json_encode($row['payload'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'validation_status' => 'PENDING',
                ]);
            }
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Penyimpanan staging impor gagal.');
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'UPLOAD_PSYCHOLOGY_IMPORT', 'MASTER_UJIAN', 'Mengunggah impor instrumen Psikologi #' . $jobId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_import_jobs', $jobId, null, ['version_id' => $versionId, 'rows' => count($rows), 'format' => $extension]);
            return $this->validate($versionId, $jobId, $actor);
        } catch (Throwable $e) {
            $db->transRollback();
            $this->discardImportedMedia();
            if (str_contains($e->getMessage(), 'Versi tidak lagi dapat menerima impor.')) {
                return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat menerima impor.');
            }
            log_message('error', 'Psychology import staging failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Staging impor tidak dapat dibuat.');
        }
    }

    public function jobs(int $versionId): array
    {
        $db = Database::connect();
        $items = $db->table('psych_import_jobs')
            ->select('id, original_filename, file_format, status, total_rows, valid_rows, invalid_rows, created_at, committed_at')
            ->where('psych_instrument_version_id', $versionId)->orderBy('id', 'DESC')->limit(20)->get()->getResultArray();
        return ['ok' => true, 'status' => 200, 'data' => ['items' => $items]];
    }

    public function job(int $versionId, int $jobId): array
    {
        $db = Database::connect();
        $job = $this->findJob($db, $versionId, $jobId);
        if ($job === null) return $this->error(404, 'NOT_FOUND', 'Job impor tidak ditemukan.');
        $rows = $db->table('psych_import_staging_items')
            ->where('psych_import_job_id', $jobId)->orderBy('row_no')->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['payload'] = json_decode((string) $row['payload_json'], true) ?: [];
            $row['errors'] = json_decode((string) ($row['errors_json'] ?? ''), true) ?: [];
            unset($row['payload_json'], $row['errors_json']);
        }
        unset($row);
        return ['ok' => true, 'status' => 200, 'data' => ['job' => $job, 'items' => $rows]];
    }

    public function validate(int $versionId, int $jobId, array $actor = []): array
    {
        $db = Database::connect();
        $job = $this->findJob($db, $versionId, $jobId);
        if ($job === null) return $this->error(404, 'NOT_FOUND', 'Job impor tidak ditemukan.');
        if ($job['status'] === 'COMMITTED') return $this->job($versionId, $jobId);
        $version = $db->table('psych_instrument_version')->where('id', $versionId)->get()->getRowArray();
        if ($version === null || $version['status'] !== 'DRAFT' || $version['locked_at'] !== null)
            return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat menerima impor.');

        $sections = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)->get()->getResultArray();
        $sectionMap = [];
        foreach ($sections as $section) $sectionMap[$section['section_key']] = $section;
        $dimensionRows = $db->table('psych_version_dimension AS pvd')
            ->select('pvd.psych_dimension_id, pd.code')
            ->join('psych_dimension AS pd', 'pd.id = pvd.psych_dimension_id')
            ->where('pvd.psych_instrument_version_id', $versionId)->get()->getResultArray();
        $dimensions = [];
        $dimensionCodeMap = [];
        foreach ($dimensionRows as $dimensionRow) {
            $dimensionId = (int) $dimensionRow['psych_dimension_id'];
            $dimensions[] = $dimensionId;
            $dimensionCodeMap[mb_strtoupper((string) $dimensionRow['code'], 'UTF-8')] = $dimensionId;
        }

        $rows = $db->table('psych_import_staging_items')->where('psych_import_job_id', $jobId)
            ->orderBy('row_no')->get()->getResultArray();
        $seenKeys = []; $seenSequences = []; $valid = 0; $invalid = 0;
        $db->transBegin();
        try {
            foreach ($rows as $row) {
                if ($row['excluded_at'] !== null) {
                    $db->table('psych_import_staging_items')->where('id', (int) $row['id'])
                        ->update(['validation_status' => 'EXCLUDED', 'errors_json' => null]);
                    continue;
                }
                $payload = json_decode((string) $row['payload_json'], true);
                $errors = [];
                if (!is_array($payload)) $errors[] = 'Payload baris bukan object yang valid.';
                else {
                    $sectionKey = trim((string) ($payload['section_key'] ?? ''));
                    $stableKey = trim((string) ($payload['stable_key'] ?? ''));
                    $sequence = filter_var($payload['sequence_no'] ?? null, FILTER_VALIDATE_INT);
                    $itemType = strtoupper(trim((string) ($payload['item_type'] ?? '')));
                    $section = $sectionMap[$sectionKey] ?? null;
                    if ($section === null) $errors[] = 'Kode Bagian tidak ditemukan pada versi instrumen yang dipilih.';
                    if (!preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $stableKey)) $errors[] = 'Kode Butir tidak valid.';
                    $stableKeyKey = mb_strtolower($stableKey, 'UTF-8');
                    if ($stableKey !== '' && isset($seenKeys[$stableKeyKey])) $errors[] = 'Kode Butir tercatat lebih dari satu kali dalam file.';
                    if ($stableKey !== '') $seenKeys[$stableKeyKey] = true;
                    if ($sequence === false || $sequence < 1) $errors[] = 'Urutan Butir harus berupa bilangan bulat positif.';
                    elseif (isset($seenSequences[$sequence])) $errors[] = 'Urutan Butir tidak boleh sama dalam satu file.';
                    else $seenSequences[$sequence] = true;
                    if (!is_numeric($payload['max_point'] ?? null)
                        || !is_finite((float) $payload['max_point']) || (float) $payload['max_point'] < 0)
                        $errors[] = 'Skor Maksimum harus berupa angka nol atau lebih dan bernilai hingga.';
                    if (trim((string) ($payload['content_html'] ?? '')) === '') $errors[] = 'Konten item wajib diisi.';
                    if (!in_array($itemType, ['SINGLE_CHOICE', 'MULTIPLE_CHOICE', 'TEXT', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST'], true))
                        $errors[] = 'Format Butir tidak didukung.';
                    $options = $payload['options'] ?? [];
                    $scoreMap = $payload['score_map'] ?? [];
                    $dimensionMap = $payload['dimension_map'] ?? [];
                    if (!is_array($options) || !is_array($scoreMap) || !is_array($dimensionMap)) {
                        $errors[] = 'Pilihan respons, matriks skor, dan alokasi dimensi harus berupa daftar yang valid.';
                    } else {
                        foreach ($scoreMap as &$scoreRule) {
                            if (is_array($scoreRule) && !isset($scoreRule['dimension_id']) && isset($scoreRule['dimension_code'])) {
                                $code = mb_strtoupper(trim((string) $scoreRule['dimension_code']), 'UTF-8');
                                $scoreRule['dimension_id'] = $dimensionCodeMap[$code] ?? 0;
                                unset($scoreRule['dimension_code']);
                            }
                        }
                        unset($scoreRule);
                        foreach ($dimensionMap as &$dimensionRule) {
                            if (is_array($dimensionRule) && !isset($dimensionRule['dimension_id']) && isset($dimensionRule['dimension_code'])) {
                                $code = mb_strtoupper(trim((string) $dimensionRule['dimension_code']), 'UTF-8');
                                $dimensionRule['dimension_id'] = $dimensionCodeMap[$code] ?? 0;
                                unset($dimensionRule['dimension_code']);
                            }
                        }
                        unset($dimensionRule);
                        $payload['score_map'] = $scoreMap;
                        $payload['dimension_map'] = $dimensionMap;
                    }
                    if ($section !== null) {
                        if ($section['section_type'] === 'OBJECTIVE') {
                            if (!in_array((string) $section['response_mode'], ['SINGLE_CHOICE', 'MULTIPLE_CHOICE'], true)) {
                                $errors[] = 'Cara menjawab pada Bagian Pilihan Respons tidak valid.';
                            }
                            if ((string) $section['response_mode'] === 'MULTIPLE_CHOICE'
                                && $itemType !== 'MULTIPLE_CHOICE') {
                                $errors[] = 'Bagian Pilih Lebih dari Satu hanya menerima format tersebut.';
                            }
                            if ((string) $section['response_mode'] === 'SINGLE_CHOICE'
                                && !in_array($itemType, ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST'], true)) {
                                $errors[] = 'Bagian Pilih Satu hanya menerima format butir pilihan tunggal yang didukung.';
                            }
                            if (in_array($itemType, ['LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST'], true)
                                && (string) $section['response_mode'] !== 'SINGLE_CHOICE') {
                                $errors[] = 'Format Butir ' . $itemType . ' harus berada pada Bagian dengan cara menjawab Pilih Satu.';
                            }
                            $itemReverse = (int) ($payload['reverse_scoring'] ?? 0) === 1;
                            if ($itemReverse && (string) $section['response_mode'] !== 'SINGLE_CHOICE') {
                                $errors[] = 'Pembalikan skor butir hanya didukung pada cara menjawab Pilih Satu.';
                            }
                            if ($itemType === 'MOST_LEAST' && $itemReverse) {
                                $errors[] = 'Format Sesuai / Tidak Sesuai tidak menggunakan pembalikan skor tingkat butir.';
                            }
                            if (!$options) $errors[] = 'Bagian Pilihan Respons memerlukan pilihan jawaban.';
                            if ($itemType === 'MOST_LEAST' && count($options) < 2) $errors[] = 'Format Sesuai / Tidak Sesuai memerlukan sedikitnya dua pernyataan.';
                            if ($itemType === 'TEXT') $errors[] = 'Format Isian tidak sesuai untuk Bagian Pilihan Respons.';
                            $optionKeys = [];
                            foreach ($options as $option) {
                                $key = is_array($option) ? trim((string) ($option['option_key'] ?? '')) : '';
                                $text = is_array($option) ? trim((string) ($option['content_html'] ?? '')) : '';
                                $keyNormalized = mb_strtolower($key, 'UTF-8');
                                if ($key === '' || $text === '' || isset($optionKeys[$keyNormalized])) $errors[] = 'Opsi harus memiliki key unik dan konten.';
                                $optionKeys[$keyNormalized] = true;
                            }
                            if ($itemType === 'MOST_LEAST' && (string) $version['scoring_model'] !== 'MATRIX') {
                                $errors[] = 'Format Sesuai / Tidak Sesuai memerlukan model penskoran MATRIX.';
                            }
                            if ((string) $version['scoring_model'] === 'MATRIX') {
                                if (!$scoreMap || !$dimensions) $errors[] = 'Model MATRIX memerlukan matriks skor dan dimensi.';
                                $matrixTuples = []; $matrixRules = []; $dimensionScaleMaxima = [];
                                $hasReverseRole = false;
                                foreach ($scoreMap as $score) {
                                    $scoreKey = is_array($score) ? mb_strtolower((string) ($score['option_key'] ?? ''), 'UTF-8') : '';
                                    $dimensionId = (int) ($score['dimension_id'] ?? 0);
                                    $role = strtoupper((string) ($score['response_role'] ?? 'SELECT'));
                                    $points = is_array($score) && is_numeric($score['points'] ?? null)
                                        ? (float) $score['points'] : -1.0;
                                    if (!is_array($score) || !isset($optionKeys[$scoreKey])
                                        || !in_array($dimensionId, $dimensions, true)
                                        || !is_finite($points) || $points < 0
                                        || !in_array($role, ['SELECT', 'IGNORE', 'REVERSE'], true)
                                        || ($itemType === 'MOST_LEAST' && !in_array($role, ['SELECT', 'IGNORE'], true))
                                        || ($role === 'REVERSE' && (string) $section['response_mode'] !== 'SINGLE_CHOICE')) {
                                        $errors[] = 'Baris scoring matrix tidak valid atau dimensinya di luar versi.';
                                        break;
                                    }
                                    $tuple = $scoreKey . ':' . $dimensionId;
                                    if (isset($matrixTuples[$tuple])) $errors[] = 'Matriks memiliki pasangan opsi/dimensi duplikat.';
                                    $matrixTuples[$tuple] = true;
                                    $matrixRules[$scoreKey][$dimensionId] = ['points' => $points, 'role' => $role];
                                    if ($role === 'REVERSE') $hasReverseRole = true;
                                    if ($role === 'SELECT') {
                                        $dimensionScaleMaxima[$dimensionId] = max(
                                            (float) ($dimensionScaleMaxima[$dimensionId] ?? 0),
                                            $points
                                        );
                                    }
                                }
                                if ($itemReverse && $hasReverseRole) {
                                    $errors[] = 'Pembalikan skor tingkat butir dan tingkat pilihan tidak boleh digunakan bersamaan.';
                                }
                                $optionTotals = [];
                                foreach (array_keys($optionKeys) as $optionKey) {
                                    $optionTotals[$optionKey] = 0.0;
                                    foreach ($dimensions as $dimensionId) {
                                        $rule = $matrixRules[$optionKey][$dimensionId] ?? null;
                                        if ($rule === null || $rule['role'] === 'IGNORE') continue;
                                        $points = (float) $rule['points'];
                                        if ($rule['role'] === 'REVERSE') {
                                            $points = max(0.0, (float) ($dimensionScaleMaxima[$dimensionId] ?? 0) - $points);
                                        }
                                        $optionTotals[$optionKey] = (float) ($optionTotals[$optionKey] ?? 0) + $points;
                                    }
                                }
                                // MATRIX V1 is a complete option × dimension grid for every objective item.
                                foreach (array_keys($optionKeys) as $key) foreach ($dimensions as $dimensionId) {
                                    if (!isset($matrixTuples[$key . ':' . $dimensionId])) {
                                        $errors[] = $itemType === 'MOST_LEAST'
                                            ? 'Butir Sesuai / Tidak Sesuai harus memiliki aturan skor untuk setiap kombinasi pernyataan dan dimensi.'
                                            : 'Matriks harus memiliki aturan untuk setiap kombinasi pilihan dan dimensi.';
                                    }
                                }
                                if (!$optionTotals) {
                                    // Keep invalid empty-option rows in REVIEW without evaluating min([]).
                                    $maximum = 0.0;
                                } elseif ($itemType === 'MOST_LEAST') {
                                    if ((string) $version['scoring_model'] !== 'MATRIX') {
                                        $errors[] = 'Format Sesuai / Tidak Sesuai hanya didukung pada model penskoran Matriks.';
                                    }
                                    $dimensionMaxima = [];
                                    foreach ($matrixRules as $rulesByDimension) {
                                        foreach ($rulesByDimension as $dimensionId => $rule) {
                                            if ($rule['role'] !== 'SELECT') continue;
                                            $dimensionMaxima[$dimensionId] = max(
                                                (float) ($dimensionMaxima[$dimensionId] ?? 0),
                                                (float) $rule['points']
                                            );
                                        }
                                    }
                                    $maximum = 2 * array_sum(array_values($dimensionMaxima));
                                } elseif ($section['response_mode'] === 'SINGLE_CHOICE' && $itemReverse) {
                                    $maximum = max(0.0, array_sum($dimensionScaleMaxima) - min(array_values($optionTotals)));
                                } else {
                                    $maximum = $section['response_mode'] === 'SINGLE_CHOICE'
                                        ? max([0.0, ...array_values($optionTotals)])
                                        : array_sum(array_map(static fn($value) => max(0.0, $value), array_values($optionTotals)));
                                }
                                if (is_numeric($payload['max_point'] ?? null)
                                    && abs($maximum - (float) $payload['max_point']) > 0.0001)
                                    $errors[] = 'Skor Maksimum harus sama dengan skor maksimum teoretis matriks (' . $maximum . ').';
                            } elseif ($scoreMap) {
                                $errors[] = 'Model MANUAL tidak menerima matriks skor otomatis.';
                            }
                        } elseif ($section['section_type'] === 'WRITTEN') {
                            if ($itemType !== 'TEXT' || (string) $section['response_mode'] !== 'TEXT')
                                $errors[] = 'Bagian Isian / Uraian hanya menerima format Isian dengan cara menjawab Isian Teks.';
                            if ($options || $scoreMap) $errors[] = 'Bagian Isian / Uraian tidak menggunakan pilihan respons atau matriks skor objektif.';
                        } else $errors[] = 'Jenis section tidak didukung untuk import.';
                    }
                    $dimensionSum = 0.0; $dimensionSeen = [];
                    foreach ($dimensionMap as $mapping) {
                        $dimensionId = is_array($mapping) ? (int) ($mapping['dimension_id'] ?? 0) : 0;
                        if (!is_array($mapping) || !in_array($dimensionId, $dimensions, true)
                            || !is_numeric($mapping['weight_percent'] ?? null)
                            || !is_finite((float) ($mapping['weight_percent'] ?? NAN))
                            || (float) $mapping['weight_percent'] < 0
                            || isset($dimensionSeen[$dimensionId])) {
                            $errors[] = 'Alokasi dimensi tidak valid atau duplikat untuk versi ini.'; break;
                        }
                        $dimensionSeen[$dimensionId] = true;
                        $dimensionSum += (float) $mapping['weight_percent'];
                    }
                    if ($dimensionMap && abs($dimensionSum - 100.0) > 0.001)
                        $errors[] = 'Total bobot alokasi dimensi harus tepat 100%.';
                    if ($dimensionMap && count($dimensionMap) !== count($dimensionSeen))
                        $errors[] = 'Setiap alokasi dimensi harus menunjuk tepat satu dimensi yang terdaftar.';
                    if ($itemType === 'TEXT' && (string) $version['scoring_model'] === 'MANUAL' && !$dimensionMap)
                        $errors[] = 'Butir Isian pada model MANUAL wajib memiliki alokasi dimensi.';
                    $existing = $db->table('psych_item')->where('psych_instrument_id', (int) $version['psych_instrument_id'])
                        ->where('stable_key', $stableKey)->countAllResults();
                    if ($existing > 0) $errors[] = 'Kode Butir sudah digunakan pada instrumen ini.';
                    $existingSequence = $db->table('psych_version_item')->where('psych_instrument_version_id', $versionId)
                        ->where('sequence_no', (int) $sequence)->countAllResults();
                    if ($existingSequence > 0) $errors[] = 'Urutan Butir sudah digunakan pada versi ini.';
                }
                $status = $errors ? 'INVALID' : 'VALID';
                $errors ? $invalid++ : $valid++;
                $db->table('psych_import_staging_items')->where('id', (int) $row['id'])->update([
                    'validation_status' => $status,
                    'errors_json' => $errors ? json_encode(array_values(array_unique($errors)), JSON_UNESCAPED_UNICODE) : null,
                    'payload_json' => is_array($payload)
                        ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                        : $row['payload_json'],
                ]);
            }
            $db->table('psych_import_jobs')->where('id', $jobId)->update([
                'status' => $invalid > 0 ? 'REVIEW' : 'VALIDATED',
                'valid_rows' => $valid, 'invalid_rows' => $invalid,
            ]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Validasi staging gagal.');
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Psychology import validation failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Validasi impor gagal diproses.');
        }
        if ($actor) (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'VALIDATE_PSYCHOLOGY_IMPORT', 'MASTER_UJIAN', 'Memvalidasi job impor Psikologi #' . $jobId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'psych_import_jobs', $jobId, null, ['valid' => $valid, 'invalid' => $invalid]);
        return $this->job($versionId, $jobId);
    }

    public function exclude(int $versionId, int $jobId, int $itemId, bool $exclude, array $actor): array
    {
        $db = Database::connect();
        $job = $this->findJob($db, $versionId, $jobId);
        if ($job === null || $job['status'] === 'COMMITTED')
            return $this->error(404, 'NOT_FOUND', 'Job impor tidak ditemukan atau sudah commit.');
        $version = $db->table('psych_instrument_version')->where('id', $versionId)->get()->getRowArray();
        if ($version === null || $version['status'] !== 'DRAFT' || $version['locked_at'] !== null)
            return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat mengubah staging impor.');
        if ($db->table('psych_import_staging_items')->where('id', $itemId)->where('psych_import_job_id', $jobId)->countAllResults() < 1)
            return $this->error(404, 'NOT_FOUND', 'Baris staging tidak ditemukan.');
        $db->table('psych_import_staging_items')->where('id', $itemId)->where('psych_import_job_id', $jobId)
            ->update(['excluded_at' => $exclude ? date('Y-m-d H:i:s') : null]);
        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            $exclude ? 'EXCLUDE_PSYCHOLOGY_IMPORT_ROW' : 'RESTORE_PSYCHOLOGY_IMPORT_ROW',
            'MASTER_UJIAN', 'Mengubah status baris impor Psikologi #' . $itemId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'psych_import_staging_items', $itemId, null, ['job_id' => $jobId, 'excluded' => $exclude]);
        return $this->validate($versionId, $jobId, $actor);
    }

    public function discard(int $versionId, int $jobId, array $actor): array
    {
        $db = Database::connect();
        $mediaIds = [];
        $db->transBegin();
        try {
            $version = $db->query(
                'SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE', [$versionId]
            )->getRowArray();
            $job = $db->query(
                'SELECT * FROM psych_import_jobs WHERE id = ? AND psych_instrument_version_id = ? FOR UPDATE',
                [$jobId, $versionId]
            )->getRowArray();
            if ($version === null || $job === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Versi atau job impor tidak ditemukan.');
            }
            if ($job['status'] === 'COMMITTED') {
                $db->transRollback();
                return $this->error(409, 'IMPORT_ALREADY_COMMITTED', 'Job yang sudah di-commit tidak dapat dibatalkan.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'VERSION_LOCKED', 'Job impor hanya dapat dibatalkan selama versi masih DRAFT dan belum terkunci.');
            }

            $rows = $db->table('psych_import_staging_items')
                ->select('id, payload_json')->where('psych_import_job_id', $jobId)->get()->getResultArray();
            foreach ($rows as $row) {
                $payload = json_decode((string) $row['payload_json'], true);
                if (!is_array($payload)) continue;
                foreach (['content_html'] as $field) {
                    if (preg_match_all('/\[\[media:([1-9][0-9]{0,18})\]\]/', (string) ($payload[$field] ?? ''), $matches)) {
                        foreach ($matches[1] as $id) $mediaIds[] = (int) $id;
                    }
                }
                foreach (is_array($payload['options'] ?? null) ? $payload['options'] : [] as $option) {
                    if (is_array($option) && preg_match_all('/\[\[media:([1-9][0-9]{0,18})\]\]/',
                        (string) ($option['content_html'] ?? ''), $matches)) {
                        foreach ($matches[1] as $id) $mediaIds[] = (int) $id;
                    }
                }
            }
            $db->table('psych_import_staging_items')->where('psych_import_job_id', $jobId)->delete();
            $db->table('psych_import_jobs')->where('id', $jobId)->delete();
            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Pembatalan job impor gagal.');
            }
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Psychology import discard failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'IMPORT_DISCARD_FAILED', 'Job impor tidak dapat dibatalkan.');
        }

        foreach (array_unique($mediaIds) as $mediaId) (new QuestionMediaService())->discardImport((int) $mediaId);
        if ($actor) (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'DISCARD_PSYCHOLOGY_IMPORT', 'MASTER_UJIAN', 'Membatalkan job impor Psikologi #' . $jobId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'psych_import_jobs', $jobId, ['status' => $job['status']], ['discarded' => true]);
        return ['ok' => true, 'status' => 200, 'data' => ['job_id' => $jobId, 'discarded' => true]];
    }

    public function commit(int $versionId, int $jobId, array $actor): array
    {
        $db = Database::connect();
        $db->transBegin();
        try {
            $version = $db->query('SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE', [$versionId])->getRowArray();
            $job = $db->query('SELECT * FROM psych_import_jobs WHERE id = ? AND psych_instrument_version_id = ? FOR UPDATE', [$jobId, $versionId])->getRowArray();
            if ($job === null || $version === null) {
                $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Versi atau job impor tidak ditemukan.');
            }
            if ($job['status'] === 'COMMITTED') {
                $db->transRollback(); return $this->error(409, 'ALREADY_COMMITTED', 'Job impor ini sudah pernah di-commit.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'VERSION_LOCKED', 'Versi sudah tidak dapat menerima impor.');
            }
            // Revalidate while the version row remains locked, preventing stale preview data
            // from being committed after another manager changes sections or dimensions.
            $recheck = $this->validate($versionId, $jobId);
            if (!($recheck['ok'] ?? false)) {
                $db->transRollback(); return $this->error(422, 'IMPORT_REVALIDATION_FAILED', 'Validasi ulang impor gagal.');
            }
            $job = $db->query('SELECT * FROM psych_import_jobs WHERE id = ? AND psych_instrument_version_id = ? FOR UPDATE', [$jobId, $versionId])->getRowArray();
            if ($job === null || $job['status'] !== 'VALIDATED' || (int) $job['valid_rows'] < 1 || (int) $job['invalid_rows'] > 0) {
                $db->transRollback(); return $this->error(422, 'IMPORT_NOT_VALIDATED', 'Data berubah sejak preview. Periksa ulang seluruh baris sebelum commit.');
            }
            $rows = $db->table('psych_import_staging_items')->where('psych_import_job_id', $jobId)
                ->where('validation_status', 'VALID')->where('excluded_at', null)->orderBy('row_no')->get()->getResultArray();
            if (!$rows) { $db->transRollback(); return $this->error(422, 'EMPTY_IMPORT', 'Tidak ada baris valid untuk di-commit.'); }

            $sections = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)->get()->getResultArray();
            $sectionMap = array_column($sections, null, 'section_key');
            foreach ($rows as $row) {
                $payload = json_decode((string) $row['payload_json'], true) ?: [];
                $section = $sectionMap[$payload['section_key']] ?? null;
                if ($section === null) throw new RuntimeException('Section berubah setelah validasi; jalankan validasi ulang.');
                $itemPayload = [
                    'section_id' => (int) $section['id'],
                    'stable_key' => (string) $payload['stable_key'],
                    'item_type' => (string) $payload['item_type'],
                    'content_html' => (string) $payload['content_html'],
                    'sequence_no' => (int) $payload['sequence_no'],
                    'max_point' => $payload['max_point'],
                    'reverse_scoring' => (bool) ($payload['reverse_scoring'] ?? false),
                    'options' => $payload['options'] ?? [],
                    'score_map' => $payload['score_map'] ?? [],
                    'dimension_map' => $payload['dimension_map'] ?? [],
                ];
                $result = (new PsychologyInstrumentService())->createItem($versionId, $itemPayload, $actor, false);
                if (!($result['ok'] ?? false)) throw new RuntimeException((string) ($result['message'] ?? 'Item tidak dapat dibuat.'));
                $db->table('psych_import_staging_items')->where('id', (int) $row['id'])
                    ->update(['committed_item_id' => (int) ($result['data']['psych_item_id'] ?? 0)]);
            }
            $db->table('psych_instrument_version')->where('id', $versionId)->update(['fingerprint' => null]);
            $db->table('psych_import_jobs')->where('id', $jobId)->update([
                'status' => 'COMMITTED', 'committed_at' => date('Y-m-d H:i:s'),
            ]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit impor Psikologi gagal.');
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'COMMIT_PSYCHOLOGY_IMPORT', 'MASTER_UJIAN', 'Commit job impor Psikologi #' . $jobId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_import_jobs', $jobId, null, ['version_id' => $versionId, 'items' => count($rows)]);
            return ['ok' => true, 'status' => 200, 'data' => ['job_id' => $jobId, 'committed_items' => count($rows)]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Psychology import commit failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'IMPORT_COMMIT_FAILED', 'Commit dibatalkan seluruhnya. Periksa log server dan validasi ulang sebelum mencoba kembali.');
        }
    }

    public function template(string $format, ?int $versionId = null): array
    {
        if ($format !== 'docx')
            return $this->error(404, 'NOT_FOUND', 'Format template tidak didukung.');
        if (!class_exists(ZipArchive::class)) return $this->error(503, 'DEPENDENCY_MISSING', 'Ekstensi PHP zip diperlukan.');
        $templateVersion = null;
        $templateSections = [];
        $templateDimensions = [];
        if ($versionId !== null) {
            $db = Database::connect();
            $templateVersion = $db->table('psych_instrument_version')
                ->select('id, version_label, status, locked_at, scoring_model, config_json')
                ->where('id', $versionId)->get()->getRowArray();
            if ($templateVersion === null) return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
            if ($templateVersion['status'] !== 'DRAFT' || $templateVersion['locked_at'] !== null)
                return $this->error(423, 'VERSION_LOCKED', 'Template Word hanya tersedia untuk versi DRAFT yang belum terkunci.');
            $templateSections = $db->table('psych_section')
                ->select('section_key, name, section_type, response_mode, metadata_json')
                ->where('psych_instrument_version_id', $versionId)->orderBy('sort_order', 'ASC')
                ->get()->getResultArray();
            $templateDimensions = $db->table('psych_version_dimension AS pvd')
                ->select('pd.code, pd.name')
                ->join('psych_dimension AS pd', 'pd.id = pvd.psych_dimension_id')
                ->where('pvd.psych_instrument_version_id', $versionId)
                ->orderBy('pvd.sort_order', 'ASC')->get()->getResultArray();
            if (!$templateSections || !$templateDimensions)
                return $this->error(422, 'TEMPLATE_STRUCTURE_INCOMPLETE',
                    'Sebelum mengunduh Template Word, tambahkan minimal satu Bagian dan satu Dimensi Pengukuran.');
            $plannedTotal = 0;
            foreach ($templateSections as $section) {
                $meta = json_decode((string) ($section['metadata_json'] ?? ''), true);
                $plannedTotal += max(1, min(200, (int) ($meta['planned_item_count'] ?? 5)));
            }
            if ($plannedTotal > 200)
                return $this->error(422, 'TEMPLATE_ITEM_LIMIT',
                    'Jumlah butir yang direncanakan melebihi batas impor 200 butir per file.');
        }
        $path = tempnam(sys_get_temp_dir(), 'psych_import_');
        if ($path === false) return $this->error(500, 'TEMPLATE_FAILED', 'Template tidak dapat dibuat.');
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true)
                throw new RuntimeException('Arsip template tidak dapat dibuat.');
            { 
                $xmlText = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $fieldWidths = [3200, 12000];
                $grid = '<w:gridCol w:w="' . $fieldWidths[0] . '"/><w:gridCol w:w="' . $fieldWidths[1] . '"/>';
                $blockTables = '';
                $fieldLabels = [
                    'Kode Bagian', 'Kode Butir', 'Format Butir', 'Urutan', 'Skor Maksimum',
                    'Pernyataan / Pertanyaan', 'Pilihan Respons', 'Matriks Skor per Dimensi',
                    'Alokasi Dimensi', 'Pembalikan Skor',
                ];
                $block = 0;
                foreach ($templateSections as $templateSection) {
                    $meta = json_decode((string) ($templateSection['metadata_json'] ?? ''), true);
                    $sectionCount = max(1, min(200, (int) ($meta['planned_item_count'] ?? 5)));
                    $blockRows = '';
                    $blockTables .= '<w:p><w:pPr><w:spacing w:before="160" w:after="100"/></w:pPr><w:r><w:rPr><w:b/><w:color w:val="274B63"/><w:sz w:val="24"/></w:rPr><w:t>'
                        . $xmlText('Bagian ' . $templateSection['section_key'] . ' — ' . $templateSection['name'] . ' (' . $sectionCount . ' butir)')
                        . '</w:t></w:r></w:p>';
                    for ($sectionItem = 1; $sectionItem <= $sectionCount; $sectionItem++) {
                        $block++;
                        $defaultType = match ($templateSection['response_mode']) {
                            'MULTIPLE_CHOICE' => 'Pilih Lebih dari Satu',
                            'TEXT' => 'Isian',
                            default => 'Pilihan Tunggal',
                        };
                        $safeSectionKey = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $templateSection['section_key']) ?: 'BAGIAN';
                        $fieldValues = [
                            (string) $templateSection['section_key'],
                            $safeSectionKey . '_' . str_pad((string) $sectionItem, 3, '0', STR_PAD_LEFT),
                            $defaultType,
                            (string) $block,
                            '1',
                            '', '', '', '', 'Tidak',
                        ];
                        $blockRows .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                        . '<w:tc><w:tcPr><w:tcW w:w="' . $fieldWidths[0] . '" w:type="dxa"/>'
                        . '<w:shd w:fill="274B63"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>'
                        . 'Butir ' . $block . '</w:t></w:r></w:p></w:tc>'
                        . '<w:tc><w:tcPr><w:tcW w:w="' . $fieldWidths[1] . '" w:type="dxa"/></w:tcPr><w:p/></w:tc></w:tr>';
                    foreach ($fieldLabels as $index => $label) {
                        $fill = $index % 2 === 0 ? 'F3F6F9' : 'FFFFFF';
                        $blockRows .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                            . '<w:tc><w:tcPr><w:tcW w:w="' . $fieldWidths[0] . '" w:type="dxa"/><w:shd w:fill="' . $fill . '"/></w:tcPr>'
                            . '<w:p><w:r><w:rPr><w:b/><w:color w:val="344054"/></w:rPr><w:t>' . $xmlText($label)
                            . '</w:t></w:r></w:p></w:tc>'
                            . '<w:tc><w:tcPr><w:tcW w:w="' . $fieldWidths[1] . '" w:type="dxa"/></w:tcPr>'
                            . '<w:p><w:r><w:t xml:space="preserve">' . $xmlText((string) ($fieldValues[$index] ?? '')) . '</w:t></w:r></w:p></w:tc></w:tr>';
                    }
                    }
                    $blockTables .= '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblLayout w:type="fixed"/>'
                        . '<w:tblBorders><w:top w:val="single" w:sz="6" w:color="CDD5DF"/><w:left w:val="single" w:sz="6" w:color="CDD5DF"/>'
                        . '<w:bottom w:val="single" w:sz="6" w:color="CDD5DF"/><w:right w:val="single" w:sz="6" w:color="CDD5DF"/>'
                        . '<w:insideH w:val="single" w:sz="4" w:color="D8DEE8"/><w:insideV w:val="single" w:sz="4" w:color="D8DEE8"/></w:tblBorders>'
                        . '</w:tblPr><w:tblGrid>' . $grid . '</w:tblGrid>' . $blockRows . '</w:tbl>'
                        . '<w:p><w:pPr><w:spacing w:after="120"/></w:pPr></w:p>';
                }
                $instructions = [
                    ['Template Word Instrumen Psikologi', true, 30],
                    ['Petunjuk Pengisian', true, 22],
                    ['1. Satu blok tabel untuk satu butir. Isi Kode Bagian sesuai kode bagian yang sudah dibuat pada versi instrumen.', false, 18],
                    ['2. Format Butir harus ditulis persis: Pilihan Tunggal, Pilih Lebih dari Satu, Likert, Forced-Choice, Pilih Satu, Sesuai / Tidak Sesuai, atau Isian.', false, 18],
                    ['3. Pilihan Respons: tulis satu pilihan per baris, misalnya A. Sangat Tidak Sesuai lalu B. Tidak Sesuai. Untuk butir Isian, kosongkan kolom ini.', false, 18],
                    ['4. Matriks Skor per Dimensi: satu baris per pilihan, dengan format A | KETELITIAN=0; MOTIVASI=1. Gunakan Kode Dimensi yang sudah dibuat pada versi. Untuk pilihan yang diabaikan, tulis KODE_DIMENSI=IGNORE. Untuk pembalikan pada tingkat pilihan yang didukung, gunakan KODE_DIMENSI=REVERSE(1).', false, 18],
                    ['5. Untuk butir Sesuai / Tidak Sesuai (MOST_LEAST), isi matriks untuk pilihan yang berperan sebagai Paling Sesuai (Most). Sistem menghitung skor Paling Tidak Sesuai (Least) sebagai komplemen sesuai aturan penskoran instrumen; jangan membuat matriks Least terpisah.', false, 18],
                    ['6. Alokasi Dimensi bersifat opsional. Gunakan format KETELITIAN=50%; MOTIVASI=50%. Jika diisi, total bobot harus 100%.', false, 18],
                    ['7. Pembalikan Skor diisi Ya atau Tidak. Gunakan hanya untuk format dan cara respons yang mendukung pembalikan skor.', false, 18],
                    ['8. Jumlah blok disesuaikan dengan rencana butir pada setiap Bagian. Satu blok tabel untuk satu butir; jangan mengubah label di kolom kiri. Hindari kode JSON dan HTML.', false, 18],
                    ['9. Unggah ke CBT-HERO, periksa hasil validasi dan pratinjau, lalu lakukan commit secara eksplisit. Template Word ini tidak mengubah bagian, dimensi, atau kebijakan penskoran versi.', false, 18],
                    ['Contoh Format Butir', true, 20],
                    ['Pilihan Tunggal: peserta memilih satu jawaban. Pilih Lebih dari Satu: peserta dapat memilih beberapa jawaban.', false, 18],
                    ['Likert: gunakan kategori respons sesuai skala yang dipakai instrumen. Forced-Choice V1: peserta memilih satu pernyataan, bukan melakukan ranking pasangan.', false, 18],
                    ['Pilih Satu: peserta memilih tepat satu jawaban. Sesuai / Tidak Sesuai: pilih satu pernyataan untuk masing-masing kategori. Isian: peserta memberikan jawaban teks.', false, 18],
                ];
                if ($templateVersion !== null && $templateVersion['scoring_model'] === 'MANUAL') {
                    $instructions[5] = ['Model Penskoran Manual: kosongkan kolom Matriks Skor per Dimensi. Butir pilihan akan dinilai secara manual.', false, 18];
                    $instructions[6] = ['Format Sesuai / Tidak Sesuai memerlukan model penskoran Matriks; jangan gunakan format tersebut pada versi Manual ini.', false, 18];
                    $instructions[8] = ['Pembalikan Skor tidak diterapkan otomatis pada model Manual. Isi Tidak pada kolom Pembalikan Skor.', false, 18];
                }
                if ($templateVersion !== null) {
                    $context = [
                        ['Versi Instrumen: ' . $templateVersion['version_label'] . ' · Model Penskoran: ' . ($templateVersion['scoring_model'] === 'MATRIX' ? 'Matriks' : 'Manual'), false, 18],
                        ['Gunakan kode bagian dan dimensi yang tersedia di bawah ini. Jangan membuat kode baru pada file Word.', false, 18],
                    ];
                    foreach ($templateSections as $section) {
                        $kind = $section['section_type'] === 'OBJECTIVE' ? 'Pilihan Respons' : 'Isian / Uraian';
                        $mode = match ($section['response_mode']) {
                            'SINGLE_CHOICE' => 'Pilih satu',
                            'MULTIPLE_CHOICE' => 'Pilih lebih dari satu',
                            'TEXT' => 'Isian teks',
                            default => (string) $section['response_mode'],
                        };
                        $context[] = ['Bagian: ' . $section['section_key'] . ' — ' . $section['name'] . ' (' . $kind . '; ' . $mode . '; ' . max(1, min(200, (int) ((json_decode((string) ($section['metadata_json'] ?? ''), true)['planned_item_count'] ?? 5)))) . ' butir direncanakan)', false, 17];
                    }
                    foreach ($templateDimensions as $dimension) {
                        $context[] = ['Dimensi: ' . $dimension['code'] . ' — ' . $dimension['name'], false, 17];
                    }
                    array_splice($instructions, 2, 0, $context);
                }
                $body = '';
                foreach ($instructions as [$text, $bold, $size]) {
                    $body .= '<w:p><w:pPr><w:spacing w:after="100"/></w:pPr><w:r><w:rPr>'
                        . ($bold ? '<w:b/>' : '') . '<w:color w:val="243247"/><w:sz w:val="' . $size . '"/></w:rPr><w:t xml:space="preserve">'
                        . $xmlText($text) . '</w:t></w:r></w:p>';
                }
                $body .= $blockTables;
                $doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
                    . $body . '<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
                    . '<w:pgMar w:top="720" w:right="720" w:bottom="720" w:left="720" w:header="360" w:footer="360"/></w:sectPr></w:body></w:document>';
                $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
                    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                    . '<Default Extension="xml" ContentType="application/xml"/>'
                    . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                    . '</Types>');
                $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
                    . '</Relationships>');
                $zip->addFromString('word/document.xml', $doc);
                $suffix = $templateVersion !== null
                    ? '_' . (preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $templateVersion['version_label']) ?: 'versi')
                    : '';
                $filename = 'template_import_instrumen_psikologi' . $suffix . '.docx';
                $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            }
            $zip->close();
            $content = file_get_contents($path);
            if ($content === false) throw new RuntimeException('Template tidak dapat dibaca.');
            return ['ok' => true, 'status' => 200, 'data' => compact('content', 'filename', 'mime')];
        } catch (Throwable $e) {
            $zip->close();
            log_message('error', 'Psychology import template failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(500, 'TEMPLATE_FAILED', 'Template tidak dapat dibuat.');
        } finally {
            @unlink($path);
        }
    }

    private function parseOffice(string $path, string $extension): array
    {
        if (!extension_loaded('zip') || !extension_loaded('dom')) throw new RuntimeException('Ekstensi PHP zip dan DOM diperlukan.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('File Office tidak valid.');
        try {
            if ($zip->numFiles > 250) throw new RuntimeException('Dokumen terlalu kompleks.');
            $total = 0;
            $seenEntries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (!is_array($entry) || !isset($entry['name'], $entry['size'])) {
                    throw new RuntimeException('Struktur arsip DOCX tidak valid.');
                }
                $entryName = str_replace('\\', '/', (string) $entry['name']);
                $normalizedName = ltrim($entryName, './');
                if ($entryName === '' || str_contains($entryName, "\0")
                    || preg_match('~(^|/)\.\.?(/|$)~', $entryName)
                    || str_starts_with($entryName, '/') || preg_match('~^[A-Za-z]:~', $entryName)) {
                    throw new RuntimeException('Path arsip DOCX tidak valid.');
                }
                if (isset($seenEntries[$normalizedName])) {
                    throw new RuntimeException('Arsip DOCX memiliki nama file duplikat.');
                }
                $seenEntries[$normalizedName] = true;
                $total += (int) $entry['size'];
                if ($total > self::MAX_UNCOMPRESSED) throw new RuntimeException('Ukuran hasil ekstraksi melebihi batas.');
                if (stripos($entryName, 'vbaProject') !== false)
                    throw new RuntimeException('Dokumen bermakro tidak didukung.');
                if (str_ends_with(strtolower($entryName), '.rels')) {
                    $rel = $zip->getFromIndex($i);
                    if (is_string($rel) && preg_match('/TargetMode\s*=\s*["\']External["\']/i', $rel))
                        throw new RuntimeException('Relasi eksternal Office tidak didukung.');
                }
            }
            if ($extension !== 'docx') throw new RuntimeException('Impor Psikologi V1 hanya menerima dokumen Word (.docx).');
            return $this->parseDocx($zip);
        } finally { $zip->close(); }
    }

    private function parseDocx(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false) throw new RuntimeException('Konten DOCX tidak ditemukan.');
        $document = $this->xmlDocument($xml);
        $xp = new DOMXPath($document);

        $tables = $xp->query('//*[local-name()="body"]/*[local-name()="tbl"]');
        if ($tables->length < 1) throw new RuntimeException('Blok butir Word tidak ditemukan.');
        if ($tables->length > self::MAX_ROWS) throw new RuntimeException('Maksimal 200 blok butir per file.');

        // Embedded images are accepted only in the main item statement field.
        // Images in option/scoring/configuration cells or legacy flat tables remain rejected.
        foreach ($xp->query('//*[local-name()="drawing" or local-name()="pict" or local-name()="imagedata"]') as $drawing) {
            $cell = $drawing;
            while ($cell !== null && $cell->localName !== 'tc') $cell = $cell->parentNode;
            $row = $cell;
            while ($row !== null && $row->localName !== 'tr') $row = $row->parentNode;
            $table = $row;
            while ($table !== null && $table->localName !== 'tbl') $table = $table->parentNode;
            if ($cell === null || $row === null || $table === null) {
                throw new RuntimeException('Gambar hanya didukung pada kolom Pernyataan / Pertanyaan di template Word blok terbaru.');
            }
            $firstCell = $xp->query('./*[local-name()="tc"][1]', $row)->item(0);
            $label = $firstCell?->textContent ?? '';
            if (mb_strtolower(trim($label), 'UTF-8') !== 'pernyataan / pertanyaan') {
                throw new RuntimeException('Gambar Word saat ini hanya didukung pada kolom Pernyataan / Pertanyaan, bukan pada pilihan respons atau matriks.');
            }
        }

        $relationshipsXml = $zip->getFromName('word/_rels/document.xml.rels');
        if ($relationshipsXml === false && $xp->query('//*[local-name()="blip"]')->length > 0) {
            throw new RuntimeException('Relasi gambar Word tidak ditemukan.');
        }
        $relationshipMap = [];
        if ($relationshipsXml !== false) {
            $relationshipsDoc = $this->xmlDocument($relationshipsXml);
            $relationshipsXp = new DOMXPath($relationshipsDoc);
            foreach ($relationshipsXp->query('//*[local-name()="Relationship"]') as $relationship) {
                $id = $relationship->getAttribute('Id');
                $type = $relationship->getAttribute('Type');
                $target = str_replace('\\', '/', $relationship->getAttribute('Target'));
                if ($id === '' || $target === '' || !str_ends_with($type, '/image')
                    || str_starts_with($target, '/') || str_contains($target, '..')) continue;
                if (str_starts_with($target, 'word/')) $entry = $target;
                elseif (str_starts_with($target, 'media/')) $entry = 'word/' . $target;
                else continue;
                $relationshipMap[$id] = $entry;
            }
        }

        $cellText = static function ($tc) use ($xp): string {
            $paragraphs = [];
            foreach ($xp->query('./*[local-name()="p"]', $tc) as $paragraph) {
                $line = '';
                foreach ($xp->query('.//*[local-name()="t"] | .//*[local-name()="br"]', $paragraph) as $part) {
                    if ($part->localName === 'br') $line .= "\n";
                    else $line .= $part->textContent;
                }
                $paragraphs[] = $line;
            }
            return trim(implode("\n", $paragraphs));
        };
        // Render only a small, explicit subset of Word formatting. Text is escaped
        // before markup is added; no source HTML or CSS from the DOCX is trusted.
        $cellHtml = function ($tc) use ($xp, $zip, $relationshipMap): string {
            $paragraphs = [];
            foreach ($xp->query('./*[local-name()="p"]', $tc) as $paragraph) {
                $rtl = $xp->query('./*[local-name()="pPr"]/*[local-name()="bidi"] | .//*[local-name()="rPr"]/*[local-name()="rtl"]', $paragraph)->length > 0;
                $parts = [];
                foreach ($xp->query('./*[local-name()="r"] | ./*[local-name()="hyperlink"]/*[local-name()="r"]', $paragraph) as $run) {
                    $text = '';
                    foreach ($xp->query('.//*[local-name()="t"] | .//*[local-name()="br"] | .//*[local-name()="tab"]', $run) as $node) {
                        if ($node->localName === 'br') $text .= "\n";
                        elseif ($node->localName === 'tab') $text .= "\t";
                        else $text .= $node->textContent;
                    }
                    $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $properties = $xp->query('./*[local-name()="rPr"]', $run)->item(0);
                    if ($properties !== null) {
                        if ($xp->query('./*[local-name()="b"]', $properties)->length > 0) $html = '<strong>' . $html . '</strong>';
                        if ($xp->query('./*[local-name()="i"]', $properties)->length > 0) $html = '<em>' . $html . '</em>';
                        $underline = $xp->query('./*[local-name()="u"]', $properties)->item(0);
                        if ($underline !== null && $underline->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'val') !== 'none') {
                            $html = '<u>' . $html . '</u>';
                        }
                        if ($xp->query('./*[local-name()="vertAlign"][@*[local-name()="val"]="superscript"]', $properties)->length > 0) $html = '<sup>' . $html . '</sup>';
                        elseif ($xp->query('./*[local-name()="vertAlign"][@*[local-name()="val"]="subscript"]', $properties)->length > 0) $html = '<sub>' . $html . '</sub>';
                    }
                    if ($html !== '') $parts[] = $html;
                    foreach ($xp->query('.//*[local-name()="blip"]', $run) as $blip) {
                        $relationshipId = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
                        $entry = $relationshipMap[$relationshipId] ?? null;
                        if ($entry === null) throw new RuntimeException('Relasi gambar pada pernyataan Word tidak valid.');
                        $bytes = $zip->getFromName($entry);
                        if (!is_string($bytes) || $bytes === '') throw new RuntimeException('Data gambar Word tidak dapat dibaca.');
                        $this->importedMediaBytes += strlen($bytes);
                        if (count($this->importedMediaIds) >= self::MAX_EMBEDDED_IMAGES
                            || $this->importedMediaBytes > self::MAX_EMBEDDED_BYTES) {
                            throw new RuntimeException('Dokumen maksimal memuat 20 gambar dengan total ukuran 10 MB.');
                        }
                        $assetId = (new QuestionMediaService())->importImage($bytes, (int) ($this->currentActorId ?? 0));
                        $this->importedMediaIds[] = $assetId;
                        $parts[] = '[[media:' . $assetId . ']]';
                    }
                }
                $content = implode('', $parts);
                if ($content !== '') {
                    $direction = $rtl ? ' dir="rtl" style="text-align:right"' : '';
                    $paragraphs[] = '<p' . $direction . '>' . nl2br($content, false) . '</p>';
                }
            }
            return implode('', $paragraphs);
        };

        // Keep accepting the earlier technical Word template while new downloads use per-item blocks.
        if ($tables->length === 1) {
            $legacyTable = $tables->item(0);
            $firstRow = $xp->query('./*[local-name()="tr"][1]', $legacyTable)->item(0);
            $legacyHeader = [];
            if ($firstRow !== null) {
                foreach ($xp->query('./*[local-name()="tc"]', $firstRow) as $tc) $legacyHeader[] = $cellText($tc);
            }
            $normalizedHeader = array_map(static fn($value) => mb_strtolower(trim($value), 'UTF-8'), $legacyHeader);
            if ($normalizedHeader === self::HEADERS) {
                $rows = [];
                foreach ($xp->query('./*[local-name()="tr"]', $legacyTable) as $tr) {
                    $cells = [];
                    foreach ($xp->query('./*[local-name()="tc"]', $tr) as $tc) $cells[] = $cellText($tc);
                    $rows[] = $cells;
                    if (count($rows) > self::MAX_ROWS + 1) throw new RuntimeException('Maksimal 200 item per file.');
                }
                return $this->rowsToPayload($rows, true);
            }
        }

        $fieldIndex = array_flip(self::WORD_HEADERS);
        $rows = [self::WORD_HEADERS];
        foreach ($tables as $table) {
            $values = array_fill(0, count(self::WORD_HEADERS), '');
            foreach ($xp->query('./*[local-name()="tr"]', $table) as $tr) {
                $cells = [];
                foreach ($xp->query('./*[local-name()="tc"]', $tr) as $tc) $cells[] = $cellText($tc);
                if (count($cells) < 2) continue;
                $label = mb_strtolower(trim($cells[0]), 'UTF-8');
                if (isset($fieldIndex[$label])) {
                    $column = $fieldIndex[$label];
                    $values[$column] = $column === $fieldIndex['pernyataan / pertanyaan']
                        ? $cellHtml($xp->query('./*[local-name()="tc"]', $tr)->item(1))
                        : trim($cells[1]);
                }
            }
            $rows[] = $values;
        }
        return $this->rowsToPayload($rows, true);
    }

    private function rowsToPayload(array $rows, bool $wordDocument = false): array
    {
        if (!$rows) throw new RuntimeException('Tabel item tidak ditemukan.');
        $header = array_map(static fn($value) => mb_strtolower(trim((string) $value), 'UTF-8'), $rows[0]);
        $humanWord = $wordDocument && $header === self::WORD_HEADERS;
        if (!$humanWord && ($header !== self::HEADERS)) {
            throw new RuntimeException($wordDocument
                ? 'Header Word tidak sesuai. Gunakan Template Word Instrumen Psikologi terbaru.'
                : 'Header Excel harus sama persis dengan kontrak template Psikologi.');
        }

        $result = [];
        foreach (array_slice($rows, 1) as $index => $values) {
            $expected = $humanWord ? count(self::WORD_HEADERS) : count(self::HEADERS);
            if (count($values) > $expected
                && array_filter(array_slice($values, $expected), static fn($value) => trim((string) $value) !== '')) {
                throw new RuntimeException('Kolom tambahan pada tabel tidak didukung (baris ' . ($index + 2) . ').');
            }
            $values = array_pad(array_slice($values, 0, $expected), $expected, '');
            if (!array_filter($values, static fn($value) => trim((string) $value) !== '')) continue;

            if ($humanWord) {
                [$sectionKey, $stableKey, $typeLabel, $sequence, $maxPoint, $content, $optionText, $scoreText, $dimensionText, $reverseText] = $values;
                $itemType = $this->wordItemType((string) $typeLabel);
                if ($itemType === null) {
                    throw new RuntimeException('Format Butir tidak dikenali pada baris ' . ($index + 2) . '. Pilih Likert, Forced-Choice, Pilih Satu, Sesuai / Tidak Sesuai, Pilihan Tunggal, Pilih Lebih dari Satu, atau Isian.');
                }
                $data = [
                    'section_key' => trim((string) $sectionKey),
                    'stable_key' => trim((string) $stableKey),
                    'item_type' => $itemType,
                    'sequence_no' => trim((string) $sequence),
                    'max_point' => str_replace(',', '.', trim((string) $maxPoint)),
                    'content_html' => trim((string) $content),
                    'options' => $this->parseWordOptions((string) $optionText),
                    'score_map' => $this->parseWordScoreMap((string) $scoreText),
                    'dimension_map' => $this->parseWordDimensionMap((string) $dimensionText),
                    'reverse_scoring' => in_array(mb_strtolower(trim((string) $reverseText), 'UTF-8'), ['ya', 'yes', '1', 'true'], true) ? 1 : 0,
                ];
            } else {
                $data = array_combine(self::HEADERS, $values);
                foreach (['options_json' => 'options', 'score_map_json' => 'score_map', 'dimension_map_json' => 'dimension_map'] as $from => $to) {
                    $raw = trim((string) $data[$from]);
                    if ($raw === '') $data[$to] = [];
                    else {
                        $decoded = json_decode($raw, true);
                        if (!is_array($decoded)) throw new RuntimeException('JSON ' . $from . ' pada baris ' . ($index + 2) . ' tidak valid.');
                        $data[$to] = $decoded;
                    }
                    unset($data[$from]);
                }
            }

            $data['content_html'] = $humanWord
                ? (string) $data['content_html']
                : $this->safeTextHtml((string) $data['content_html']);
            foreach ($data['options'] as &$option) {
                if (is_array($option) && isset($option['content_html']))
                    $option['content_html'] = $this->safeTextHtml((string) $option['content_html']);
            }
            unset($option);
            $result[] = ['row_no' => $index + 2, 'payload' => $data];
            if (count($result) > self::MAX_ROWS) throw new RuntimeException('Maksimal 200 item per file.');
        }
        if (!$result) throw new RuntimeException('Tidak ada baris item pada file.');
        return $result;
    }

    private function discardImportedMedia(): void
    {
        $media = new QuestionMediaService();
        foreach (array_unique($this->importedMediaIds) as $id) $media->discardImport((int) $id);
        $this->importedMediaIds = [];
        $this->importedMediaBytes = 0;
    }

    private function wordItemType(string $label): ?string
    {
        return match (mb_strtolower(trim($label), 'UTF-8')) {
            'pilihan tunggal' => 'SINGLE_CHOICE',
            'pilih lebih dari satu' => 'MULTIPLE_CHOICE',
            'likert' => 'LIKERT',
            'forced-choice', 'forced choice' => 'FORCED_CHOICE',
            'pilih satu' => 'SELECT_ONE',
            'sesuai / tidak sesuai', 'sesuai/tidak sesuai' => 'MOST_LEAST',
            'isian' => 'TEXT',
            default => null,
        };
    }

    private function parseWordOptions(string $source): array
    {
        $options = [];
        $usedKeys = [];
        $nextGeneratedIndex = 0;
        foreach (preg_split('/\\R/u', trim($source)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (preg_match('/^([A-Za-z0-9_-]{1,64})\\s*[.)|:-]\\s*(.+)$/u', $line, $match)) {
                $key = strtoupper($match[1]);
                $content = trim($match[2]);
            } else {
                do {
                    $key = $this->optionKeyFromIndex($nextGeneratedIndex++);
                } while (isset($usedKeys[$key]));
                $content = $line;
            }
            if ($content !== '') {
                $options[] = ['option_key' => $key, 'content_html' => $content];
                $usedKeys[$key] = true;
            }
        }
        return $options;
    }

    private function optionKeyFromIndex(int $index): string
    {
        // Spreadsheet-style labels: A..Z, AA..AZ, BA..., without punctuation
        // that would fail the option-key contract after the 26th implicit option.
        $label = '';
        do {
            $remainder = $index % 26;
            $label = chr(65 + $remainder) . $label;
            $index = intdiv($index, 26) - 1;
        } while ($index >= 0);
        return $label;
    }

    private function parseWordScoreMap(string $source): array
    {
        $result = [];
        foreach (preg_split('/\R/u', trim($source)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (!preg_match('/^([A-Za-z0-9_-]{1,64})\s*[|:]\s*(.+)$/u', $line, $match)) {
                throw new RuntimeException('Matriks skor harus memakai format: A | KODE_DIMENSI=1; KODE_DIMENSI_LAIN=0.');
            }
            $optionKey = strtoupper($match[1]);
            foreach (preg_split('/\s*;\s*/u', trim($match[2])) ?: [] as $assignment) {
                if (!preg_match('/^([A-Za-z0-9._-]{1,64})\s*=\s*(IGNORE|REVERSE\s*\(\s*[0-9]+(?:[.,][0-9]+)?\s*\)|[0-9]+(?:[.,][0-9]+)?)$/iu', trim($assignment), $rule)) {
                    throw new RuntimeException('Aturan matriks skor tidak dikenali: ' . $assignment);
                }
                $code = strtoupper($rule[1]);
                $value = strtoupper(str_replace(' ', '', $rule[2]));
                $role = 'SELECT'; $points = 0.0;
                if ($value === 'IGNORE') $role = 'IGNORE';
                elseif (str_starts_with($value, 'REVERSE(')) {
                    $role = 'REVERSE';
                    $points = (float) str_replace(',', '.', trim(substr($value, 8), '()'));
                } else $points = (float) str_replace(',', '.', $value);
                $result[] = ['option_key' => $optionKey, 'dimension_code' => $code, 'points' => $points, 'response_role' => $role];
            }
        }
        return $result;
    }

    private function parseWordDimensionMap(string $source): array
    {
        $result = [];
        foreach (preg_split('/[;\r\n]+/u', trim($source)) ?: [] as $assignment) {
            $assignment = trim($assignment);
            if ($assignment === '') continue;
            if (!preg_match('/^([A-Za-z0-9._-]{1,64})\s*=\s*([0-9]+(?:[.,][0-9]+)?)\s*%?$/u', $assignment, $match)) {
                throw new RuntimeException('Alokasi dimensi harus memakai format: KODE_DIMENSI=100%.');
            }
            $result[] = ['dimension_code' => strtoupper($match[1]), 'weight_percent' => (float) str_replace(',', '.', $match[2])];
        }
        return $result;
    }

    private function safeTextHtml(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';
        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<p>' . nl2br($escaped, false) . '</p>';
    }

    private function xmlDocument(string $source): DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$document->loadXML($source, LIBXML_NONET | LIBXML_NOBLANKS))
                throw new RuntimeException('Struktur XML Office tidak valid.');
        } finally {
            libxml_clear_errors(); libxml_use_internal_errors($previous);
        }
        return $document;
    }

    private function findJob($db, int $versionId, int $jobId): ?array
    {
        return $db->table('psych_import_jobs')->where('id', $jobId)
            ->where('psych_instrument_version_id', $versionId)->get()->getRowArray();
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}
