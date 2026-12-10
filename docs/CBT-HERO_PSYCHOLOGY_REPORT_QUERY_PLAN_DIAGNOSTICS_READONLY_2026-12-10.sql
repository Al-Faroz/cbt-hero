-- CBT-HERO — Psychology Report Query Plan Diagnostics (READ ONLY)
-- Target: MariaDB 10.4+
-- Run after selecting database cbt_hero.
-- Replace the sample IDs below with a real Psychology MAIN Jadwal and snapshot IDs.
-- EXPLAIN does not execute the SELECT or mutate application data.

SET @root_jadwal_id := 1;
SET @snapshot_id := 1;
SET @instrument_version_id := 1;

-- 1) Confirm current relevant indexes.
SHOW INDEX FROM attempt;
SHOW INDEX FROM attempt_response;
SHOW INDEX FROM official_result_pointer;
SHOW INDEX FROM result_snapshot;
SHOW INDEX FROM psych_dimension_result;

-- 2) Missing official pointer guard used by PsychologyResultService.
EXPLAIN FORMAT=JSON
SELECT COUNT(*) AS missing_count
FROM attempt a
WHERE a.root_jadwal_id = @root_jadwal_id
  AND a.status = 'FINISHED'
  AND a.id = (
      SELECT MAX(a_latest.id)
      FROM attempt a_latest
      WHERE a_latest.root_jadwal_id = a.root_jadwal_id
        AND a_latest.peserta_kegiatan_id = a.peserta_kegiatan_id
        AND a_latest.status = 'FINISHED'
  )
  AND NOT EXISTS (
      SELECT 1
      FROM official_result_pointer op
      WHERE op.root_jadwal_id = a.root_jadwal_id
        AND op.peserta_kegiatan_id = a.peserta_kegiatan_id
        AND op.attempt_id = a.id
  );

-- 3) Pending psychology scoring queue lookup.
EXPLAIN FORMAT=JSON
SELECT ar.id AS response_id, a.id AS attempt_id, pai.sequence_no
FROM attempt_response ar
JOIN attempt a ON a.id = ar.attempt_id
JOIN jadwal attempt_j ON attempt_j.id = a.jadwal_id
JOIN prepared_assignment_item pai ON pai.id = ar.prepared_assignment_item_id
JOIN psych_item_revision pir ON pir.id = pai.psych_item_revision_id
WHERE a.root_jadwal_id = @root_jadwal_id
  AND a.status = 'FINISHED'
  AND attempt_j.psych_instrument_version_id = @instrument_version_id
  AND ar.scoring_state IN ('PENDING_MANUAL', 'NEEDS_REVIEW')
ORDER BY a.rombel_snapshot, a.nama_snapshot, pai.sequence_no
LIMIT 10001;

-- 4) Official pointer report rows.
EXPLAIN FORMAT=JSON
SELECT op.result_snapshot_id, op.attempt_id, a.rombel_snapshot, a.nama_snapshot,
       rs.snapshot_version, rs.final_score, rs.scoring_status
FROM official_result_pointer op
LEFT JOIN attempt a
  ON a.id = op.attempt_id
 AND a.root_jadwal_id = op.root_jadwal_id
LEFT JOIN result_snapshot rs
  ON rs.id = op.result_snapshot_id
 AND rs.attempt_id = op.attempt_id
WHERE op.root_jadwal_id = @root_jadwal_id
ORDER BY a.rombel_snapshot, a.nama_snapshot
LIMIT 50001;

-- 5) Dimension result retrieval shape.
-- Application binds a bounded list (maximum 500 snapshot IDs per batch).
EXPLAIN FORMAT=JSON
SELECT dr.result_snapshot_id, dr.psych_dimension_id, dr.raw_score,
       dr.normalized_score, dr.sort_order
FROM psych_dimension_result dr
WHERE dr.result_snapshot_id = @snapshot_id
ORDER BY dr.sort_order;

-- Interpretation:
-- * Check access_type, possible_keys, key, rows, filtered, and Extra.
-- * 'range'/'ref' or 'const' is generally expected for selective lookups.
-- * A filesort on the bounded report result can be acceptable; do not add
--   an index solely to remove a small bounded sort without measured evidence.
-- * Record server version, table row estimates, and full JSON output.
-- * EXPLAIN on an empty development database validates syntax/access path
--   only; it does not establish production-scale performance.
