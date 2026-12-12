-- OP-03: durable per-Attempt Live Edit revision events.
-- Additive and safe for existing data; all writes occur in the CBT-HERO database.
CREATE TABLE IF NOT EXISTS attempt_live_edit_revision (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attempt_id BIGINT UNSIGNED NOT NULL,
    prepared_assignment_item_id BIGINT UNSIGNED NOT NULL,
    soal_revision_id BIGINT UNSIGNED NOT NULL,
    server_sync_revision BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attempt_live_edit_revision (attempt_id, prepared_assignment_item_id, server_sync_revision),
    KEY idx_attempt_live_edit_revision_cursor (attempt_id, server_sync_revision),
    CONSTRAINT fk_live_edit_revision_attempt
        FOREIGN KEY (attempt_id) REFERENCES attempt (id) ON DELETE CASCADE,
    CONSTRAINT fk_live_edit_revision_item
        FOREIGN KEY (prepared_assignment_item_id) REFERENCES prepared_assignment_item (id) ON DELETE CASCADE,
    CONSTRAINT fk_live_edit_revision_revision
        FOREIGN KEY (soal_revision_id) REFERENCES soal_revision (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
