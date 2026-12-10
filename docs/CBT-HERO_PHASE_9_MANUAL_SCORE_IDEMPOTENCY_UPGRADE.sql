-- CBT-HERO Phase 9 — Manual Score Idempotency
-- Additive upgrade. Run once against the existing cbt_hero database.
-- Existing adjustment history is preserved: all new columns are nullable.
-- Preflight: confirm score_adjustment_log exists and the columns/index do not.

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'score_adjustment_log'
  AND COLUMN_NAME IN ('idempotency_key', 'payload_hash', 'result_snapshot_id');

SELECT INDEX_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'score_adjustment_log'
  AND INDEX_NAME = 'uq_score_adjustment_idempotency_key';

-- Apply only when preflight confirms these columns/index are absent.
ALTER TABLE score_adjustment_log
    ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER created_at,
    ADD COLUMN payload_hash CHAR(64) NULL AFTER idempotency_key,
    ADD COLUMN result_snapshot_id BIGINT UNSIGNED NULL AFTER payload_hash,
    ADD UNIQUE KEY uq_score_adjustment_idempotency_key (idempotency_key);

-- Postflight: expect the three columns and unique index above.
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'score_adjustment_log'
  AND COLUMN_NAME IN ('idempotency_key', 'payload_hash', 'result_snapshot_id')
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'score_adjustment_log'
  AND INDEX_NAME = 'uq_score_adjustment_idempotency_key'
ORDER BY SEQ_IN_INDEX;

-- Rollback (manual, only if reverting the application code):
-- ALTER TABLE score_adjustment_log
--   DROP INDEX uq_score_adjustment_idempotency_key,
--   DROP COLUMN result_snapshot_id,
--   DROP COLUMN payload_hash,
--   DROP COLUMN idempotency_key;
