-- CBT-HERO Batch 5G — freeze Psychology dimension labels with instrument/result snapshots
-- Apply once after CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql
-- Existing rows are backfilled from the current master labels as a best-effort legacy snapshot.

ALTER TABLE psych_version_dimension
  ADD COLUMN dimension_code_snapshot VARCHAR(64) NULL AFTER psych_dimension_id,
  ADD COLUMN dimension_name_snapshot VARCHAR(180) NULL AFTER dimension_code_snapshot;

UPDATE psych_version_dimension AS vd
JOIN psych_dimension AS d ON d.id = vd.psych_dimension_id
SET vd.dimension_code_snapshot = d.code,
    vd.dimension_name_snapshot = d.name
WHERE vd.dimension_code_snapshot IS NULL OR vd.dimension_name_snapshot IS NULL;

ALTER TABLE psych_dimension_result
  ADD COLUMN dimension_code_snapshot VARCHAR(64) NULL AFTER psych_dimension_id,
  ADD COLUMN dimension_name_snapshot VARCHAR(180) NULL AFTER dimension_code_snapshot;

UPDATE psych_dimension_result AS dr
JOIN psych_dimension AS d ON d.id = dr.psych_dimension_id
SET dr.dimension_code_snapshot = d.code,
    dr.dimension_name_snapshot = d.name
WHERE dr.dimension_code_snapshot IS NULL OR dr.dimension_name_snapshot IS NULL;
