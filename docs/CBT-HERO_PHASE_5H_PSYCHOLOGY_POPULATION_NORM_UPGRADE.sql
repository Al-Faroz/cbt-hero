-- CBT-HERO Batch 5H-04B — immutable Psychology population key snapshot
-- Apply once after the Phase 5F and Phase 5G Psychology upgrades.
-- The key is derived only from peserta_kegiatan.rombel_snapshot (the class/cohort
-- snapshot already associated with the participant in this Kegiatan).
-- Normalization in the service: uppercase; runs of unsupported characters become
-- underscore; leading/trailing punctuation is removed. Empty/overlong values stay NULL.
-- Existing assignments are intentionally left NULL and become stale on next Preparation.

UPDATE psych_version_norm
SET norm_group = UPPER(TRIM(norm_group))
WHERE norm_group IS NOT NULL;

ALTER TABLE prepared_assignment
  ADD COLUMN psych_population_key_snapshot VARCHAR(64) NULL
    AFTER psych_instrument_version_id,
  ADD KEY idx_assignment_psych_population (psych_population_key_snapshot);
