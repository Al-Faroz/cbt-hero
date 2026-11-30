-- CBT-HERO Phase 6D: durable Answer Sync idempotency ledger
-- Apply once to the CBT-HERO database before deploying the matching application code.
-- Keeps ACK history beyond attempt_response.last_mutation_id (which stores only the latest mutation per item).

CREATE TABLE IF NOT EXISTS attempt_answer_mutations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attempt_id BIGINT UNSIGNED NOT NULL,
  mutation_id VARCHAR(100) NOT NULL,
  prepared_assignment_item_id BIGINT UNSIGNED NOT NULL,
  client_revision BIGINT UNSIGNED NOT NULL,
  server_revision BIGINT UNSIGNED NOT NULL,
  payload_hash CHAR(64) NOT NULL,
  accepted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attempt_answer_mutation (attempt_id, mutation_id),
  KEY idx_answer_mutation_item (attempt_id, prepared_assignment_item_id, client_revision),
  CONSTRAINT fk_answer_mutation_attempt FOREIGN KEY (attempt_id) REFERENCES attempt(id) ON DELETE CASCADE,
  CONSTRAINT fk_answer_mutation_item FOREIGN KEY (prepared_assignment_item_id) REFERENCES prepared_assignment_item(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
