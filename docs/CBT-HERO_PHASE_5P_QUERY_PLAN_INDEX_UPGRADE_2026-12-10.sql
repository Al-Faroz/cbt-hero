-- CBT-HERO — Query Plan Index Upgrade
-- Target: MariaDB 10.4+
-- Backup database before applying. This file changes schema (DDL).
-- Safe to re-run on MariaDB versions supporting ADD INDEX IF NOT EXISTS.

ALTER TABLE attempt
  ADD INDEX IF NOT EXISTS idx_attempt_root_status_membership
  (root_jadwal_id, status, peserta_kegiatan_id);

-- Verify:
SHOW INDEX FROM attempt
WHERE Key_name = 'idx_attempt_root_status_membership';
