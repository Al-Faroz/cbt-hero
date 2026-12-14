<?php

namespace App\Services;

/**
 * Shared normalized-item contract for Psychology Manual Editor and DOCX import.
 * The caller resolves dimension codes to immutable version dimension IDs.
 */
final class PsychologyItemContractValidator
{
    /**
     * @return list<string>
     */
    public static function validate(array $payload, array $section, array $dimensionIds, string $scoringModel): array
    {
        $errors = [];
        $model = strtoupper($scoringModel);
        $responseMode = strtoupper((string) ($section['response_mode'] ?? ''));
        $sectionType = strtoupper((string) ($section['section_type'] ?? ''));
        $itemType = strtoupper((string) ($payload['item_type'] ?? ''));
        $options = $payload['options'] ?? null;
        $scoreMap = $payload['score_map'] ?? null;
        $dimensionMap = $payload['dimension_map'] ?? null;
        $reverse = $payload['reverse_scoring'] ?? false;
        $maxPoint = $payload['max_point'] ?? null;

        if (!in_array($model, ['MATRIX', 'MANUAL'], true)) $errors[] = 'Model penskoran tidak valid.';
        if ($itemType !== $responseMode) $errors[] = 'Tipe butir harus sama dengan tipe respons Bagian.';
        if (!is_bool($reverse)) $errors[] = 'Status reverse scoring harus boolean.';
        if (!is_numeric($maxPoint) || !is_finite((float) $maxPoint) || (float) $maxPoint < 0) {
            $errors[] = 'Skor maksimum harus angka terbatas dan tidak negatif.';
        }
        if (!is_array($options) || !is_array($scoreMap) || !is_array($dimensionMap)) {
            $errors[] = 'Pilihan, pedoman skor, dan alokasi dimensi harus berupa daftar.';
            return $errors;
        }
        if ($reverse === true && $responseMode !== 'SINGLE_CHOICE') {
            $errors[] = 'Reverse scoring tingkat item hanya didukung pada respons pilihan tunggal.';
        }
        if ($itemType === 'MOST_LEAST' && $reverse === true) {
            $errors[] = 'MOST_LEAST tidak boleh menggunakan reverse scoring tingkat item.';
        }
        if ($itemType === 'MOST_LEAST' && $model !== 'MATRIX') {
            $errors[] = 'MOST_LEAST hanya didukung pada model penskoran MATRIX.';
        }

        $optionKeys = [];
        foreach ($options as $option) {
            if (!is_array($option)) {
                $errors[] = 'Format pilihan respons tidak valid.';
                continue;
            }
            $key = trim((string) ($option['option_key'] ?? ''));
            $content = trim((string) ($option['content_html'] ?? ''));
            $normalized = mb_strtolower($key, 'UTF-8');
            if ($key === '' || mb_strlen($key) > 64 || $content === '' || isset($optionKeys[$normalized])) {
                $errors[] = 'Setiap pilihan harus memiliki kode unik dan konten.';
            }
            $optionKeys[$normalized] = $key;
        }

        if ($sectionType === 'OBJECTIVE') {
            if (count($options) < 2) $errors[] = 'Butir objektif memerlukan minimal dua pilihan respons.';
        } elseif ($sectionType === 'WRITTEN') {
            if ($options !== []) $errors[] = 'Butir tertulis tidak menggunakan pilihan respons.';
            if ($scoreMap !== []) $errors[] = 'Butir tertulis tidak menggunakan matriks opsi × dimensi.';
        } else {
            $errors[] = 'Jenis Bagian tidak didukung.';
        }

        $expectedDimensions = array_values(array_unique(array_map('intval', $dimensionIds)));
        if (!$expectedDimensions) $errors[] = 'Versi instrumen belum memiliki dimensi.';
        $weights = [];
        $weightTotal = 0.0;
        foreach ($dimensionMap as $row) {
            if (!is_array($row)) {
                $errors[] = 'Alokasi dimensi tidak valid.';
                continue;
            }
            $dimensionId = filter_var($row['dimension_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $weight = $row['weight_percent'] ?? null;
            if (!is_int($dimensionId) || !in_array($dimensionId, $expectedDimensions, true)
                || !is_numeric($weight) || !is_finite((float) $weight) || (float) $weight < 0) {
                $errors[] = 'Alokasi harus memakai dimensi versi ini dan bobot non-negatif yang terbatas.';
                continue;
            }
            if (array_key_exists($dimensionId, $weights)) $errors[] = 'Dimensi pada alokasi tidak boleh duplikat.';
            $weights[$dimensionId] = (float) $weight;
            $weightTotal += (float) $weight;
        }
        sort($expectedDimensions);
        $actualDimensions = array_keys($weights);
        sort($actualDimensions);
        if ($actualDimensions !== $expectedDimensions) $errors[] = 'Alokasi harus mencakup setiap dimensi versi tepat satu kali.';
        if (abs($weightTotal - 100.0) > 0.001) $errors[] = 'Total alokasi dimensi harus tepat 100%.';

        if ($model === 'MANUAL') {
            if ($reverse === true) $errors[] = 'Model MANUAL tidak menggunakan reverse scoring otomatis.';
            if ($scoreMap !== []) $errors[] = 'Model MANUAL tidak menggunakan matriks skor MATRIX.';
            return array_values(array_unique($errors));
        }

        if ($sectionType === 'OBJECTIVE') {
            $expectedRoles = $responseMode === 'MOST_LEAST'
                ? ['MOST', 'LEAST', 'IGNORE'] : ($responseMode === 'SINGLE_CHOICE' ? ['SELECT', 'REVERSE', 'IGNORE'] : ['SELECT', 'IGNORE']);
            $tuples = []; $matrixRules = []; $dimensionScaleMaxima = [];
            foreach ($scoreMap as $row) {
                if (!is_array($row)) {
                    $errors[] = 'Baris matriks skor tidak valid.';
                    continue;
                }
                $key = trim((string) ($row['option_key'] ?? ''));
                $dimensionId = filter_var($row['dimension_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $role = strtoupper(trim((string) ($row['response_role'] ?? '')));
                $points = $row['points'] ?? null;
                $tuple = mb_strtolower($key, 'UTF-8') . ':' . (int) $dimensionId;
                if (!isset($optionKeys[mb_strtolower($key, 'UTF-8')])
                    || !is_int($dimensionId) || !in_array($dimensionId, $expectedDimensions, true)
                    || !in_array($role, $expectedRoles, true)
                    || ($role === 'REVERSE' && ($responseMode !== 'SINGLE_CHOICE' || $reverse === true))
                    || !is_numeric($points) || !is_finite((float) $points)
                    || ((float) $points < 0 && !($responseMode === 'MOST_LEAST' && $role === 'LEAST'))) {
                    $errors[] = 'Matriks skor memuat opsi, dimensi, peran, atau poin yang tidak valid.';
                    continue;
                }
                if (isset($tuples[$tuple])) $errors[] = 'Kombinasi opsi × dimensi pada matriks tidak boleh duplikat.';
                $tuples[$tuple] = true;
                $matrixRules[mb_strtolower($key, 'UTF-8')][$dimensionId][$role] = (float) $points;
                if ($role === 'SELECT') {
                    $dimensionScaleMaxima[$dimensionId] = max((float) ($dimensionScaleMaxima[$dimensionId] ?? 0), (float) $points);
                }
            }
            if ($model === 'MATRIX') {
                $expectedCount = count($optionKeys) * count($expectedDimensions);
                if (count($tuples) !== $expectedCount) {
                    $errors[] = 'Matriks harus memuat tepat satu baris untuk setiap kombinasi opsi × dimensi.';
                }
                $optionTotals = []; $optionRoleTotals = [];
                foreach (array_keys($optionKeys) as $optionKey) {
                    $optionTotals[$optionKey] = 0.0;
                    foreach ($expectedDimensions as $dimensionId) {
                        $rules = $matrixRules[$optionKey][$dimensionId] ?? [];
                        if ($responseMode === 'MOST_LEAST') {
                            foreach (['MOST', 'LEAST'] as $role) {
                                if (isset($rules[$role])) {
                                    $optionRoleTotals[$optionKey][$role] = (float) ($optionRoleTotals[$optionKey][$role] ?? 0) + $rules[$role];
                                }
                            }
                        } else {
                            $role = isset($rules['SELECT']) ? 'SELECT' : (isset($rules['REVERSE']) ? 'REVERSE' : 'IGNORE');
                            if ($role !== 'IGNORE') {
                                $points = (float) ($rules[$role] ?? 0);
                                if ($role === 'REVERSE') $points = max(0.0, (float) ($dimensionScaleMaxima[$dimensionId] ?? 0) - $points);
                                $optionTotals[$optionKey] += $points;
                            }
                        }
                    }
                }
                if ($responseMode === 'MOST_LEAST') {
                    foreach (array_keys($optionKeys) as $optionKey) {
                        if (!isset($optionRoleTotals[$optionKey]['MOST']) || !isset($optionRoleTotals[$optionKey]['LEAST'])) {
                            $errors[] = 'Setiap pilihan MOST_LEAST harus memiliki minimal satu peran MOST dan satu peran LEAST pada matriks.';
                        }
                    }
                    $theoreticalMax = 0.0;
                    foreach ($optionRoleTotals as $mostKey => $roles) foreach ($optionRoleTotals as $leastKey => $leastRoles) {
                        if ($mostKey === $leastKey) continue;
                        $theoreticalMax = max($theoreticalMax, (float) ($roles['MOST'] ?? 0) + (float) ($leastRoles['LEAST'] ?? 0));
                    }
                } elseif ($reverse === true) {
                    $scaleMaximum = array_sum($dimensionScaleMaxima);
                    $scores = array_values($optionTotals);
                    $theoreticalMax = $scores ? max(0.0, $scaleMaximum - min($scores)) : 0.0;
                } elseif (in_array($responseMode, ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)) {
                    $theoreticalMax = max([0.0, ...array_values($optionTotals)]);
                } else {
                    $theoreticalMax = array_sum(array_map(static fn($value) => max(0.0, $value), array_values($optionTotals)));
                }
                if (is_numeric($maxPoint) && abs($theoreticalMax - (float) $maxPoint) > 0.0001) {
                    $errors[] = 'Skor maksimum harus sama dengan skor maksimum teoretis matriks (' . $theoreticalMax . ').';
                }
            }
        } elseif ($scoreMap !== []) {
            $errors[] = 'Butir tertulis tidak menggunakan matriks opsi × dimensi.';
        }

        return array_values(array_unique($errors));
    }
}
