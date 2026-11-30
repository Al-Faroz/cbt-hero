-- CBT-HERO Phase 6D follow-up: add payload fingerprints to an existing Answer Sync ledger.
-- Apply AFTER CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql and BEFORE
-- deploying AnswerSyncService that requires payload_hash.
--
-- This ALTER is intentionally a one-time migration. If the column already exists,
-- do not run this file again. Existing ledger rows receive NULL because their
-- original answer payloads cannot be reconstructed reliably from the ledger.
-- The application fails closed for those legacy rows: it will not issue a
-- DUPLICATE_ACK without a verifiable fingerprint. New rows store SHA-256 hashes.

ALTER TABLE attempt_answer_mutations
  ADD COLUMN payload_hash CHAR(64) NULL AFTER server_revision;
