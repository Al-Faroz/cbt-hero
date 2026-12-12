-- CBT-HERO: Historical Result Snapshot / Official Pointer Diagnostics
-- READ ONLY. No UPDATE/INSERT/DELETE/ALTER statements.
-- Run after selecting the CBT-HERO database. Review every result set before any repair.
-- MySQL/MariaDB compatible; diagnostic only, not an automatic repair.

-- 1) FINAL root schedules whose FINISHED Attempts have no latest FINAL/COMPLETE snapshot,
--    wrong schedule/domain, missing final score, or mismatched finalization timestamp.
SELECT
    a.root_jadwal_id,
    a.id AS attempt_id,
    a.jadwal_id AS attempt_jadwal_id,
    a.peserta_kegiatan_id,
    a.status AS attempt_status,
    rs.id AS latest_snapshot_id,
    rs.snapshot_version,
    rs.result_type,
    rs.scoring_status,
    rs.is_final,
    rs.final_score,
    rs.finalized_at,
    root_j.results_finalized_at,
    CASE
        WHEN rs.id IS NULL THEN 'LATEST_SNAPSHOT_MISSING'
        WHEN rs.jadwal_id <> a.jadwal_id THEN 'SNAPSHOT_SCHEDULE_MISMATCH'
        WHEN rs.is_final <> 1 THEN 'LATEST_SNAPSHOT_NOT_FINAL'
        WHEN rs.scoring_status <> 'COMPLETE' THEN 'LATEST_SNAPSHOT_NOT_COMPLETE'
        WHEN rs.final_score IS NULL THEN 'FINAL_SCORE_NULL'
        WHEN rs.finalized_at IS NULL OR rs.finalized_at <> root_j.results_finalized_at THEN 'FINALIZED_AT_MISMATCH'
        WHEN rs.result_type <> CASE WHEN root_j.psych_instrument_id IS NULL THEN 'ACADEMIC' ELSE 'PSYCHOLOGY' END THEN 'RESULT_DOMAIN_MISMATCH'
        ELSE 'REVIEW'
    END AS issue
FROM attempt a
JOIN jadwal root_j ON root_j.id = a.root_jadwal_id
LEFT JOIN result_snapshot rs
    ON rs.attempt_id = a.id
   AND rs.snapshot_version = (
       SELECT MAX(rs2.snapshot_version)
       FROM result_snapshot rs2
       WHERE rs2.attempt_id = a.id
   )
WHERE root_j.results_finalized_at IS NOT NULL
  AND a.status = 'FINISHED'
  AND (
      rs.id IS NULL
      OR rs.jadwal_id <> a.jadwal_id
      OR rs.is_final <> 1
      OR rs.scoring_status <> 'COMPLETE'
      OR rs.final_score IS NULL
      OR rs.finalized_at IS NULL
      OR rs.finalized_at <> root_j.results_finalized_at
      OR rs.result_type <> CASE WHEN root_j.psych_instrument_id IS NULL THEN 'ACADEMIC' ELSE 'PSYCHOLOGY' END
  )
ORDER BY a.root_jadwal_id, a.peserta_kegiatan_id, a.id;

-- 2) Official pointers that do not point to the newest FINISHED Attempt and newest snapshot version.
SELECT
    op.root_jadwal_id,
    op.peserta_kegiatan_id,
    op.attempt_id AS pointer_attempt_id,
    op.result_snapshot_id AS pointer_snapshot_id,
    a.status AS pointed_attempt_status,
    rs.snapshot_version AS pointed_snapshot_version,
    newest_attempt.id AS expected_attempt_id,
    newest_snapshot.id AS expected_snapshot_id,
    newest_snapshot.snapshot_version AS expected_snapshot_version
FROM official_result_pointer op
LEFT JOIN attempt a ON a.id = op.attempt_id
LEFT JOIN result_snapshot rs ON rs.id = op.result_snapshot_id
LEFT JOIN attempt newest_attempt
    ON newest_attempt.id = (
        SELECT MAX(a2.id)
        FROM attempt a2
        WHERE a2.root_jadwal_id = op.root_jadwal_id
          AND a2.peserta_kegiatan_id = op.peserta_kegiatan_id
          AND a2.status = 'FINISHED'
    )
LEFT JOIN result_snapshot newest_snapshot
    ON newest_snapshot.id = (
        SELECT rs2.id
        FROM result_snapshot rs2
        WHERE rs2.attempt_id = newest_attempt.id
        ORDER BY rs2.snapshot_version DESC
        LIMIT 1
    )
WHERE a.id IS NULL
   OR rs.id IS NULL
   OR op.attempt_id <> newest_attempt.id
   OR op.result_snapshot_id <> newest_snapshot.id
ORDER BY op.root_jadwal_id, op.peserta_kegiatan_id;

-- 3) FINISHED Attempts in FINAL root groups that have no official pointer.
SELECT
    a.root_jadwal_id,
    a.peserta_kegiatan_id,
    MAX(a.id) AS expected_latest_attempt_id,
    COUNT(*) AS finished_attempt_count
FROM attempt a
JOIN jadwal root_j ON root_j.id = a.root_jadwal_id
LEFT JOIN official_result_pointer op
    ON op.root_jadwal_id = a.root_jadwal_id
   AND op.peserta_kegiatan_id = a.peserta_kegiatan_id
WHERE root_j.results_finalized_at IS NOT NULL
  AND a.status = 'FINISHED'
  AND op.id IS NULL
GROUP BY a.root_jadwal_id, a.peserta_kegiatan_id
ORDER BY a.root_jadwal_id, a.peserta_kegiatan_id;

-- 4) Snapshot history with gaps, duplicate version anomalies, or multiple FINAL versions.
--    Duplicate versions are prevented by the unique key in a healthy schema.
SELECT
    rs.attempt_id,
    COUNT(*) AS snapshot_count,
    MIN(rs.snapshot_version) AS min_version,
    MAX(rs.snapshot_version) AS max_version,
    COUNT(DISTINCT rs.snapshot_version) AS distinct_versions,
    SUM(CASE WHEN rs.is_final = 1 THEN 1 ELSE 0 END) AS final_snapshot_count,
    SUM(CASE WHEN rs.is_final = 1 AND (
        rs.scoring_status <> 'COMPLETE' OR rs.final_score IS NULL OR rs.finalized_at IS NULL
    ) THEN 1 ELSE 0 END) AS invalid_final_snapshot_count
FROM result_snapshot rs
GROUP BY rs.attempt_id
HAVING MIN(rs.snapshot_version) <> 1
    OR COUNT(*) <> COUNT(DISTINCT rs.snapshot_version)
    OR MAX(rs.snapshot_version) <> COUNT(DISTINCT rs.snapshot_version)
    OR SUM(CASE WHEN rs.is_final = 1 THEN 1 ELSE 0 END) > 1
    OR SUM(CASE WHEN rs.is_final = 1 AND (
        rs.scoring_status <> 'COMPLETE' OR rs.final_score IS NULL OR rs.finalized_at IS NULL
    ) THEN 1 ELSE 0 END) > 0
ORDER BY rs.attempt_id;

-- 5) Root/Susulan context and Psychology instrument-version inconsistencies
--    across all FINISHED Attempts in FINAL groups.
SELECT
    a.root_jadwal_id,
    a.id AS attempt_id,
    a.jadwal_id AS attempt_jadwal_id,
    root_j.kegiatan_id AS root_kegiatan_id,
    attempt_j.kegiatan_id AS attempt_kegiatan_id,
    root_j.psych_instrument_id AS root_instrument_id,
    attempt_j.psych_instrument_id AS attempt_instrument_id,
    root_j.psych_instrument_version_id AS root_instrument_version_id,
    attempt_j.psych_instrument_version_id AS attempt_instrument_version_id,
    pk.peserta_id AS membership_participant_id,
    a.peserta_id AS attempt_participant_id,
    pk.kegiatan_id AS membership_kegiatan_id
FROM attempt a
JOIN jadwal root_j ON root_j.id = a.root_jadwal_id
LEFT JOIN jadwal attempt_j ON attempt_j.id = a.jadwal_id
LEFT JOIN peserta_kegiatan pk ON pk.id = a.peserta_kegiatan_id
WHERE root_j.results_finalized_at IS NOT NULL
  AND a.status = 'FINISHED'
  AND (
      root_j.jenis_jadwal <> 'MAIN'
      OR root_j.parent_jadwal_id IS NOT NULL
      OR attempt_j.id IS NULL
      OR attempt_j.kegiatan_id <> root_j.kegiatan_id
      OR (attempt_j.id <> root_j.id AND COALESCE(attempt_j.parent_jadwal_id, 0) <> root_j.id)
      OR pk.id IS NULL
      OR pk.peserta_id <> a.peserta_id
      OR pk.kegiatan_id <> root_j.kegiatan_id
      OR NOT (root_j.psych_instrument_id <=> attempt_j.psych_instrument_id)
      OR (
          root_j.psych_instrument_id IS NOT NULL
          AND NOT (root_j.psych_instrument_version_id <=> attempt_j.psych_instrument_version_id)
      )
  )
ORDER BY a.root_jadwal_id, a.id;

-- Interpretation:
-- Empty result sets mean no rows matched that diagnostic query; they do not replace
-- application/API, transaction, or concurrency tests.
-- Never auto-promote a provisional snapshot to FINAL and never change a pointer
-- without reviewing the underlying Attempt, scoring payload, and finalization audit.
