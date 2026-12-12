-- CBT-HERO Batch 5F — Psychology instrument versioning and sections
-- Apply once after the base schema. Do not run in bulk with unrelated upgrade scripts.

CREATE TABLE psych_instrument_version (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_instrument_id BIGINT UNSIGNED NOT NULL,
  version_no INT UNSIGNED NOT NULL,
  version_label VARCHAR(80) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
  scoring_model VARCHAR(50) NOT NULL DEFAULT 'MATRIX',
  config_json LONGTEXT NULL,
  fingerprint CHAR(64) NULL,
  locked_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_psych_instrument_version (psych_instrument_id, version_no),
  KEY idx_psych_version_status (psych_instrument_id, status),
  CONSTRAINT fk_psych_version_instrument FOREIGN KEY (psych_instrument_id) REFERENCES psych_instrument(id) ON DELETE CASCADE,
  CONSTRAINT fk_psych_version_creator FOREIGN KEY (created_by) REFERENCES manager_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE psych_section (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_instrument_version_id BIGINT UNSIGNED NOT NULL,
  section_key VARCHAR(64) NOT NULL,
  name VARCHAR(180) NOT NULL,
  section_type VARCHAR(20) NOT NULL,
  response_mode VARCHAR(30) NULL,
  instructions_html LONGTEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_required TINYINT(1) NOT NULL DEFAULT 1,
  metadata_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_psych_section_key (psych_instrument_version_id, section_key),
  KEY idx_psych_section_order (psych_instrument_version_id, section_type, sort_order),
  CONSTRAINT fk_psych_section_version FOREIGN KEY (psych_instrument_version_id) REFERENCES psych_instrument_version(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE psych_version_item (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_instrument_version_id BIGINT UNSIGNED NOT NULL,
  psych_section_id BIGINT UNSIGNED NOT NULL,
  psych_item_id BIGINT UNSIGNED NOT NULL,
  psych_item_revision_id BIGINT UNSIGNED NOT NULL,
  sequence_no INT UNSIGNED NOT NULL,
  max_point DECIMAL(14,4) NOT NULL DEFAULT 1,
  metadata_json LONGTEXT NULL,
  UNIQUE KEY uq_psych_version_sequence (psych_instrument_version_id, sequence_no),
  UNIQUE KEY uq_psych_version_item (psych_instrument_version_id, psych_item_id),
  KEY idx_psych_version_section (psych_section_id, sequence_no),
  CONSTRAINT fk_psych_version_item_version FOREIGN KEY (psych_instrument_version_id) REFERENCES psych_instrument_version(id) ON DELETE CASCADE,
  CONSTRAINT fk_psych_version_item_section FOREIGN KEY (psych_section_id) REFERENCES psych_section(id) ON DELETE RESTRICT,
  CONSTRAINT fk_psych_version_item_item FOREIGN KEY (psych_item_id) REFERENCES psych_item(id) ON DELETE RESTRICT,
  CONSTRAINT fk_psych_version_item_revision FOREIGN KEY (psych_item_revision_id) REFERENCES psych_item_revision(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE psych_version_dimension (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_instrument_version_id BIGINT UNSIGNED NOT NULL,
  psych_dimension_id BIGINT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_psych_version_dimension (psych_instrument_version_id, psych_dimension_id),
  CONSTRAINT fk_psych_version_dimension_version FOREIGN KEY (psych_instrument_version_id) REFERENCES psych_instrument_version(id) ON DELETE CASCADE,
  CONSTRAINT fk_psych_version_dimension_dimension FOREIGN KEY (psych_dimension_id) REFERENCES psych_dimension(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE psych_version_norm (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_instrument_version_id BIGINT UNSIGNED NOT NULL,
  psych_dimension_id BIGINT UNSIGNED NULL,
  norm_group VARCHAR(100) NULL,
  min_score DECIMAL(14,4) NULL,
  max_score DECIMAL(14,4) NULL,
  category VARCHAR(100) NOT NULL,
  interpretation LONGTEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_psych_version_norm (psych_instrument_version_id, psych_dimension_id, sort_order),
  CONSTRAINT fk_psych_version_norm_version FOREIGN KEY (psych_instrument_version_id) REFERENCES psych_instrument_version(id) ON DELETE CASCADE,
  CONSTRAINT fk_psych_version_norm_dimension FOREIGN KEY (psych_dimension_id) REFERENCES psych_dimension(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE psych_instrument
  ADD COLUMN category VARCHAR(40) NULL AFTER nama;

ALTER TABLE prepared_assignment
  ADD COLUMN psych_instrument_version_id BIGINT UNSIGNED NULL AFTER generated_for_jadwal_id,
  ADD KEY idx_assignment_psych_version (psych_instrument_version_id),
  ADD CONSTRAINT fk_assignment_psych_version FOREIGN KEY (psych_instrument_version_id)
    REFERENCES psych_instrument_version(id) ON DELETE RESTRICT;


ALTER TABLE jadwal
  ADD COLUMN psych_instrument_version_id BIGINT UNSIGNED NULL AFTER psych_instrument_id,
  ADD KEY idx_jadwal_psych_version (psych_instrument_version_id),
  ADD CONSTRAINT fk_jadwal_psych_version FOREIGN KEY (psych_instrument_version_id)
    REFERENCES psych_instrument_version(id) ON DELETE RESTRICT;


CREATE TABLE psych_version_item_dimension (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  psych_version_item_id BIGINT UNSIGNED NOT NULL,
  psych_dimension_id BIGINT UNSIGNED NOT NULL,
  weight_percent DECIMAL(7,3) NOT NULL,
  UNIQUE KEY uq_psych_version_item_dimension (psych_version_item_id, psych_dimension_id),
  KEY idx_psych_item_dimension (psych_dimension_id),
  CONSTRAINT fk_psych_item_dimension_item FOREIGN KEY (psych_version_item_id) REFERENCES psych_version_item(id) ON DELETE CASCADE,
  CONSTRAINT fk_psych_item_dimension_dimension FOREIGN KEY (psych_dimension_id) REFERENCES psych_dimension(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
