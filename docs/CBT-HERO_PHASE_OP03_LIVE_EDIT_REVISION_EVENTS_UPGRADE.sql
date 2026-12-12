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

-- Backfill an in-flight Live Edit that was committed before this upgrade.
-- Current revision metadata retains its immediate predecessor; the Attempt's
-- sync cursor was already advanced by the earlier Live Edit.
INSERT IGNORE INTO attempt_live_edit_revision (
    attempt_id, prepared_assignment_item_id, soal_revision_id, server_sync_revision
)
SELECT
    a.id, pai.id, sr.id, a.server_sync_revision
FROM attempt AS a
INNER JOIN prepared_assignment AS pa ON pa.id = a.prepared_assignment_id
INNER JOIN prepared_assignment_item AS pai ON pai.prepared_assignment_id = pa.id
INNER JOIN soal AS s ON s.id = pai.soal_id
INNER JOIN soal_revision AS sr
    ON sr.soal_id = s.id AND sr.revision_no = s.current_revision_no
WHERE a.status = 'ACTIVE'
  AND a.server_sync_revision > 0
  AND JSON_VALID(sr.metadata_json) = 1
  AND JSON_EXTRACT(sr.metadata_json, '$.live_edit.previous_revision_id') IS NOT NULL;
