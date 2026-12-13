-- CBT-HERO Batch 5I — isolated Psychology import staging
-- Apply once after Phase 5F/5G/5H. Do not rerun after successful creation.

CREATE TABLE psych_import_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_instrument_version_id BIGINT UNSIGNED NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  file_format VARCHAR(8) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'STAGED',
  total_rows INT UNSIGNED NOT NULL DEFAULT 0,
  valid_rows INT UNSIGNED NOT NULL DEFAULT 0,
  invalid_rows INT UNSIGNED NOT NULL DEFAULT 0,
  committed_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_psych_import_version (psych_instrument_version_id, id),
  KEY idx_psych_import_status (status, created_at),
  CONSTRAINT fk_psych_import_version FOREIGN KEY (psych_instrument_version_id)
    REFERENCES psych_instrument_version(id) ON DELETE CASCADE,
  CONSTRAINT fk_psych_import_creator FOREIGN KEY (created_by)
    REFERENCES manager_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE psych_import_staging_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_import_job_id BIGINT UNSIGNED NOT NULL,
  row_no INT UNSIGNED NOT NULL,
  payload_json LONGTEXT NOT NULL,
  validation_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
  errors_json LONGTEXT NULL,
  excluded_at DATETIME NULL,
  committed_item_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_psych_import_row (psych_import_job_id, row_no),
  KEY idx_psych_import_item_status (psych_import_job_id, validation_status),
  CONSTRAINT fk_psych_import_item_job FOREIGN KEY (psych_import_job_id)
    REFERENCES psych_import_jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
