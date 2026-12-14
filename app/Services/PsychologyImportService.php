<?php

namespace App\Services;

use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use Throwable;
use ZipArchive;

class PsychologyImportService
{
    private const HEADERS = ['Bagian', 'Kode Item', 'Tipe Respons', 'Urutan', 'Skor Maksimum', 'Pernyataan', 'Pilihan Jawaban', 'Pedoman Skor', 'Alokasi Dimensi'];
    private const MAX_FILE = 5 * 1024 * 1024;
    private const MAX_ROWS = 200;
    private const MAX_UNCOMPRESSED = 30 * 1024 * 1024;

    public function upload(int $versionId, ?UploadedFile $file, array $actor): array
    {
        $db = Database::connect();
        $version = $db->table('psych_instrument_version AS v')
            ->select('v.*, i.nama, i.category')
            ->join('psych_instrument AS i', 'i.id = v.psych_instrument_id')
            ->where('v.id', $versionId)->get()->getRowArray();
        if ($version === null) return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
        if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null)
            return $this->error(423, 'VERSION_LOCKED', 'Impor hanya tersedia untuk versi DRAFT yang belum terkunci.');
        $versionConfig = json_decode((string) ($version['config_json'] ?? ''), true);
        $hasAssignedItems = (int) $db->table('psych_version_item')
            ->where('psych_instrument_version_id', $versionId)->countAllResults() > 0;
        if (($versionConfig['scoring']['model_confirmed'] ?? false) !== true && !$hasAssignedItems)
            return $this->error(409, 'SCORING_MODEL_NOT_CONFIRMED', 'Pilih dan simpan model penskoran sebelum mengimpor butir.');

        $name = $file?->getClientName() ?? '';
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($file === null || !$file->isValid() || $extension !== 'docx'
            || $file->getSize() < 100 || $file->getSize() > self::MAX_FILE) {
            return $this->error(422, 'VALIDATION_FAILED', 'Pilih dokumen Word DOCX valid dengan ukuran maksimal 5 MB.');
        }

        $mediaIds = [];
        try {
            $rows = $this->parseOffice($file->getTempName(), $extension, $actor, $mediaIds);
        } catch (Throwable $e) {
            $this->discardMediaIds($mediaIds);
            return $this->error(422, 'IMPORT_INVALID', $e->getMessage());
        }
        if (!$rows || count($rows) > self::MAX_ROWS) {
            $this->discardMediaIds($mediaIds);
            return $this->error(422, 'IMPORT_INVALID', 'File harus berisi 1–200 baris item.');
        }

        $db->transBegin();
        try {
            // Recheck under the version row lock: scoring model changes and concurrent
            // uploads must not race the DOCX parsing/staging window.
            $lockedVersion = $db->query(
                'SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE',
                [$versionId]
            )->getRowArray();
            if ($lockedVersion === null || $lockedVersion['status'] !== 'DRAFT' || $lockedVersion['locked_at'] !== null) {
                $db->transRollback();
                $this->discardMediaIds($mediaIds);
                return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat menerima impor.');
            }
            $lockedConfig = json_decode((string) ($lockedVersion['config_json'] ?? ''), true);
            $lockedItems = (int) $db->table('psych_version_item')
                ->where('psych_instrument_version_id', $versionId)->countAllResults();
            if (($lockedConfig['scoring']['model_confirmed'] ?? false) !== true && $lockedItems < 1) {
                $db->transRollback();
                $this->discardMediaIds($mediaIds);
                return $this->error(409, 'SCORING_MODEL_NOT_CONFIRMED', 'Pilih dan simpan model penskoran sebelum mengimpor butir.');
            }
            $activeJobs = (int) $db->table('psych_import_jobs')
                ->where('psych_instrument_version_id', $versionId)
                ->where('status <>', 'COMMITTED')->countAllResults();
            if ($activeJobs > 0) {
                $db->transRollback();
                $this->discardMediaIds($mediaIds);
                return $this->error(409, 'IMPORT_STAGING_EXISTS', 'Selesaikan atau keluarkan staging impor yang masih aktif sebelum mengunggah dokumen berikutnya.');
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
            $actorId = (int) ($actor['user_id'] ?? 0);
            (new AuditService())->log('MANAGER', $actorId > 0 ? $actorId : null,
                'UPLOAD_PSYCHOLOGY_IMPORT', 'MASTER_UJIAN', 'Mengunggah impor instrumen Psikologi #' . $jobId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'psych_import_jobs', $jobId, null, ['version_id' => $versionId, 'rows' => count($rows), 'format' => $extension]);
            return $this->validate($versionId, $jobId, $actor);
        } catch (Throwable $e) {
            $db->transRollback();
            $this->discardMediaIds($mediaIds);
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
            unset($row['payload']['__document_context']);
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
        $version = $db->table('psych_instrument_version AS v')
            ->select('v.*, i.nama, i.category')
            ->join('psych_instrument AS i', 'i.id = v.psych_instrument_id')
            ->where('v.id', $versionId)->get()->getRowArray();
        if ($version === null || $version['status'] !== 'DRAFT' || $version['locked_at'] !== null)
            return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat menerima impor.');

        $sections = $db->table('psych_section')->where('psych_instrument_version_id', $versionId)->get()->getResultArray();
        $sectionMap = [];
        foreach ($sections as $section) $sectionMap[$section['section_key']] = $section;
        $dimensionRows = $db->table('psych_version_dimension AS v')->select('v.psych_dimension_id, v.dimension_code_snapshot, d.code')
            ->join('psych_dimension AS d', 'd.id = v.psych_dimension_id')->where('v.psych_instrument_version_id', $versionId)->get()->getResultArray();
        $dimensions = array_map('intval', array_column($dimensionRows, 'psych_dimension_id'));
        $dimensionCodeMap = [];
        foreach ($dimensionRows as $dimensionRow) {
            $dimensionCode = trim((string) ($dimensionRow['dimension_code_snapshot'] ?? ''));
            if ($dimensionCode === '') $dimensionCode = (string) $dimensionRow['code'];
            $dimensionCodeMap[strtoupper($dimensionCode)] = (int) $dimensionRow['psych_dimension_id'];
        }

        $rows = $db->table('psych_import_staging_items')->where('psych_import_job_id', $jobId)
            ->orderBy('row_no')->get()->getResultArray();
        $documentContext = null;
        $sectionCounts = [];
        foreach ($rows as $stagedRow) {
            $stagedPayload = json_decode((string) $stagedRow['payload_json'], true);
            if (!is_array($stagedPayload)) continue;
            $sectionKey = trim((string) ($stagedPayload['section_key'] ?? ''));
            if ($sectionKey !== '') $sectionCounts[$sectionKey] = ($sectionCounts[$sectionKey] ?? 0) + 1;
            $context = $stagedPayload['__document_context'] ?? null;
            if (is_array($context)) $documentContext ??= $context;
        }
        $documentErrors = [];
        if (!is_array($documentContext)) {
            $documentErrors[] = 'Identitas dan struktur dokumen Word tidak ditemukan; unduh ulang template dari versi tujuan.';
        } else {
            if (trim((string) ($documentContext['instrument'] ?? '')) !== trim((string) $version['nama'])
                || trim((string) ($documentContext['category'] ?? '')) !== trim((string) $version['category'])
                || (int) ($documentContext['version_no'] ?? 0) !== (int) $version['version_no']
                || trim((string) ($documentContext['version_label'] ?? '')) !== trim((string) $version['version_label'])
                || strtoupper((string) ($documentContext['scoring_model'] ?? '')) !== strtoupper((string) $version['scoring_model'])) {
                $documentErrors[] = 'Identitas instrumen, kategori, versi, atau model penskoran DOCX tidak cocok dengan versi tujuan.';
            }
            $documentSections = $documentContext['sections'] ?? [];
            if (!empty($documentContext['duplicate_sections'])) {
                $documentErrors[] = 'DOCX memuat kode Bagian yang berulang: ' . implode(', ', $documentContext['duplicate_sections']) . '.';
            }
            if (!is_array($documentSections) || count($documentSections) !== count($sectionMap)) {
                $documentErrors[] = 'Susunan Bagian pada DOCX tidak cocok dengan versi tujuan.';
            } else {
                foreach ($sectionMap as $sectionKey => $section) {
                    $docSection = $documentSections[$sectionKey] ?? null;
                    $metadata = json_decode((string) ($section['metadata_json'] ?? ''), true);
                    $planned = max(1, min(self::MAX_ROWS, (int) (is_array($metadata) ? ($metadata['planned_item_count'] ?? 5) : 5)));
                    $actualCount = (int) $db->table('psych_version_item')->where('psych_section_id', (int) $section['id'])->countAllResults();
                    $planned = max($planned, $actualCount);
                    $expectedType = $section['section_type'] === 'WRITTEN' ? 'TEXT' : strtoupper((string) $section['response_mode']);
                    if (!is_array($docSection)
                        || strtoupper((string) ($docSection['item_type'] ?? '')) !== $expectedType
                        || (int) ($docSection['planned_count'] ?? 0) !== $planned) {
                        $documentErrors[] = 'Informasi Bagian ' . (string) $section['name'] . ' pada DOCX tidak cocok dengan konfigurasi versi tujuan.';
                    }
                    if (($sectionCounts[$sectionKey] ?? 0) !== $planned) {
                        $documentErrors[] = 'Jumlah slot pada Bagian ' . (string) $section['name'] . ' harus tepat ' . $planned . ' butir sesuai template; ditemukan ' . (int) ($sectionCounts[$sectionKey] ?? 0) . '.';
                    }
                }
                foreach ($documentSections as $documentSectionKey => $_documentSection) {
                    if (!isset($sectionMap[$documentSectionKey])) {
                        $documentErrors[] = 'DOCX memuat Bagian yang tidak terdaftar pada versi tujuan: ' . $documentSectionKey . '.';
                    }
                }
            }
        }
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
                if (is_array($payload)) {
                    foreach (['score_map' => 'dimension_code', 'dimension_map' => 'dimension_code'] as $mapKey => $codeKey) {
                        if (!isset($payload[$mapKey]) || !is_array($payload[$mapKey])) continue;
                        foreach ($payload[$mapKey] as &$mapping) {
                            if (is_array($mapping) && isset($mapping[$codeKey])) {
                                $mapping['dimension_id'] = $dimensionCodeMap[strtoupper((string) $mapping[$codeKey])] ?? 0;
                                unset($mapping[$codeKey]);
                            }
                        }
                        unset($mapping);
                    }
                }
                $errors = $documentErrors;
                if (!is_array($payload)) $errors[] = 'Payload baris bukan object yang valid.';
                else {
                    $sectionKey = trim((string) ($payload['section_key'] ?? ''));
                    $stableKey = trim((string) ($payload['stable_key'] ?? ''));
                    $sequence = filter_var($payload['sequence_no'] ?? null, FILTER_VALIDATE_INT);
                    $itemType = strtoupper(trim((string) ($payload['item_type'] ?? '')));
                    $section = $sectionMap[$sectionKey] ?? null;
                    if ($section === null) $errors[] = 'Section key tidak ditemukan pada versi ini.';
                    if (!preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $stableKey)) $errors[] = 'Stable key tidak valid.';
                    $stableKeyKey = mb_strtolower($stableKey, 'UTF-8');
                    if ($stableKey !== '' && isset($seenKeys[$stableKeyKey])) $errors[] = 'Stable key duplikat dalam file.';
                    if ($stableKey !== '') $seenKeys[$stableKeyKey] = true;
                    if ($sequence === false || $sequence < 1) $errors[] = 'Sequence number harus bilangan bulat positif.';
                    elseif (isset($seenSequences[$sequence])) $errors[] = 'Sequence number duplikat dalam file.';
                    else $seenSequences[$sequence] = true;
                    if (!is_numeric($payload['max_point'] ?? null)
                        || !is_finite((float) ($payload['max_point'] ?? NAN))
                        || (float) $payload['max_point'] < 0)
                        $errors[] = 'Skor maksimum harus angka terbatas dan tidak negatif.';
                    if (trim((string) ($payload['content_html'] ?? '')) === '') $errors[] = 'Konten item wajib diisi.';
                    if (!in_array($itemType, ['SINGLE_CHOICE', 'MULTIPLE_CHOICE', 'MOST_LEAST', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'TEXT'], true))
                        $errors[] = 'Item type tidak didukung.';
                    $options = $payload['options'] ?? [];
                    $scoreMap = $payload['score_map'] ?? [];
                    $dimensionMap = $payload['dimension_map'] ?? [];
                    if (!is_array($options) || !is_array($scoreMap) || !is_array($dimensionMap)) {
                        $errors[] = 'Pilihan jawaban, pedoman skor, dan alokasi dimensi harus memiliki format tabel yang benar.';
                        $options = is_array($options) ? $options : [];
                        $scoreMap = is_array($scoreMap) ? $scoreMap : [];
                        $dimensionMap = is_array($dimensionMap) ? $dimensionMap : [];
                    }
                    if ($section !== null) {
                        if ((int) ($payload['reverse_scoring'] ?? 0) === 1
                            && (string) $section['response_mode'] !== 'SINGLE_CHOICE') {
                            $errors[] = 'Reverse scoring tingkat item hanya didukung pada respons pilihan tunggal.';
                        }
                        if ($itemType === 'MOST_LEAST' && (int) ($payload['reverse_scoring'] ?? 0) === 1) {
                            $errors[] = 'MOST_LEAST tidak boleh menggunakan reverse_scoring tingkat item.';
                        }
                        if ($section['section_type'] === 'OBJECTIVE') {
                            if (!in_array($itemType, ['SINGLE_CHOICE', 'MULTIPLE_CHOICE', 'MOST_LEAST', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)
                                || $itemType !== (string) $section['response_mode'])
                                $errors[] = 'Item type harus sama dengan response mode section OBJECTIVE.';
                            if (count($options) < 2) $errors[] = 'Butir objektif memerlukan minimal dua pilihan jawaban.';
                            if ($itemType === 'MOST_LEAST' && count($options) < 2) $errors[] = 'MOST_LEAST memerlukan minimal dua opsi.';
                            if ($itemType === 'MOST_LEAST' && (string) $version['scoring_model'] !== 'MATRIX') $errors[] = 'MOST_LEAST hanya didukung pada model scoring MATRIX.';
                            if ($itemType === 'TEXT') $errors[] = 'Item TEXT tidak sesuai untuk section OBJECTIVE.';
                            $optionKeys = [];
                            foreach ($options as $option) {
                                $key = is_array($option) ? trim((string) ($option['option_key'] ?? '')) : '';
                                $text = is_array($option) ? trim((string) ($option['content_html'] ?? '')) : '';
                                $keyNormalized = mb_strtolower($key, 'UTF-8');
                                if ($key === '' || $text === '' || isset($optionKeys[$keyNormalized])) $errors[] = 'Opsi harus memiliki key unik dan konten.';
                                $optionKeys[$keyNormalized] = true;
                            }
                            if ((string) $version['scoring_model'] === 'MATRIX') {
                                if (!$scoreMap || !$dimensions) $errors[] = 'Model MATRIX memerlukan matriks skor dan dimensi.';
                                $matrixTuples = []; $matrixRules = []; $dimensionScaleMaxima = [];
                                foreach ($scoreMap as $score) {
                                    $scoreKey = is_array($score) ? mb_strtolower((string) ($score['option_key'] ?? ''), 'UTF-8') : '';
                                    $dimensionId = (int) ($score['dimension_id'] ?? 0);
                                    $role = strtoupper((string) ($score['response_role'] ?? 'SELECT'));
                                    $points = is_array($score) && is_numeric($score['points'] ?? null) ? (float) $score['points'] : -1.0;
                                    $allowedRoles = $section['response_mode'] === 'MOST_LEAST'
                                        ? ['MOST', 'LEAST', 'IGNORE'] : ['SELECT', 'IGNORE', 'REVERSE'];
                                    if (!is_array($score) || !isset($optionKeys[$scoreKey])
                                        || !in_array($dimensionId, $dimensions, true)
                                        || !is_finite($points) || ($points < 0 && !($section['response_mode'] === 'MOST_LEAST' && $role === 'LEAST'))
                                        || !in_array($role, $allowedRoles, true)
                                        || ($role === 'REVERSE' && (!in_array($section['response_mode'], ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)
                                            || (int) ($payload['reverse_scoring'] ?? 0) === 1))) {
                                        $errors[] = 'Baris scoring matrix tidak valid atau dimensinya di luar versi.';
                                        break;
                                    }
                                    $tuple = $scoreKey . ':' . $dimensionId;
                                    $tupleKey = $tuple;
                                    if (isset($matrixTuples[$tupleKey])) $errors[] = 'Matriks memiliki pasangan opsi dan dimensi yang duplikat.';
                                    $matrixTuples[$tupleKey] = true;
                                    $matrixRules[$scoreKey][$dimensionId][$role] = $points;
                                    if ($role === 'SELECT') {
                                        $dimensionScaleMaxima[$dimensionId] = max(
                                            (float) ($dimensionScaleMaxima[$dimensionId] ?? 0), $points
                                        );
                                    }
                                }
                                $optionTotals = []; $optionRoleTotals = [];
                                foreach (array_keys($optionKeys) as $optionKey) {
                                    $optionTotals[$optionKey] = 0.0;
                                    foreach ($dimensions as $dimensionId) {
                                        $rules = $matrixRules[$optionKey][$dimensionId] ?? null;
                                        if ($rules === null) {
                                            $errors[] = 'Matriks belum memiliki aturan untuk setiap kombinasi opsi dan dimensi.';
                                            continue;
                                        }
                                        if ($section['response_mode'] === 'MOST_LEAST') {
                                            if (!isset($rules['MOST']) && !isset($rules['LEAST']) && !isset($rules['IGNORE'])) {
                                                $errors[] = 'Setiap pasangan opsi dan dimensi MOST_LEAST wajib memiliki satu peran.';
                                            }
                                            foreach (['MOST', 'LEAST'] as $role) {
                                                if (isset($rules[$role])) {
                                                    $optionRoleTotals[$optionKey][$role] = (float) ($optionRoleTotals[$optionKey][$role] ?? 0) + (float) $rules[$role];
                                                }
                                            }
                                        } else {
                                            $role = isset($rules['SELECT']) ? 'SELECT' : (isset($rules['REVERSE']) ? 'REVERSE' : (isset($rules['IGNORE']) ? 'IGNORE' : ''));
                                            if ($role === '') {
                                                $errors[] = 'Aturan scoring opsi tidak valid.';
                                                continue;
                                            }
                                            if ($role !== 'IGNORE') {
                                                $points = (float) $rules[$role];
                                                if ($role === 'REVERSE') $points = max(0.0, (float) ($dimensionScaleMaxima[$dimensionId] ?? 0) - $points);
                                                $optionTotals[$optionKey] += $points;
                                            }
                                        }
                                    }
                                }
                                if ($section['response_mode'] === 'MOST_LEAST') {
                                    foreach (array_keys($optionKeys) as $optionKey) {
                                        if (!isset($optionRoleTotals[$optionKey]['MOST']) || !isset($optionRoleTotals[$optionKey]['LEAST'])) {
                                            $errors[] = 'Setiap pilihan MOST_LEAST harus memiliki minimal satu peran MOST dan satu peran LEAST pada matriks.';
                                        }
                                    }
                                }
                                $responseMode = strtoupper((string) $section['response_mode']);
                                if ($responseMode === 'MOST_LEAST') {
                                    $maximum = 0.0;
                                    foreach ($optionRoleTotals as $mostKey => $roles) foreach ($optionRoleTotals as $leastKey => $leastRoles) {
                                        if ($mostKey === $leastKey) continue;
                                        $maximum = max($maximum, (float) ($roles['MOST'] ?? 0) + (float) ($leastRoles['LEAST'] ?? 0));
                                    }
                                } elseif ((int) ($payload['reverse_scoring'] ?? 0) === 1) {
                                    $scaleMaximum = array_sum($dimensionScaleMaxima);
                                    $scores = array_values($optionTotals);
                                    $maximum = $scores ? max(0.0, $scaleMaximum - min($scores)) : 0.0;
                                } elseif (in_array($responseMode, ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)) {
                                    $maximum = max([0.0, ...array_values($optionTotals)]);
                                } else {
                                    $maximum = array_sum(array_map(static fn($value) => max(0.0, $value), array_values($optionTotals)));
                                }
                                if (is_numeric($payload['max_point'] ?? null)
                                    && abs($maximum - (float) $payload['max_point']) > 0.0001) {
                                    $errors[] = 'Max Point harus sama dengan skor maksimum teoretis matriks (' . $maximum . ').';
                                }
                            } elseif ($scoreMap) {
                                $errors[] = 'Model MANUAL tidak menerima matriks skor otomatis.';
                            }
                        } elseif ($section['section_type'] === 'WRITTEN') {
                            if ($itemType !== 'TEXT' || (string) $section['response_mode'] !== 'TEXT')
                                $errors[] = 'Section WRITTEN hanya menerima item type dan response mode TEXT.';
                            if ($options || $scoreMap) $errors[] = 'Section WRITTEN tidak menerima opsi atau scoring matrix objektif.';
                        } else $errors[] = 'Jenis section tidak didukung untuk import.';
                    }
                    $dimensionSum = 0.0; $dimensionSeen = [];
                    foreach ($dimensionMap as $mapping) {
                        $dimensionId = is_array($mapping) ? (int) ($mapping['dimension_id'] ?? 0) : 0;
                        if (!is_array($mapping) || !in_array($dimensionId, $dimensions, true)
                            || !is_numeric($mapping['weight_percent'] ?? null) || !is_finite((float) ($mapping['weight_percent'] ?? NAN))
                            || (float) $mapping['weight_percent'] < 0
                            || isset($dimensionSeen[$dimensionId])) {
                            $errors[] = 'Alokasi dimensi tidak valid atau duplikat untuk versi ini.'; break;
                        }
                        $dimensionSeen[$dimensionId] = true;
                        $dimensionSum += (float) $mapping['weight_percent'];
                    }
                    if (count($dimensionSeen) !== count($dimensions)) {
                        $errors[] = 'Alokasi Dimensi wajib memuat setiap dimensi versi tepat satu kali.';
                    }
                    if (abs($dimensionSum - 100.0) > 0.001)
                        $errors[] = 'Total bobot alokasi dimensi harus tepat 100%.';
                    if ($section !== null) {
                        $contractErrors = PsychologyItemContractValidator::validate([
                            'item_type' => $itemType,
                            'max_point' => $payload['max_point'] ?? null,
                            'reverse_scoring' => (bool) ($payload['reverse_scoring'] ?? false),
                            'options' => $options,
                            'score_map' => $scoreMap,
                            'dimension_map' => $dimensionMap,
                        ], $section, $dimensions, (string) $version['scoring_model']);
                        foreach ($contractErrors as $contractError) $errors[] = $contractError;
                    }
                    $existing = $db->table('psych_item')->where('psych_instrument_id', (int) $version['psych_instrument_id'])
                        ->where('stable_key', $stableKey)->countAllResults();
                    if ($existing > 0) $errors[] = 'Stable key sudah digunakan pada instrumen ini.';
                    $existingSequence = $db->table('psych_version_item')->where('psych_instrument_version_id', $versionId)
                        ->where('sequence_no', (int) $sequence)->countAllResults();
                    if ($existingSequence > 0) $errors[] = 'Sequence number sudah digunakan pada versi ini.';
                }
                $errors = array_map(
                    static fn(string $message): string => 'Baris Word ' . (int) $row['row_no'] . ': ' . $message,
                    array_values(array_unique($errors))
                );
                $status = $errors ? 'INVALID' : 'VALID';
                $errors ? $invalid++ : $valid++;
                $db->table('psych_import_staging_items')->where('id', (int) $row['id'])->update([
                    'validation_status' => $status,
                    'errors_json' => $errors ? json_encode(array_values(array_unique($errors)), JSON_UNESCAPED_UNICODE) : null,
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
        $db->transBegin();
        try {
            // Use the same lock order as commit(): version → import job → staging row.
            // This prevents exclude/restore from racing an atomic commit.
            $version = $db->query(
                'SELECT * FROM psych_instrument_version WHERE id = ? FOR UPDATE',
                [$versionId]
            )->getRowArray();
            $job = $db->query(
                'SELECT * FROM psych_import_jobs WHERE id = ? AND psych_instrument_version_id = ? FOR UPDATE',
                [$jobId, $versionId]
            )->getRowArray();
            if ($job === null || $version === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Job impor tidak ditemukan.');
            }
            if ($job['status'] === 'COMMITTED') {
                $db->transRollback();
                return $this->error(409, 'IMPORT_COMMITTED', 'Baris impor tidak dapat diubah setelah commit.');
            }
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'VERSION_LOCKED', 'Versi tidak lagi dapat mengubah staging impor.');
            }
            $stagingRow = $db->query(
                'SELECT id FROM psych_import_staging_items WHERE id = ? AND psych_import_job_id = ? FOR UPDATE',
                [$itemId, $jobId]
            )->getRowArray();
            if ($stagingRow === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Baris staging tidak ditemukan.');
            }
            $db->table('psych_import_staging_items')->where('id', $itemId)->where('psych_import_job_id', $jobId)
                ->update(['excluded_at' => $exclude ? date('Y-m-d H:i:s') : null]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Perubahan status baris staging gagal.');
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Psychology import row exclusion failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Status baris impor tidak dapat diubah.');
        }
        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            $exclude ? 'EXCLUDE_PSYCHOLOGY_IMPORT_ROW' : 'RESTORE_PSYCHOLOGY_IMPORT_ROW',
            'MASTER_UJIAN', 'Mengubah status baris impor Psikologi #' . $itemId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'psych_import_staging_items', $itemId, null, ['job_id' => $jobId, 'excluded' => $exclude]);
        return $this->validate($versionId, $jobId, $actor);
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
            $dimensionRows = $db->table('psych_version_dimension AS v')->select('v.psych_dimension_id, v.dimension_code_snapshot, d.code')
                ->join('psych_dimension AS d', 'd.id = v.psych_dimension_id')->where('v.psych_instrument_version_id', $versionId)->get()->getResultArray();
            $dimensionCodeMap = [];
            foreach ($dimensionRows as $dimensionRow) {
                $dimensionCode = trim((string) ($dimensionRow['dimension_code_snapshot'] ?? ''));
                if ($dimensionCode === '') $dimensionCode = (string) $dimensionRow['code'];
                $dimensionCodeMap[strtoupper($dimensionCode)] = (int) $dimensionRow['psych_dimension_id'];
            }
            foreach ($rows as $row) {
                $payload = json_decode((string) $row['payload_json'], true) ?: [];
                foreach (['score_map' => 'dimension_code', 'dimension_map' => 'dimension_code'] as $mapKey => $codeKey) {
                    if (!isset($payload[$mapKey]) || !is_array($payload[$mapKey])) continue;
                    foreach ($payload[$mapKey] as &$mapping) {
                        if (is_array($mapping) && isset($mapping[$codeKey])) {
                            $mapping['dimension_id'] = $dimensionCodeMap[strtoupper((string) $mapping[$codeKey])] ?? 0;
                            unset($mapping[$codeKey]);
                        }
                    }
                    unset($mapping);
                }
                $section = $sectionMap[$payload['section_key']] ?? null;
                if ($section === null) throw new RuntimeException('Section berubah setelah validasi; jalankan validasi ulang.');
                $itemPayload = [
                    'section_id' => (int) $section['id'],
                    'stable_key' => (string) $payload['stable_key'],
                    'item_type' => (string) $payload['item_type'],
                    'content_html' => (string) $payload['content_html'],
                    'sequence_no' => (int) $payload['sequence_no'],
                    'max_point' => $payload['max_point'],
                    'reverse_scoring' => false,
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
            return $this->error(404, 'NOT_FOUND', 'Template Psikologi V1 hanya tersedia dalam format Word DOCX.');
        if (!class_exists(ZipArchive::class)) return $this->error(503, 'DEPENDENCY_MISSING', 'Ekstensi PHP zip diperlukan.');

        $contextLines = [
            'PANDUAN IMPOR BUTIR INSTRUMEN PSIKOLOGI',
            'Isi satu baris untuk setiap butir. Jangan mengubah judul kolom.',
            'Pilihan Jawaban: satu pilihan per baris, contoh A. Pernyataan.',
            'Pedoman Skor MATRIX: isi tabel visual pada setiap butir, satu baris untuk setiap kombinasi opsi × dimensi; duplikasi baris dimensi untuk setiap opsi dan jangan membuat tuple ganda.',
            'Alokasi Dimensi: isi bobot pada tabel dimensi; total bobot harus 100%.',
            'Nilai matriks ditetapkan penyusun instrumen; sistem tidak menebak nilai psikometri.',
        ];
        $templateRows = [];
        $filename = 'template_import_instrumen_psikologi.docx';

        if ($versionId !== null) {
            if ($versionId < 1) return $this->error(422, 'VALIDATION_FAILED', 'Versi instrumen tidak valid.');
            $db = Database::connect();
            $version = $db->table('psych_instrument_version AS v')
                ->select('v.id, v.version_no, v.version_label, v.status, v.locked_at, v.scoring_model, v.config_json, i.nama, i.category')
                ->join('psych_instrument AS i', 'i.id = v.psych_instrument_id')
                ->where('v.id', $versionId)->get()->getRowArray();
            if ($version === null) return $this->error(404, 'NOT_FOUND', 'Versi instrumen tidak ditemukan.');
            if ($version['status'] !== 'DRAFT' || $version['locked_at'] !== null)
                return $this->error(423, 'VERSION_LOCKED', 'Template hanya dapat dibuat dari versi DRAFT yang belum terkunci.');
            $versionConfig = json_decode((string) ($version['config_json'] ?? ''), true);
            $hasAssignedItems = (int) $db->table('psych_version_item')
                ->where('psych_instrument_version_id', $versionId)->countAllResults() > 0;
            if (($versionConfig['scoring']['model_confirmed'] ?? false) !== true && !$hasAssignedItems)
                return $this->error(409, 'SCORING_MODEL_NOT_CONFIRMED', 'Pilih dan simpan model penskoran sebelum mengunduh template Word.');

            $sections = $db->table('psych_section')->select('id, section_key, name, section_type, response_mode, instructions_html, sort_order, metadata_json')
                ->where('psych_instrument_version_id', $versionId)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')
                ->get()->getResultArray();
            $dimensions = $db->table('psych_version_dimension AS v')
                ->select('v.dimension_code_snapshot, v.dimension_name_snapshot, d.code AS master_code, d.name AS master_name')
                ->join('psych_dimension AS d', 'd.id = v.psych_dimension_id')
                ->where('v.psych_instrument_version_id', $versionId)->orderBy('v.sort_order', 'ASC')
                ->get()->getResultArray();
            foreach ($dimensions as &$dimension) {
                $dimension['code'] = trim((string) ($dimension['dimension_code_snapshot'] ?? '')) ?: (string) $dimension['master_code'];
                $dimension['name'] = trim((string) ($dimension['dimension_name_snapshot'] ?? '')) ?: (string) $dimension['master_name'];
                unset($dimension['dimension_code_snapshot'], $dimension['dimension_name_snapshot'], $dimension['master_code'], $dimension['master_name']);
            }
            unset($dimension);
            if (!$sections || !$dimensions)
                return $this->error(422, 'AUTHORING_INCOMPLETE', 'Lengkapi minimal satu Bagian dan satu Dimensi sebelum mengunduh template.');

            $contextLines[] = 'Instrumen: ' . (string) $version['nama'];
            $contextLines[] = 'Kategori: ' . (string) $version['category'];
            $contextLines[] = 'Versi: ' . (string) $version['version_label'] . ' (v' . (int) $version['version_no'] . ')';
            $contextLines[] = 'Model penskoran: ' . (string) $version['scoring_model'];
            if ($version['scoring_model'] === 'MANUAL') {
                $contextLines[] = 'Model MANUAL: kolom Pedoman Skor MATRIX tidak digunakan; isi Alokasi Dimensi sesuai mekanisme penilaian instrumen.';
            } else {
                $contextLines[] = 'Model MATRIX: isi tabel Pedoman Skor visual pada setiap butir objektif, satu baris untuk setiap kombinasi opsi × dimensi.';
                $contextLines[] = 'Untuk butir Teks/isian, biarkan Pilihan Jawaban dan Pedoman Skor kosong.';
            }
            $hasMostLeast = false;
            foreach ($sections as $section) {
                if (strtoupper((string) $section['response_mode']) === 'MOST_LEAST') $hasMostLeast = true;
            }
            if ($version['scoring_model'] === 'MATRIX' && $hasMostLeast) {
                $contextLines[] = 'MOST_LEAST: gunakan role MOST, LEAST, atau IGNORE pada setiap pasangan opsi × dimensi yang diwajibkan.';
                $contextLines[] = 'Poin LEAST boleh negatif dan dijumlahkan langsung; jangan menghitung LEAST sebagai komplemen dan jangan mengubah role menjadi SELECT/IGNORE.';
            } elseif ($version['scoring_model'] === 'MATRIX') {
                $contextLines[] = 'MATRIX biasa: gunakan role SELECT, REVERSE, atau IGNORE sesuai tipe butir dan kebijakan penskoran.';
            }
            $contextLines[] = 'Dimensi versi:';
            foreach ($dimensions as $dimension) {
                $contextLines[] = strtoupper((string) $dimension['code']) . ' — ' . (string) $dimension['name'];
            }
            $contextLines[] = 'Baris yang sudah diisi Bagian, Tipe Respons, dan Urutan merupakan slot butir. Lengkapi Kode Item, Skor Maksimum, Pernyataan, Pilihan Jawaban, Pedoman Skor, dan Alokasi Dimensi sesuai kebutuhan.';
            $sequence = 0;
            $plannedTotal = 0;
            foreach ($sections as $section) {
                $metadata = json_decode((string) ($section['metadata_json'] ?? ''), true);
                $planned = max(1, min(200, (int) (is_array($metadata) ? ($metadata['planned_item_count'] ?? 5) : 5)));
                $actualCount = (int) $db->table('psych_version_item')->where('psych_section_id', (int) $section['id'])->countAllResults();
                $planned = max($planned, $actualCount);
                $plannedTotal += $planned;
                if ($plannedTotal > self::MAX_ROWS)
                    return $this->error(422, 'AUTHORING_INCOMPLETE', 'Total jumlah butir yang direncanakan melebihi 200.');
                $itemType = $section['section_type'] === 'WRITTEN' ? 'TEXT' : strtoupper((string) $section['response_mode']);
                if (!in_array($itemType, ['SINGLE_CHOICE', 'MULTIPLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE', 'MOST_LEAST', 'TEXT'], true))
                    return $this->error(422, 'AUTHORING_INCOMPLETE', 'Cara menjawab pada Bagian ' . $section['name'] . ' belum didukung template.');
                $contextLines[] = 'BAGIAN ' . (string) $section['name'] . ' (urutan ' . (int) $section['sort_order'] . ')';
                $instructionText = trim(html_entity_decode(strip_tags((string) ($section['instructions_html'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($instructionText !== '') {
                    foreach (preg_split('/\\R/u', $instructionText) ?: [] as $instructionLine) {
                        $instructionLine = trim($instructionLine);
                        if ($instructionLine !== '') $contextLines[] = 'Petunjuk: ' . $instructionLine;
                    }
                }
                $contextLines[] = 'Kode bagian: ' . (string) $section['section_key']
                    . ' — tipe respons: ' . $itemType . ' — rencana: ' . $planned . ' butir.';
                for ($slot = 0; $slot < $planned; $slot++) {
                    $sequence++;
                    $templateRows[] = [
                        'values' => [
                            (string) $section['section_key'],
                            'ITM-' . strtoupper(substr(hash('sha256', (string) $section['section_key']), 0, 12)) . '-' . sprintf('%03d', $slot + 1),
                            $itemType,
                            (string) $sequence,
                            '',
                            '',
                            '',
                            '',
                            '',
                        ],
                        'matrix_dimensions' => $version['scoring_model'] === 'MATRIX' && $itemType !== 'TEXT' ? $dimensions : [],
                        'allocation_dimensions' => $dimensions,
                        'matrix_role_header' => $itemType === 'MOST_LEAST'
                            ? 'Peran (MOST / LEAST / IGNORE)' : 'Peran (SELECT / REVERSE / IGNORE)',
                    ];
                }
            }
            $filename = 'template_import_instrumen_psikologi_v' . (int) $version['version_no'] . '.docx';
        }

        $path = tempnam(sys_get_temp_dir(), 'psych_import_');
        if ($path === false) return $this->error(500, 'TEMPLATE_FAILED', 'Template tidak dapat dibuat.');
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true)
                throw new RuntimeException('Arsip template tidak dapat dibuat.');
            $escape = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
            $paragraphXml = '';
            foreach ($contextLines as $line) {
                $paragraphXml .= '<w:p><w:r><w:t xml:space="preserve">' . $escape($line) . '</w:t></w:r></w:p>';
            }
            $columnWidths = [900, 1000, 1100, 600, 800, 2500, 1600, 4000, 1800];
            $gridXml = '';
            foreach ($columnWidths as $width) $gridXml .= '<w:gridCol w:w="' . $width . '"/>';
            $headerCells = '';
            foreach (self::HEADERS as $index => $header) {
                $width = $columnWidths[$index];
                $headerCells .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/></w:tcPr>'
                    . '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>' . $escape($header) . '</w:t></w:r></w:p></w:tc>';
            }
            $buildNestedTable = static function (array $headers, array $rows, array $widths) use ($escape): string {
                $grid = '';
                foreach ($widths as $width) $grid .= '<w:gridCol w:w="' . $width . '"/>';
                $headerCells = '';
                foreach ($headers as $index => $header) {
                    $width = $widths[$index];
                    $headerCells .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/></w:tcPr>'
                        . '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>' . $escape($header) . '</w:t></w:r></w:p></w:tc>';
                }
                $body = '';
                foreach ($rows as $row) {
                    $cells = '';
                    foreach ($row as $index => $value) {
                        $width = $widths[$index];
                        $cells .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/></w:tcPr>'
                            . '<w:p><w:r><w:t xml:space="preserve">' . $escape((string) $value) . '</w:t></w:r></w:p></w:tc>';
                    }
                    $body .= '<w:tr>' . $cells . '</w:tr>';
                }
                return '<w:tbl><w:tblPr/><w:tblGrid>' . $grid . '</w:tblGrid>'
                    . '<w:tr><w:trPr><w:tblHeader w:val="true"/></w:trPr>' . $headerCells . '</w:tr>'
                    . $body . '</w:tbl>';
            };
            $rowsXml = '';
            foreach ($templateRows as $row) {
                $values = $row['values'];
                $cells = '';
                foreach ($values as $index => $value) {
                    $width = $columnWidths[$index];
                    $nested = '';
                    if ($index === 7 && !empty($row['matrix_dimensions'])) {
                        $matrixRows = [];
                        foreach ($row['matrix_dimensions'] as $dimension) {
                            $matrixRows[] = ['', (string) $dimension['code'], '', ''];
                        }
                        $nested = $buildNestedTable(
                            ['Kode Opsi', 'Kode Dimensi', $row['matrix_role_header'], 'Poin'],
                            $matrixRows,
                            [900, 1000, 1300, 800]
                        );
                    } elseif ($index === 8 && !empty($row['allocation_dimensions'])) {
                        $allocationRows = [];
                        foreach ($row['allocation_dimensions'] as $dimension) {
                            $allocationRows[] = [(string) $dimension['code'], ''];
                        }
                        $nested = $buildNestedTable(['Kode Dimensi', 'Bobot (%)'], $allocationRows, [900, 900]);
                    }
                    $cellContent = $nested !== ''
                        ? '<w:p/>' . $nested . '<w:p/>'
                        : '<w:p><w:r><w:t xml:space="preserve">' . $escape((string) $value) . '</w:t></w:r></w:p>';
                    $cells .= '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/></w:tcPr>'
                        . $cellContent . '</w:tc>';
                }
                $rowsXml .= '<w:tr>' . $cells . '</w:tr>';
            }
            $sectionProperties = '<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
                . '<w:pgMar w:top="600" w:right="600" w:bottom="600" w:left="600" w:header="300" w:footer="300" w:gutter="0"/>'
                . '</w:sectPr>';
            $doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
                . $paragraphXml
                . '<w:tbl><w:tblPr/><w:tblGrid>' . $gridXml . '</w:tblGrid>'
                . '<w:tr><w:trPr><w:tblHeader w:val="true"/></w:trPr>' . $headerCells . '</w:tr>'
                . $rowsXml . '</w:tbl>' . $sectionProperties . '</w:body></w:document>';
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
            $zip->close();
            $content = file_get_contents($path);
            if ($content === false) throw new RuntimeException('Template tidak dapat dibaca.');
            $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            return ['ok' => true, 'status' => 200, 'data' => compact('content', 'filename', 'mime')];
        } catch (Throwable $e) {
            $zip->close();
            log_message('error', 'Psychology import template failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(500, 'TEMPLATE_FAILED', 'Template tidak dapat dibuat.');
        } finally {
            @unlink($path);
        }
    }

    public function templateForVersion(int $versionId): array
    {
        return $this->template('docx', $versionId);
    }

    private function parseOffice(string $path, string $extension, array $actor, array &$mediaIds): array
    {
        if (!extension_loaded('zip') || !extension_loaded('dom'))
            throw new RuntimeException('Ekstensi PHP zip dan DOM diperlukan.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('File Office tidak valid.');
        try {
            if ($zip->numFiles > 250) throw new RuntimeException('Dokumen terlalu kompleks.');
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $entryName = (string) ($entry['name'] ?? '');
                $total += (int) ($entry['size'] ?? 0);
                if ($total > self::MAX_UNCOMPRESSED) throw new RuntimeException('Ukuran hasil ekstraksi melebihi batas.');
                $normalizedEntry = strtolower(str_replace('\\', '/', $entryName));
                if (str_contains($normalizedEntry, '..')
                    || str_starts_with($normalizedEntry, '/')
                    || preg_match('/^[a-z]:/i', $normalizedEntry)
                    || str_contains($normalizedEntry, 'vbaproject')
                    || str_contains($normalizedEntry, '/embeddings/')
                    || str_contains($normalizedEntry, '/activex/')
                    || str_starts_with($normalizedEntry, 'word/embeddings/')) {
                    throw new RuntimeException('Path traversal, makro, atau objek tertanam tidak didukung.');
                }
                if (strtolower($entryName) === '[content_types].xml') {
                    $contentTypes = $zip->getFromIndex($i);
                    if (is_string($contentTypes) && preg_match('/macroEnabled|vbaProject|oleObject|activeX/i', $contentTypes)) {
                        throw new RuntimeException('Dokumen bermakro atau berisi objek tertanam tidak didukung.');
                    }
                }
                if (preg_match('~^word/(?!document\\.xml$).+\\.xml$~i', $entryName)) {
                    $partXml = $zip->getFromIndex($i);
                    if (is_string($partXml) && preg_match('/<(?:[A-Za-z0-9_]+:)?(?:blip|imagedata)\\b/i', $partXml)) {
                        throw new RuntimeException('Gambar DOCX hanya boleh ditempatkan pada kolom Pernyataan.');
                    }
                }
                if (str_ends_with(strtolower($entryName), '.rels')) {
                    $rel = $zip->getFromIndex($i);
                    if (is_string($rel) && (
                        preg_match("~TargetMode\s*=\s*['\"]External['\"]~i", $rel)
                        || preg_match("~Target\s*=\s*['\"](?:[a-z][a-z0-9+.-]*:|//)~i", $rel)
                    )) {
                        throw new RuntimeException('Relasi eksternal Office tidak didukung.');
                    }
                }
            }
            if ($extension !== 'docx') throw new RuntimeException('Psikologi V1 hanya menerima dokumen Word DOCX.');
            $imageMap = $this->extractDocxImages($zip, $actor, $mediaIds);
            return $this->parseDocx($zip, $imageMap);
        } catch (Throwable $e) {
            $this->discardMediaIds($mediaIds);
            $mediaIds = [];
            throw $e;
        } finally {
            $zip->close();
        }
    }

    private function extractDocxImages(ZipArchive $zip, array $actor, array &$mediaIds): array
    {
        $documentXml = $zip->getFromName('word/document.xml');
        if ($documentXml === false) throw new RuntimeException('Konten DOCX tidak ditemukan.');
        $documentXPath = new DOMXPath($this->xmlDocument($documentXml));
        $blips = $documentXPath->query('//*[local-name()="blip"]');
        if ($documentXPath->query('//*[local-name()="imagedata"]')->length > 0)
            throw new RuntimeException('Format gambar lama/VML tidak didukung. Sisipkan gambar sebagai gambar Word biasa.');
        if ($blips->length < 1) return [];
        if ($blips->length > 20) throw new RuntimeException('Maksimal 20 gambar dalam satu dokumen.');

        $usedRelationships = [];
        foreach ($blips as $blip) {
            $relationshipId = $blip->getAttributeNS(
                'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                'embed'
            );
            if ($relationshipId === '') throw new RuntimeException('Relasi gambar DOCX tidak lengkap.');
            $usedRelationships[$relationshipId] = true;
        }

        $relationshipsXml = $zip->getFromName('word/_rels/document.xml.rels');
        if ($relationshipsXml === false) throw new RuntimeException('Daftar relasi gambar DOCX tidak ditemukan.');
        $relationshipsXPath = new DOMXPath($this->xmlDocument($relationshipsXml));
        $relationshipMap = [];
        foreach ($relationshipsXPath->query('//*[local-name()="Relationship"]') as $relationship) {
            $id = $relationship->getAttribute('Id');
            if (!isset($usedRelationships[$id])) continue;
            $type = $relationship->getAttribute('Type');
            $target = $relationship->getAttribute('Target');
            $targetMode = strtolower($relationship->getAttribute('TargetMode'));
            if ($targetMode === 'external' || !str_ends_with($type, '/image') || $target === '')
                throw new RuntimeException('Relasi gambar eksternal atau tidak valid ditolak.');
            $target = str_replace('\\', '/', $target);
            $entryName = str_starts_with($target, '/') ? ltrim($target, '/') : 'word/' . ltrim($target, '/');
            if (!preg_match('~^word/media/[A-Za-z0-9._-]+$~D', $entryName)
                || str_contains($entryName, '..')
                || !preg_match('/\\.(?:jpe?g|png|webp)$/iD', $entryName)) {
                throw new RuntimeException('Lokasi gambar DOCX berada di luar folder media yang diizinkan.');
            }
            $relationshipMap[$id] = $entryName;
        }
        if (count($relationshipMap) !== count($usedRelationships))
            throw new RuntimeException('Salah satu relasi gambar DOCX tidak ditemukan.');

        $assetByTarget = [];
        $imageMap = [];
        $totalImageBytes = 0;
        $mediaService = new QuestionMediaService();
        foreach (array_keys($usedRelationships) as $relationshipId) {
            $entryName = $relationshipMap[$relationshipId];
            if (!isset($assetByTarget[$entryName])) {
                $bytes = $zip->getFromName($entryName);
                if (!is_string($bytes) || $bytes === '') throw new RuntimeException('Data gambar DOCX tidak dapat dibaca.');
                $size = strlen($bytes);
                if ($size > 5 * 1024 * 1024) throw new RuntimeException('Setiap gambar maksimal 5 MB.');
                $totalImageBytes += $size;
                if ($totalImageBytes > 10 * 1024 * 1024) throw new RuntimeException('Total ukuran gambar maksimal 10 MB.');
                $assetId = $mediaService->importImage($bytes, (int) ($actor['user_id'] ?? 0));
                $assetByTarget[$entryName] = $assetId;
                $mediaIds[] = $assetId;
            }
            $imageMap[$relationshipId] = $assetByTarget[$entryName];
        }
        return $imageMap;
    }

    private function parseDocx(ZipArchive $zip, array $imageMap = []): array
    {
        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false) throw new RuntimeException('Konten DOCX tidak ditemukan.');
        $xp = new DOMXPath($this->xmlDocument($xml));
        if ($xp->query('//*[local-name()="object" or local-name()="OLEObject" or local-name()="altChunk" or local-name()="oMath" or local-name()="oMathPara" or local-name()="ins" or local-name()="del" or local-name()="sdt" or local-name()="txbxContent"]')->length > 0) {
            throw new RuntimeException('Objek tertanam, Equation Word/OMML, text box, content control, dan Track Changes belum didukung pada template Psikologi V1.');
        }
        $tables = $xp->query('//*[local-name()="body"]/*[local-name()="tbl"]');
        if ($tables->length !== 1) throw new RuntimeException('DOCX harus memiliki tepat satu tabel data impor.');
        $table = $tables->item(0);
        if ($xp->query('//*[local-name()="blip"]')->length !== $xp->query('.//*[local-name()="blip"]', $table)->length)
            throw new RuntimeException('Gambar hanya boleh ditempatkan pada tabel butir, bukan header atau area lain dokumen.');

        $rows = [];
        $nestedRowsTotal = 0;
        foreach ($xp->query('./*[local-name()="tr"]', $table) as $tr) {
            $isHeaderRow = $rows === [];
            $cells = [];
            $cellIndex = 0;
            foreach ($xp->query('./*[local-name()="tc"]', $tr) as $tc) {
                $paragraphs = [];
                foreach ($xp->query('./*[local-name()="p"]', $tc) as $paragraph) {
                    if ($cellIndex === 5 && !$isHeaderRow) {
                        $html = $this->docxParagraphHtml($paragraph, $xp);
                        if ($html !== '') $paragraphs[] = $html;
                    } else {
                        $text = '';
                        foreach ($xp->query('.//*[local-name()="t"]', $paragraph) as $part) $text .= $part->textContent;
                        if (trim($text) !== '') $paragraphs[] = trim($text);
                    }
                }
                $images = $xp->query('.//*[local-name()="blip"]', $tc);
                if ($images->length > 0 && ($cellIndex !== 5 || $isHeaderRow))
                    throw new RuntimeException('Gambar DOCX hanya boleh ditempatkan pada kolom Pernyataan.');
                foreach ($images as $image) {
                    $relationshipId = $image->getAttributeNS(
                        'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                        'embed'
                    );
                    if (!isset($imageMap[$relationshipId]))
                        throw new RuntimeException('Referensi gambar DOCX tidak dapat dipetakan.');
                    $paragraphs[] = '<p>[[media:' . (int) $imageMap[$relationshipId] . ']]</p>';
                }
                if ($cellIndex === 5) {
                    foreach ($xp->query('./*[local-name()="tbl"]', $tc) as $statementTable) {
                        $paragraphs[] = $this->docxTableHtml($statementTable, $xp);
                    }
                }
                if (in_array($cellIndex, [7, 8], true)) {
                    foreach ($xp->query('./*[local-name()="tbl"]', $tc) as $nestedTable) {
                        $nestedRowIndex = 0;
                        foreach ($xp->query('./*[local-name()="tr"]', $nestedTable) as $nestedRow) {
                            if ($nestedRowIndex++ === 0) continue;
                            if (++$nestedRowsTotal > 20000) throw new RuntimeException('Jumlah baris matriks Word melebihi batas keamanan.');
                            $nestedValues = [];
                            foreach ($xp->query('./*[local-name()="tc"]', $nestedRow) as $nestedCell) {
                                $nestedText = '';
                                foreach ($xp->query('.//*[local-name()="t"]', $nestedCell) as $part) {
                                    $nestedText .= $part->textContent;
                                }
                                $nestedValues[] = trim($nestedText);
                            }
                            if ($cellIndex === 7) {
                                if (count($nestedValues) !== 4) throw new RuntimeException('Tabel Pedoman Skor harus memiliki empat kolom.');
                                if ($nestedValues[0] === '') continue;
                            } else {
                                if (count($nestedValues) !== 2) throw new RuntimeException('Tabel Alokasi Dimensi harus memiliki dua kolom.');
                                if ($nestedValues[0] === '' || $nestedValues[1] === '') continue;
                            }
                            $paragraphs[] = implode(' | ', $nestedValues);
                        }
                    }
                }
                $cells[] = $cellIndex === 5 ? implode('', $paragraphs) : implode("\n", $paragraphs);
                $cellIndex++;
            }
            $rows[] = $cells;
            if (count($rows) > self::MAX_ROWS + 1) throw new RuntimeException('Maksimal 200 item per file.');
        }
        $context = $this->parseDocxContext($xp);
        $items = $this->rowsToPayload($rows, true);
        foreach ($items as &$item) $item['payload']['__document_context'] = $context;
        unset($item);
        return $items;
    }

    private function parseDocxContext(DOMXPath $xp): array
    {
        $lines = [];
        foreach ($xp->query('//*[local-name()="body"]/*[local-name()="p"]') as $paragraph) {
            $text = '';
            foreach ($xp->query('.//*[local-name()="t"]', $paragraph) as $part) $text .= $part->textContent;
            $text = trim($text);
            if ($text !== '') $lines[] = $text;
        }
        $context = ['instrument' => '', 'category' => '', 'version_label' => '', 'version_no' => 0,
            'scoring_model' => '', 'sections' => [], 'duplicate_sections' => []];
        foreach ($lines as $line) {
            if (preg_match('/^Instrumen:\\s*(.+)$/u', $line, $m)) $context['instrument'] = trim($m[1]);
            elseif (preg_match('/^Kategori:\\s*(.+)$/u', $line, $m)) $context['category'] = trim($m[1]);
            elseif (preg_match('/^Versi:\\s*(.*?)\\s*\\(v(\\d+)\\)$/u', $line, $m)) {
                $context['version_label'] = trim($m[1]); $context['version_no'] = (int) $m[2];
            } elseif (preg_match('/^Model penskoran:\\s*(MATRIX|MANUAL)$/i', $line, $m)) {
                $context['scoring_model'] = strtoupper($m[1]);
            } elseif (preg_match('/^Kode bagian:\\s*([A-Za-z0-9._:-]{1,64})\\s*[—-]\\s*tipe respons:\\s*([A-Z_]+)\\s*[—-]\\s*rencana:\\s*(\\d+)\\s*butir\\.?$/iu', $line, $m)) {
                if (isset($context['sections'][$m[1]])) $context['duplicate_sections'][] = $m[1];
                $context['sections'][$m[1]] = ['item_type' => strtoupper($m[2]), 'planned_count' => (int) $m[3]];
            }
        }
        return $context;
    }

    private function docxParagraphHtml(DOMElement $paragraph, DOMXPath $xp): string
    {
        $rtl = $xp->query('./*[local-name()="pPr"]/*[local-name()="bidi"]', $paragraph)->length > 0;
        $content = '';
        foreach ($paragraph->childNodes as $child) {
            if (!$child instanceof DOMElement) continue;
            if ($child->localName === 'r') {
                $content .= $this->docxRunHtml($child, $xp);
            } elseif ($child->localName === 'hyperlink') {
                foreach ($child->childNodes as $linkChild) {
                    if ($linkChild instanceof DOMElement && $linkChild->localName === 'r') {
                        $content .= $this->docxRunHtml($linkChild, $xp);
                    }
                }
            }
        }
        if ($content === '') return '';
        return '<p' . ($rtl ? ' dir="rtl"' : '') . '>' . $content . '</p>';
    }

    private function docxRunHtml(DOMElement $run, DOMXPath $xp): string
    {
        $properties = $xp->query('./*[local-name()="rPr"]', $run)->item(0);
        $enabled = static function (string $name) use ($xp, $properties): bool {
            if (!$properties instanceof DOMElement) return false;
            $node = $xp->query('./*[local-name()="' . $name . '"]', $properties)->item(0);
            if (!$node instanceof DOMElement) return false;
            return !in_array(strtolower($node->getAttribute('val')), ['0', 'false', 'off', 'none'], true);
        };

        $content = '';
        foreach ($run->childNodes as $child) {
            if (!$child instanceof DOMElement) continue;
            if ($child->localName === 't') {
                $content .= htmlspecialchars($child->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif (in_array($child->localName, ['br', 'cr'], true)) {
                $content .= '<br>';
            } elseif ($child->localName === 'tab') {
                $content .= '&nbsp;&nbsp;&nbsp;&nbsp;';
            }
        }
        if ($content === '') return '';
        if ($enabled('rtl')) $content = '<span dir="rtl">' . $content . '</span>';
        if ($properties instanceof DOMElement) {
            $vertical = $xp->query('./*[local-name()="vertAlign"]', $properties)->item(0);
            if ($vertical instanceof DOMElement) {
                $alignment = strtolower($vertical->getAttribute('val'));
                if ($alignment === 'superscript') $content = '<sup>' . $content . '</sup>';
                elseif ($alignment === 'subscript') $content = '<sub>' . $content . '</sub>';
            }
        }
        if ($enabled('u')) $content = '<u>' . $content . '</u>';
        if ($enabled('i')) $content = '<em>' . $content . '</em>';
        if ($enabled('b')) $content = '<strong>' . $content . '</strong>';
        return $content;
    }

    private function docxTableHtml(DOMElement $table, DOMXPath $xp): string
    {
        $html = '<table><tbody>';
        foreach ($xp->query('./*[local-name()="tr"]', $table) as $row) {
            $html .= '<tr>';
            foreach ($xp->query('./*[local-name()="tc"]', $row) as $cell) {
                $cellHtml = '';
                foreach ($xp->query('./*[local-name()="p"]', $cell) as $paragraph) {
                    $cellHtml .= $this->docxParagraphHtml($paragraph, $xp);
                }
                $html .= '<td>' . ($cellHtml !== '' ? $cellHtml : '&nbsp;') . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table>';
    }

    private function discardMediaIds(array $mediaIds): void
    {
        if (!$mediaIds) return;
        $service = new QuestionMediaService();
        foreach (array_unique(array_map('intval', $mediaIds)) as $mediaId) {
            try { $service->discardImport($mediaId); }
            catch (Throwable $e) {
                log_message('warning', 'Pembersihan media staging Psikologi dilewati: {message}', ['message' => $e->getMessage()]);
            }
        }
    }

    private function rowsToPayload(array $rows, bool $allowRichStatement = false): array
    {
        if (!$rows || count($rows[0]) !== count(self::HEADERS)
            || array_map(static fn($value) => mb_strtolower(trim((string) $value), 'UTF-8'), $rows[0]) !== array_map('mb_strtolower', self::HEADERS))
            throw new RuntimeException('Header tabel Word tidak sesuai template Panduan Impor Psikologi.');
        $result = [];
        foreach (array_slice($rows, 1) as $index => $values) {
            if (count($values) > count(self::HEADERS)
                && array_filter(array_slice($values, count(self::HEADERS)), static fn($value) => trim((string) $value) !== ''))
                throw new RuntimeException('Kolom tambahan pada tabel tidak didukung (baris ' . ($index + 2) . ').');
            $values = array_pad(array_slice($values, 0, count(self::HEADERS)), count(self::HEADERS), '');
            if (!array_filter($values, static fn($value) => trim((string) $value) !== '')) continue;
            $data = array_combine(self::HEADERS, $values);
            $options = [];
            foreach (preg_split('/\R/u', trim((string) $data['Pilihan Jawaban'])) as $line) {
                if (trim($line) === '') continue;
                if (!preg_match('/^([A-Za-z0-9_-]{1,32})[.)|:]\s*(.+)$/u', trim($line), $match))
                    throw new RuntimeException('Pilihan jawaban baris ' . ($index + 2) . ' harus ditulis per baris, contoh: A. Teks pilihan.');
                $options[] = ['option_key' => strtoupper($match[1]), 'content_html' => $this->safeTextHtml($match[2])];
            }
            $scoreMap = [];
            foreach (preg_split('/\R/u', trim((string) $data['Pedoman Skor'])) as $line) {
                if (trim($line) === '') continue;
                $parts = array_map('trim', explode('|', $line));
                if (count($parts) !== 4 || !is_numeric($parts[3]))
                    throw new RuntimeException('Pedoman skor baris ' . ($index + 2) . ' gunakan format: KODE_OPSI | KODE_DIMENSI | PERAN | POIN.');
                $scoreMap[] = ['option_key' => strtoupper($parts[0]), 'dimension_code' => strtoupper($parts[1]),
                    'response_role' => strtoupper($parts[2]), 'points' => (float) $parts[3]];
            }
            $dimensionMap = [];
            foreach (preg_split('/\R/u', trim((string) $data['Alokasi Dimensi'])) as $line) {
                if (trim($line) === '') continue;
                $parts = array_map('trim', explode('|', $line));
                if (count($parts) !== 2 || !is_numeric($parts[1]))
                    throw new RuntimeException('Alokasi dimensi baris ' . ($index + 2) . ' gunakan format: KODE_DIMENSI | PERSENTASE.');
                $dimensionMap[] = ['dimension_code' => strtoupper($parts[0]), 'weight_percent' => (float) $parts[1]];
            }
            $payload = [
                'section_key' => trim((string) $data['Bagian']), 'stable_key' => trim((string) $data['Kode Item']),
                'item_type' => strtoupper(trim((string) $data['Tipe Respons'])), 'sequence_no' => trim((string) $data['Urutan']),
                'max_point' => trim((string) $data['Skor Maksimum']),
                'content_html' => $allowRichStatement ? (string) $data['Pernyataan'] : $this->safeTextHtml((string) $data['Pernyataan']),
                'options' => $options, 'score_map' => $scoreMap, 'dimension_map' => $dimensionMap,
            ];
            $result[] = ['row_no' => $index + 2, 'payload' => $payload];
            if (count($result) > self::MAX_ROWS) throw new RuntimeException('Maksimal 200 item per file.');
        }
        if (!$result) throw new RuntimeException('Tidak ada baris item pada file.');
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
