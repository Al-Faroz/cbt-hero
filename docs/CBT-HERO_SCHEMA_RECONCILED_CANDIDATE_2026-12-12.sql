-- CBT-HERO RECONCILED SCHEMA CANDIDATE
-- Generated from structural DDL in the database dump dated 10 Dec 2026.
-- Target: MariaDB 10.4.32 / InnoDB / utf8mb4_unicode_ci.
-- IMPORTANT:
--   * DDL ONLY: no INSERT/UPDATE/DELETE data statements are included.
--   * This is a reconciliation candidate, not yet the approved replacement baseline.
--   * Review and backup before applying to any database.
--   * The Phase 5P index is added below because it is present in repository schema
--     and its dedicated upgrade, but absent from the 10 Dec 2026 dump.
--   * AUTO_INCREMENT seed values from the dump were intentionally removed.
--
-- Source inventory: 62 CREATE TABLE statements; 171 ALTER TABLE statements.
-- Includes 62 primary keys, 41 unique keys, 126 secondary keys, and 117 FK constraints
-- from the source dump, plus the Phase 5P secondary index below.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `attempt` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `peserta_id` bigint(20) UNSIGNED NOT NULL,
  `peserta_kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `root_jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `prepared_assignment_id` bigint(20) UNSIGNED NOT NULL,
  `attempt_no` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `supersedes_attempt_id` bigint(20) UNSIGNED DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `finish_reason` varchar(30) DEFAULT NULL,
  `client_uuid` varchar(128) DEFAULT NULL,
  `client_generation` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `auth_generation` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `start_at` datetime NOT NULL,
  `finish_at` datetime DEFAULT NULL,
  `deadline_at` datetime NOT NULL,
  `pause_started_at` datetime DEFAULT NULL,
  `duration_seconds_snapshot` int(10) UNSIGNED NOT NULL,
  `added_seconds` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `paused_seconds` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `server_sync_revision` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `last_sync_at` datetime DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  `scoring_status` varchar(30) NOT NULL DEFAULT 'NOT_SCORED',
  `nomor_peserta_snapshot` varchar(64) DEFAULT NULL,
  `username_snapshot` varchar(64) DEFAULT NULL,
  `nama_snapshot` varchar(180) NOT NULL,
  `rombel_snapshot` varchar(50) NOT NULL,
  `ruang_snapshot` varchar(150) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_active_lock` (
  `peserta_id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `acquired_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_answer_mutations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `mutation_id` varchar(100) NOT NULL,
  `prepared_assignment_item_id` bigint(20) UNSIGNED NOT NULL,
  `client_revision` bigint(20) UNSIGNED NOT NULL,
  `server_revision` bigint(20) UNSIGNED NOT NULL,
  `payload_hash` char(64) DEFAULT NULL,
  `accepted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_client_event` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `client_generation` int(10) UNSIGNED NOT NULL,
  `event_type` varchar(50) NOT NULL,
  `metadata_json` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_control_operations` (
  `idempotency_key` varchar(100) NOT NULL,
  `action` varchar(40) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'IN_PROGRESS',
  `affected_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_pause_event` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `started_at` datetime NOT NULL,
  `ended_at` datetime DEFAULT NULL,
  `paused_seconds` int(10) UNSIGNED DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `started_by` bigint(20) UNSIGNED DEFAULT NULL,
  `ended_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_response` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `prepared_assignment_item_id` bigint(20) UNSIGNED NOT NULL,
  `answer_payload` longtext DEFAULT NULL,
  `client_revision` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `server_revision` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `client_elapsed_ms` bigint(20) UNSIGNED DEFAULT NULL,
  `answered_at_client` datetime DEFAULT NULL,
  `received_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_flagged` tinyint(1) NOT NULL DEFAULT 0,
  `auto_score` decimal(14,4) DEFAULT NULL,
  `manual_score` decimal(14,4) DEFAULT NULL,
  `effective_score` decimal(14,4) DEFAULT NULL,
  `scoring_state` varchar(30) NOT NULL DEFAULT 'PENDING',
  `last_mutation_id` varchar(100) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attempt_time_adjustment` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `seconds_added` int(10) UNSIGNED NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `actor_realm` varchar(20) NOT NULL,
  `actor_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `module` varchar(80) NOT NULL,
  `entity_type` varchar(80) DEFAULT NULL,
  `entity_id` bigint(20) UNSIGNED DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `before_json` longtext DEFAULT NULL,
  `after_json` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `auth_login_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `realm` varchar(20) NOT NULL,
  `username_input` varchar(100) NOT NULL,
  `account_ref_id` bigint(20) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `success` tinyint(1) NOT NULL DEFAULT 0,
  `failure_reason` varchar(100) DEFAULT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bank_soal` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `mapel_id` bigint(20) UNSIGNED NOT NULL,
  `tingkat` tinyint(3) UNSIGNED NOT NULL,
  `nama_bank` varchar(180) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'DRAFT',
  `version_no` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `fingerprint` varchar(128) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bank_type_config` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `bank_soal_id` bigint(20) UNSIGNED NOT NULL,
  `question_type` varchar(30) NOT NULL,
  `question_count` int(10) UNSIGNED DEFAULT NULL,
  `option_count` tinyint(3) UNSIGNED DEFAULT NULL,
  `weight_percent` decimal(7,3) NOT NULL DEFAULT 0.000,
  `shuffle_questions` tinyint(1) NOT NULL DEFAULT 0,
  `shuffle_options` tinyint(1) NOT NULL DEFAULT 0,
  `scoring_mode` varchar(30) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ci_sessions` (
  `id` varchar(128) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `data` blob NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `credential_operations` (
  `idempotency_key` varchar(100) NOT NULL,
  `action` varchar(40) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'IN_PROGRESS',
  `affected_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `import_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `import_type` varchar(30) NOT NULL,
  `context_type` varchar(50) DEFAULT NULL,
  `context_id` bigint(20) UNSIGNED DEFAULT NULL,
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'UPLOADED',
  `total_items` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `valid_items` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `invalid_items` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `validated_at` datetime DEFAULT NULL,
  `committed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `import_staging_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `import_job_id` bigint(20) UNSIGNED NOT NULL,
  `item_no` int(10) UNSIGNED NOT NULL,
  `source_ref` varchar(255) DEFAULT NULL,
  `payload_json` longtext NOT NULL,
  `validation_status` varchar(20) NOT NULL DEFAULT 'INVALID',
  `errors_json` longtext DEFAULT NULL,
  `committed_entity_type` varchar(50) DEFAULT NULL,
  `committed_entity_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jadwal` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `bank_soal_id` bigint(20) UNSIGNED DEFAULT NULL,
  `psych_instrument_id` bigint(20) UNSIGNED DEFAULT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED DEFAULT NULL,
  `parent_jadwal_id` bigint(20) UNSIGNED DEFAULT NULL,
  `jenis_jadwal` varchar(20) NOT NULL DEFAULT 'MAIN',
  `urutan_ujian` tinyint(3) UNSIGNED NOT NULL DEFAULT 1,
  `mulai_at` datetime NOT NULL,
  `batas_mulai_at` datetime NOT NULL,
  `durasi_seconds` int(10) UNSIGNED NOT NULL,
  `access_state` varchar(20) NOT NULL DEFAULT 'BUKA',
  `tampilkan_nilai_saat_selesai` tinyint(1) NOT NULL DEFAULT 0,
  `result_visibility_locked_at` datetime DEFAULT NULL,
  `first_attempt_started_at` datetime DEFAULT NULL,
  `results_finalized_at` datetime DEFAULT NULL,
  `results_finalized_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jadwal_operations` (
  `idempotency_key` varchar(100) NOT NULL,
  `action` varchar(40) NOT NULL,
  `root_jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `result_jadwal_id` bigint(20) UNSIGNED DEFAULT NULL,
  `payload_hash` char(64) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'IN_PROGRESS',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jadwal_peserta_target` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `peserta_kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `target_mode` varchar(30) NOT NULL DEFAULT 'FIRST_ATTEMPT',
  `supersede_attempt_id` bigint(20) UNSIGNED DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'TARGETED',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jadwal_type_selection` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `question_type` varchar(30) NOT NULL,
  `selection_count` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kegiatan` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nama` varchar(180) NOT NULL,
  `jenis` varchar(20) NOT NULL,
  `tahun_pelajaran` varchar(20) NOT NULL,
  `semester` varchar(20) NOT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'DRAFT',
  `exam_browser_required` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `live_scoring_config` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `jadwal_id` bigint(20) UNSIGNED DEFAULT NULL,
  `public_token` varchar(128) DEFAULT NULL,
  `public_token_version` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `started_at` datetime DEFAULT NULL,
  `stopped_at` datetime DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `manager_users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(64) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `failed_login_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mata_pelajaran` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kode_mapel` varchar(50) NOT NULL,
  `nama_mapel` varchar(150) NOT NULL,
  `singkatan` varchar(50) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `urutan` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `media_assets` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `storage_type` varchar(20) NOT NULL,
  `media_kind` varchar(20) NOT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `provider` varchar(50) DEFAULT NULL,
  `external_id` varchar(255) DEFAULT NULL,
  `external_url` varchar(1000) DEFAULT NULL,
  `mime_type` varchar(150) DEFAULT NULL,
  `size_bytes` bigint(20) UNSIGNED DEFAULT NULL,
  `sha256` char(64) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `official_result_pointer` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `root_jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `peserta_kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `result_snapshot_id` bigint(20) UNSIGNED NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `participant_operations` (
  `idempotency_key` varchar(100) NOT NULL,
  `peserta_id` bigint(20) UNSIGNED NOT NULL,
  `action` varchar(40) NOT NULL,
  `jadwal_id` bigint(20) UNSIGNED DEFAULT NULL,
  `attempt_id` bigint(20) UNSIGNED DEFAULT NULL,
  `payload_hash` char(64) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'IN_PROGRESS',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `peserta` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nisn` varchar(30) NOT NULL,
  `nama` varchar(180) NOT NULL,
  `jenis_kelamin` char(1) NOT NULL,
  `rombel_id` bigint(20) UNSIGNED NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `keterangan` varchar(255) DEFAULT NULL,
  `username` varchar(64) DEFAULT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `password_encrypted` longtext DEFAULT NULL,
  `credential_status` varchar(20) NOT NULL DEFAULT 'PENDING',
  `credential_revision` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `failed_login_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `credential_changed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `peserta_kegiatan` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `peserta_id` bigint(20) UNSIGNED NOT NULL,
  `ruang_id` bigint(20) UNSIGNED DEFAULT NULL,
  `nomor_peserta` varchar(64) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `nisn_snapshot` varchar(30) NOT NULL,
  `nama_snapshot` varchar(180) NOT NULL,
  `jenis_kelamin_snapshot` char(1) NOT NULL,
  `rombel_snapshot` varchar(50) NOT NULL,
  `assignment_source` varchar(10) NOT NULL DEFAULT 'UNKNOWN',
  `assignment_scope` varchar(50) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `prepared_assignment` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `generated_for_jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED DEFAULT NULL,
  `psych_population_key_snapshot` varchar(64) DEFAULT NULL,
  `peserta_kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `assignment_seq` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `source_version` varchar(128) DEFAULT NULL,
  `fingerprint` varchar(128) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'READY',
  `generated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `used_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `prepared_assignment_item` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `prepared_assignment_id` bigint(20) UNSIGNED NOT NULL,
  `sequence_no` int(10) UNSIGNED NOT NULL,
  `soal_id` bigint(20) UNSIGNED DEFAULT NULL,
  `soal_revision_id` bigint(20) UNSIGNED DEFAULT NULL,
  `psych_item_id` bigint(20) UNSIGNED DEFAULT NULL,
  `psych_item_revision_id` bigint(20) UNSIGNED DEFAULT NULL,
  `option_order_json` longtext DEFAULT NULL,
  `mapping_json` longtext DEFAULT NULL,
  `metadata_json` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `prepared_assignment_media` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `prepared_assignment_id` bigint(20) UNSIGNED NOT NULL,
  `media_asset_id` bigint(20) UNSIGNED NOT NULL,
  `is_critical` tinyint(1) NOT NULL DEFAULT 0,
  `prefetch_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_dimension` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_id` bigint(20) UNSIGNED NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` longtext DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_dimension_result` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `result_snapshot_id` bigint(20) UNSIGNED NOT NULL,
  `psych_dimension_id` bigint(20) UNSIGNED NOT NULL,
  `dimension_code_snapshot` varchar(64) DEFAULT NULL,
  `dimension_name_snapshot` varchar(180) DEFAULT NULL,
  `raw_score` decimal(14,4) NOT NULL,
  `normalized_score` decimal(14,4) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `interpretation` longtext DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_import_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_format` varchar(8) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'STAGED',
  `total_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `valid_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `invalid_rows` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `committed_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_import_staging_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_import_job_id` bigint(20) UNSIGNED NOT NULL,
  `row_no` int(10) UNSIGNED NOT NULL,
  `payload_json` longtext NOT NULL,
  `validation_status` varchar(20) NOT NULL DEFAULT 'PENDING',
  `errors_json` longtext DEFAULT NULL,
  `excluded_at` datetime DEFAULT NULL,
  `committed_item_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_instrument` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kegiatan_id` bigint(20) UNSIGNED NOT NULL,
  `nama` varchar(180) NOT NULL,
  `version_label` varchar(50) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'DRAFT',
  `scoring_model` varchar(50) NOT NULL DEFAULT 'MATRIX',
  `allow_shuffle` tinyint(1) NOT NULL DEFAULT 0,
  `notes` longtext DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_instrument_version` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_id` bigint(20) UNSIGNED NOT NULL,
  `version_no` int(10) UNSIGNED NOT NULL,
  `version_label` varchar(80) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'DRAFT',
  `scoring_model` varchar(50) NOT NULL DEFAULT 'MATRIX',
  `config_json` longtext DEFAULT NULL,
  `fingerprint` char(64) DEFAULT NULL,
  `locked_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_item` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_id` bigint(20) UNSIGNED NOT NULL,
  `stable_key` varchar(64) NOT NULL,
  `current_revision_no` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_item_revision` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_item_id` bigint(20) UNSIGNED NOT NULL,
  `revision_no` int(10) UNSIGNED NOT NULL,
  `item_type` varchar(30) NOT NULL,
  `content_html` longtext NOT NULL,
  `reverse_scoring` tinyint(1) NOT NULL DEFAULT 0,
  `randomization_allowed` tinyint(1) NOT NULL DEFAULT 0,
  `metadata_json` longtext DEFAULT NULL,
  `change_kind` varchar(30) NOT NULL DEFAULT 'INITIAL',
  `change_note` varchar(500) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_item_revision_media` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_item_revision_id` bigint(20) UNSIGNED NOT NULL,
  `media_asset_id` bigint(20) UNSIGNED NOT NULL,
  `media_role` varchar(30) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_norm` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_id` bigint(20) UNSIGNED NOT NULL,
  `psych_dimension_id` bigint(20) UNSIGNED DEFAULT NULL,
  `norm_group` varchar(100) DEFAULT NULL,
  `min_score` decimal(14,4) DEFAULT NULL,
  `max_score` decimal(14,4) DEFAULT NULL,
  `category` varchar(100) NOT NULL,
  `interpretation` longtext DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_option` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_item_revision_id` bigint(20) UNSIGNED NOT NULL,
  `option_key` varchar(64) NOT NULL,
  `content_html` longtext NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `metadata_json` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_scoring_matrix` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_item_revision_id` bigint(20) UNSIGNED NOT NULL,
  `psych_option_id` bigint(20) UNSIGNED NOT NULL,
  `psych_dimension_id` bigint(20) UNSIGNED NOT NULL,
  `response_role` varchar(20) NOT NULL DEFAULT 'SELECT',
  `points` decimal(12,4) NOT NULL DEFAULT 0.0000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_section` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED NOT NULL,
  `section_key` varchar(64) NOT NULL,
  `name` varchar(180) NOT NULL,
  `section_type` varchar(20) NOT NULL,
  `response_mode` varchar(30) DEFAULT NULL,
  `instructions_html` longtext DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_required` tinyint(1) NOT NULL DEFAULT 1,
  `metadata_json` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_version_dimension` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED NOT NULL,
  `psych_dimension_id` bigint(20) UNSIGNED NOT NULL,
  `dimension_code_snapshot` varchar(64) DEFAULT NULL,
  `dimension_name_snapshot` varchar(180) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_version_item` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED NOT NULL,
  `psych_section_id` bigint(20) UNSIGNED NOT NULL,
  `psych_item_id` bigint(20) UNSIGNED NOT NULL,
  `psych_item_revision_id` bigint(20) UNSIGNED NOT NULL,
  `sequence_no` int(10) UNSIGNED NOT NULL,
  `max_point` decimal(14,4) NOT NULL DEFAULT 1.0000,
  `metadata_json` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_version_item_dimension` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_version_item_id` bigint(20) UNSIGNED NOT NULL,
  `psych_dimension_id` bigint(20) UNSIGNED NOT NULL,
  `weight_percent` decimal(7,3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `psych_version_norm` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `psych_instrument_version_id` bigint(20) UNSIGNED NOT NULL,
  `psych_dimension_id` bigint(20) UNSIGNED DEFAULT NULL,
  `norm_group` varchar(100) DEFAULT NULL,
  `min_score` decimal(14,4) DEFAULT NULL,
  `max_score` decimal(14,4) DEFAULT NULL,
  `category` varchar(100) NOT NULL,
  `interpretation` longtext DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `result_item_snapshot` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `result_snapshot_id` bigint(20) UNSIGNED NOT NULL,
  `prepared_assignment_item_id` bigint(20) UNSIGNED NOT NULL,
  `question_type` varchar(30) DEFAULT NULL,
  `raw_score` decimal(14,4) DEFAULT NULL,
  `max_point` decimal(14,4) DEFAULT NULL,
  `type_weight_percent` decimal(7,3) DEFAULT NULL,
  `weighted_score` decimal(14,6) DEFAULT NULL,
  `voided` tinyint(1) NOT NULL DEFAULT 0,
  `payload_json` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `result_snapshot` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `jadwal_id` bigint(20) UNSIGNED NOT NULL,
  `snapshot_version` int(10) UNSIGNED NOT NULL,
  `result_type` varchar(20) NOT NULL,
  `click_score` decimal(8,2) DEFAULT NULL,
  `typed_score` decimal(8,2) DEFAULT NULL,
  `final_score` decimal(8,2) DEFAULT NULL,
  `scoring_status` varchar(30) NOT NULL,
  `payload_json` longtext DEFAULT NULL,
  `is_final` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finalized_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rombel` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `tingkat` tinyint(3) UNSIGNED NOT NULL,
  `kode_rombel` varchar(20) NOT NULL,
  `display_name` varchar(50) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ruang` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `kode` varchar(50) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `score_adjustment_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `attempt_response_id` bigint(20) UNSIGNED NOT NULL,
  `old_manual_score` decimal(14,4) DEFAULT NULL,
  `new_manual_score` decimal(14,4) DEFAULT NULL,
  `old_effective_score` decimal(14,4) DEFAULT NULL,
  `new_effective_score` decimal(14,4) DEFAULT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `soal` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `bank_soal_id` bigint(20) UNSIGNED NOT NULL,
  `stable_key` varchar(64) NOT NULL,
  `current_revision_no` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `soal_matching_pair` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `soal_revision_id` bigint(20) UNSIGNED NOT NULL,
  `left_key` varchar(64) NOT NULL,
  `left_html` longtext NOT NULL,
  `right_key` varchar(64) NOT NULL,
  `right_html` longtext NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `soal_opsi` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `soal_revision_id` bigint(20) UNSIGNED NOT NULL,
  `option_key` varchar(64) NOT NULL,
  `content_html` longtext NOT NULL,
  `is_correct` tinyint(1) DEFAULT NULL,
  `point_value` decimal(12,4) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `metadata_json` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `soal_revision` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `soal_id` bigint(20) UNSIGNED NOT NULL,
  `revision_no` int(10) UNSIGNED NOT NULL,
  `question_type` varchar(30) NOT NULL,
  `stimulus_html` longtext DEFAULT NULL,
  `question_html` longtext NOT NULL,
  `max_point` decimal(12,4) NOT NULL DEFAULT 1.0000,
  `scoring_mode` varchar(30) DEFAULT NULL,
  `short_answer_mode` varchar(20) DEFAULT NULL,
  `expected_numeric` decimal(24,8) DEFAULT NULL,
  `numeric_tolerance` decimal(24,8) DEFAULT NULL,
  `rubric_html` longtext DEFAULT NULL,
  `rubric_json` longtext DEFAULT NULL,
  `metadata_json` longtext DEFAULT NULL,
  `change_kind` varchar(30) NOT NULL DEFAULT 'INITIAL',
  `change_note` varchar(500) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `soal_revision_media` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `soal_revision_id` bigint(20) UNSIGNED NOT NULL,
  `media_asset_id` bigint(20) UNSIGNED NOT NULL,
  `media_role` varchar(30) NOT NULL,
  `option_key` varchar(64) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `soal_short_answer_text` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `soal_revision_id` bigint(20) UNSIGNED NOT NULL,
  `accepted_value` varchar(500) NOT NULL,
  `normalized_value` varchar(500) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sys_settings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` longtext NOT NULL,
  `value_type` varchar(20) NOT NULL DEFAULT 'STRING',
  `is_secret` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `token_control` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `current_token` varchar(32) DEFAULT NULL,
  `next_token` varchar(32) DEFAULT NULL,
  `auto_rotate_minutes` int(10) UNSIGNED DEFAULT NULL,
  `rotated_at` datetime DEFAULT NULL,
  `next_rotate_at` datetime DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `attempt`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_attempt_number` (`root_jadwal_id`,`peserta_kegiatan_id`,`attempt_no`),
  ADD KEY `idx_attempt_participant_status` (`peserta_id`,`status`),
  ADD KEY `idx_attempt_monitor` (`jadwal_id`,`status`,`last_sync_at`),
  ADD KEY `idx_attempt_root_participant` (`root_jadwal_id`,`peserta_kegiatan_id`),
  ADD KEY `idx_attempt_activity` (`status`,`last_activity_at`),
  ADD KEY `fk_attempt_pk` (`peserta_kegiatan_id`),
  ADD KEY `fk_attempt_assignment` (`prepared_assignment_id`),
  ADD KEY `fk_attempt_supersedes` (`supersedes_attempt_id`);

ALTER TABLE `attempt_active_lock`
  ADD PRIMARY KEY (`peserta_id`),
  ADD UNIQUE KEY `uq_active_attempt` (`attempt_id`);

ALTER TABLE `attempt_answer_mutations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_attempt_answer_mutation` (`attempt_id`,`mutation_id`),
  ADD KEY `idx_answer_mutation_item` (`attempt_id`,`prepared_assignment_item_id`,`client_revision`),
  ADD KEY `fk_answer_mutation_item` (`prepared_assignment_item_id`);

ALTER TABLE `attempt_client_event`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_client_event_attempt` (`attempt_id`,`created_at`),
  ADD KEY `idx_client_event_type` (`event_type`,`created_at`);

ALTER TABLE `attempt_control_operations`
  ADD PRIMARY KEY (`idempotency_key`),
  ADD KEY `idx_attempt_control_action` (`action`,`created_at`),
  ADD KEY `fk_attempt_control_actor` (`created_by`);

ALTER TABLE `attempt_pause_event`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pause_attempt` (`attempt_id`,`started_at`),
  ADD KEY `fk_pause_started_by` (`started_by`),
  ADD KEY `fk_pause_ended_by` (`ended_by`);

ALTER TABLE `attempt_response`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_attempt_response` (`attempt_id`,`prepared_assignment_item_id`),
  ADD KEY `idx_response_revision` (`attempt_id`,`server_revision`),
  ADD KEY `idx_response_scoring` (`attempt_id`,`scoring_state`),
  ADD KEY `fk_response_item` (`prepared_assignment_item_id`);

ALTER TABLE `attempt_time_adjustment`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_time_adjust_attempt` (`attempt_id`,`created_at`),
  ADD KEY `fk_time_adjust_creator` (`created_by`);

ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_module_time` (`module`,`created_at`),
  ADD KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_audit_actor` (`actor_realm`,`actor_id`,`created_at`);

ALTER TABLE `auth_login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_auth_user_time` (`realm`,`username_input`,`attempted_at`),
  ADD KEY `idx_auth_ip_time` (`ip_address`,`attempted_at`);

ALTER TABLE `bank_soal`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_bank_context` (`kegiatan_id`,`mapel_id`,`tingkat`,`status`),
  ADD KEY `fk_bank_mapel` (`mapel_id`),
  ADD KEY `fk_bank_creator` (`created_by`),
  ADD KEY `fk_bank_updater` (`updated_by`);

ALTER TABLE `bank_type_config`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_bank_type` (`bank_soal_id`,`question_type`);

ALTER TABLE `ci_sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ci_sessions_timestamp` (`timestamp`);

ALTER TABLE `credential_operations`
  ADD PRIMARY KEY (`idempotency_key`),
  ADD KEY `fk_credential_operation_actor` (`created_by`);

ALTER TABLE `import_jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_import_status` (`status`,`created_at`),
  ADD KEY `fk_import_creator` (`created_by`);

ALTER TABLE `import_staging_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_staging_job_item` (`import_job_id`,`item_no`),
  ADD KEY `idx_staging_validation` (`import_job_id`,`validation_status`);

ALTER TABLE `jadwal`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_jadwal_kegiatan_time` (`kegiatan_id`,`mulai_at`),
  ADD KEY `idx_jadwal_parent` (`parent_jadwal_id`),
  ADD KEY `idx_jadwal_access` (`access_state`,`mulai_at`,`batas_mulai_at`),
  ADD KEY `fk_jadwal_bank` (`bank_soal_id`),
  ADD KEY `fk_jadwal_psych` (`psych_instrument_id`),
  ADD KEY `fk_jadwal_finalizer` (`results_finalized_by`),
  ADD KEY `fk_jadwal_creator` (`created_by`),
  ADD KEY `idx_jadwal_slot_order` (`kegiatan_id`,`mulai_at`,`batas_mulai_at`,`urutan_ujian`),
  ADD KEY `idx_jadwal_psych_version` (`psych_instrument_version_id`);

ALTER TABLE `jadwal_operations`
  ADD PRIMARY KEY (`idempotency_key`),
  ADD KEY `idx_jadwal_operation_root` (`root_jadwal_id`,`action`,`created_at`),
  ADD KEY `fk_jadwal_operation_result` (`result_jadwal_id`),
  ADD KEY `fk_jadwal_operation_actor` (`created_by`);

ALTER TABLE `jadwal_peserta_target`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_jadwal_target` (`jadwal_id`,`peserta_kegiatan_id`),
  ADD KEY `idx_target_participant` (`peserta_kegiatan_id`,`status`),
  ADD KEY `fk_target_creator` (`created_by`),
  ADD KEY `fk_target_supersede_attempt` (`supersede_attempt_id`);

ALTER TABLE `jadwal_type_selection`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_jadwal_type_selection` (`jadwal_id`,`question_type`);

ALTER TABLE `kegiatan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kegiatan_status` (`status`),
  ADD KEY `fk_kegiatan_creator` (`created_by`),
  ADD KEY `idx_kegiatan_tahun_semester` (`tahun_pelajaran`,`semester`);

ALTER TABLE `live_scoring_config`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_live_public_token` (`public_token`),
  ADD KEY `fk_live_jadwal` (`jadwal_id`),
  ADD KEY `fk_live_updated_by` (`updated_by`);

ALTER TABLE `manager_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_manager_username` (`username`),
  ADD KEY `idx_manager_role_status` (`role`,`status`);

ALTER TABLE `mata_pelajaran`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_mapel_kode` (`kode_mapel`),
  ADD KEY `idx_mapel_status_order` (`status`,`urutan`);

ALTER TABLE `media_assets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_media_kind_status` (`media_kind`,`status`),
  ADD KEY `idx_media_sha256` (`sha256`),
  ADD KEY `fk_media_creator` (`created_by`);

ALTER TABLE `official_result_pointer`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_official_result` (`root_jadwal_id`,`peserta_kegiatan_id`),
  ADD KEY `idx_official_attempt` (`attempt_id`),
  ADD KEY `fk_official_pk` (`peserta_kegiatan_id`),
  ADD KEY `fk_official_snapshot` (`result_snapshot_id`);

ALTER TABLE `participant_operations`
  ADD PRIMARY KEY (`idempotency_key`),
  ADD KEY `idx_participant_operation` (`peserta_id`,`action`,`created_at`),
  ADD KEY `idx_participant_operation_attempt` (`attempt_id`),
  ADD KEY `fk_participant_operation_jadwal` (`jadwal_id`);

ALTER TABLE `peserta`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_peserta_nisn` (`nisn`),
  ADD UNIQUE KEY `uq_peserta_username` (`username`),
  ADD KEY `idx_peserta_rombel_status` (`rombel_id`,`status`);

ALTER TABLE `peserta_kegiatan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pk_kegiatan_peserta` (`kegiatan_id`,`peserta_id`),
  ADD UNIQUE KEY `uq_pk_kegiatan_nomor` (`kegiatan_id`,`nomor_peserta`),
  ADD KEY `idx_pk_kegiatan_ruang` (`kegiatan_id`,`ruang_id`),
  ADD KEY `idx_pk_peserta` (`peserta_id`),
  ADD KEY `fk_pk_ruang` (`ruang_id`),
  ADD KEY `idx_pk_kegiatan_source` (`kegiatan_id`,`assignment_source`,`assignment_scope`);

ALTER TABLE `prepared_assignment`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_assignment_seq` (`generated_for_jadwal_id`,`peserta_kegiatan_id`,`assignment_seq`),
  ADD KEY `idx_assignment_lookup` (`peserta_kegiatan_id`,`status`),
  ADD KEY `idx_assignment_jadwal_status` (`generated_for_jadwal_id`,`peserta_kegiatan_id`,`status`),
  ADD KEY `fk_assignment_creator` (`created_by`),
  ADD KEY `idx_assignment_psych_version` (`psych_instrument_version_id`),
  ADD KEY `idx_assignment_psych_population` (`psych_population_key_snapshot`);

ALTER TABLE `prepared_assignment_item`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_assignment_item_seq` (`prepared_assignment_id`,`sequence_no`),
  ADD KEY `idx_pai_question` (`soal_revision_id`),
  ADD KEY `idx_pai_psych` (`psych_item_revision_id`),
  ADD KEY `fk_pai_soal` (`soal_id`),
  ADD KEY `fk_pai_psych_item` (`psych_item_id`);

ALTER TABLE `prepared_assignment_media`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_assignment_media` (`prepared_assignment_id`,`media_asset_id`),
  ADD KEY `idx_assignment_media_order` (`prepared_assignment_id`,`is_critical`,`prefetch_order`),
  ADD KEY `fk_pam_media` (`media_asset_id`);

ALTER TABLE `psych_dimension`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_dimension_code` (`psych_instrument_id`,`code`);

ALTER TABLE `psych_dimension_result`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_dimension_result` (`result_snapshot_id`,`psych_dimension_id`),
  ADD KEY `fk_psych_result_dimension` (`psych_dimension_id`);

ALTER TABLE `psych_import_jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_psych_import_version` (`psych_instrument_version_id`,`id`),
  ADD KEY `idx_psych_import_status` (`status`,`created_at`),
  ADD KEY `fk_psych_import_creator` (`created_by`);

ALTER TABLE `psych_import_staging_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_import_row` (`psych_import_job_id`,`row_no`),
  ADD KEY `idx_psych_import_item_status` (`psych_import_job_id`,`validation_status`);

ALTER TABLE `psych_instrument`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_psych_kegiatan_status` (`kegiatan_id`,`status`),
  ADD KEY `fk_psych_creator` (`created_by`),
  ADD KEY `fk_psych_updater` (`updated_by`);

ALTER TABLE `psych_instrument_version`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_instrument_version` (`psych_instrument_id`,`version_no`),
  ADD KEY `idx_psych_version_status` (`psych_instrument_id`,`status`),
  ADD KEY `fk_psych_version_creator` (`created_by`);

ALTER TABLE `psych_item`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_item_key` (`stable_key`),
  ADD KEY `idx_psych_item_order` (`psych_instrument_id`,`status`,`sort_order`);

ALTER TABLE `psych_item_revision`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_item_revision` (`psych_item_id`,`revision_no`),
  ADD KEY `fk_psych_revision_creator` (`created_by`);

ALTER TABLE `psych_item_revision_media`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pmedia_revision` (`psych_item_revision_id`,`sort_order`),
  ADD KEY `fk_pmedia_asset` (`media_asset_id`);

ALTER TABLE `psych_norm`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_psych_norm` (`psych_instrument_id`,`psych_dimension_id`,`sort_order`),
  ADD KEY `fk_norm_dimension` (`psych_dimension_id`);

ALTER TABLE `psych_option`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_option_key` (`psych_item_revision_id`,`option_key`),
  ADD KEY `idx_psych_option_order` (`psych_item_revision_id`,`sort_order`);

ALTER TABLE `psych_scoring_matrix`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_psych_matrix_revision` (`psych_item_revision_id`),
  ADD KEY `idx_psych_matrix_dimension` (`psych_dimension_id`),
  ADD KEY `fk_matrix_option` (`psych_option_id`);

ALTER TABLE `psych_section`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_section_key` (`psych_instrument_version_id`,`section_key`),
  ADD KEY `idx_psych_section_order` (`psych_instrument_version_id`,`section_type`,`sort_order`);

ALTER TABLE `psych_version_dimension`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_version_dimension` (`psych_instrument_version_id`,`psych_dimension_id`),
  ADD KEY `fk_psych_version_dimension_dimension` (`psych_dimension_id`);

ALTER TABLE `psych_version_item`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_version_sequence` (`psych_instrument_version_id`,`sequence_no`),
  ADD UNIQUE KEY `uq_psych_version_item` (`psych_instrument_version_id`,`psych_item_id`),
  ADD KEY `idx_psych_version_section` (`psych_section_id`,`sequence_no`),
  ADD KEY `fk_psych_version_item_item` (`psych_item_id`),
  ADD KEY `fk_psych_version_item_revision` (`psych_item_revision_id`);

ALTER TABLE `psych_version_item_dimension`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_psych_version_item_dimension` (`psych_version_item_id`,`psych_dimension_id`),
  ADD KEY `idx_psych_item_dimension` (`psych_dimension_id`);

ALTER TABLE `psych_version_norm`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_psych_version_norm` (`psych_instrument_version_id`,`psych_dimension_id`,`sort_order`),
  ADD KEY `fk_psych_version_norm_dimension` (`psych_dimension_id`);

ALTER TABLE `result_item_snapshot`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_result_item` (`result_snapshot_id`,`prepared_assignment_item_id`),
  ADD KEY `fk_result_item_prepared` (`prepared_assignment_item_id`);

ALTER TABLE `result_snapshot`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_result_snapshot_version` (`attempt_id`,`snapshot_version`),
  ADD KEY `idx_result_jadwal` (`jadwal_id`,`scoring_status`);

ALTER TABLE `rombel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_rombel` (`tingkat`,`kode_rombel`),
  ADD KEY `idx_rombel_status` (`status`);

ALTER TABLE `ruang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ruang_kode` (`kode`),
  ADD KEY `idx_ruang_status` (`status`);

ALTER TABLE `score_adjustment_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_score_adjust_response` (`attempt_response_id`,`created_at`),
  ADD KEY `fk_score_adjust_creator` (`created_by`);

ALTER TABLE `soal`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_soal_stable_key` (`stable_key`),
  ADD KEY `idx_soal_bank_status_order` (`bank_soal_id`,`status`,`sort_order`);

ALTER TABLE `soal_matching_pair`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_matching_left` (`soal_revision_id`,`left_key`),
  ADD UNIQUE KEY `uq_matching_right` (`soal_revision_id`,`right_key`),
  ADD KEY `idx_matching_order` (`soal_revision_id`,`sort_order`);

ALTER TABLE `soal_opsi`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_opsi_key` (`soal_revision_id`,`option_key`),
  ADD KEY `idx_opsi_order` (`soal_revision_id`,`sort_order`);

ALTER TABLE `soal_revision`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_soal_revision` (`soal_id`,`revision_no`),
  ADD KEY `idx_revision_type` (`question_type`),
  ADD KEY `fk_revision_creator` (`created_by`);

ALTER TABLE `soal_revision_media`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_qmedia_revision` (`soal_revision_id`,`sort_order`),
  ADD KEY `idx_qmedia_media` (`media_asset_id`);

ALTER TABLE `soal_short_answer_text`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_short_answer_revision` (`soal_revision_id`,`sort_order`);

ALTER TABLE `sys_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_setting_key` (`setting_key`),
  ADD KEY `fk_setting_updated_by` (`updated_by`);

ALTER TABLE `token_control`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_token_updated_by` (`updated_by`);

ALTER TABLE `attempt`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `attempt_answer_mutations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `attempt_client_event`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `attempt_pause_event`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `attempt_response`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `attempt_time_adjustment`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `auth_login_attempts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `bank_soal`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `bank_type_config`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `import_jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `import_staging_items`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `jadwal`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `jadwal_peserta_target`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `jadwal_type_selection`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `kegiatan`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `manager_users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `mata_pelajaran`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `media_assets`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `official_result_pointer`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `peserta`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `peserta_kegiatan`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `prepared_assignment`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `prepared_assignment_item`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `prepared_assignment_media`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_dimension`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_dimension_result`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_import_jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_import_staging_items`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_instrument`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_instrument_version`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_item`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_item_revision`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_item_revision_media`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_norm`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_option`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_scoring_matrix`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_section`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_version_dimension`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_version_item`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_version_item_dimension`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `psych_version_norm`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `result_item_snapshot`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `result_snapshot`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `rombel`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ruang`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `score_adjustment_log`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `soal`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `soal_matching_pair`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `soal_opsi`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `soal_revision`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `soal_revision_media`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `soal_short_answer_text`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `sys_settings`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `attempt`
  ADD CONSTRAINT `fk_attempt_assignment` FOREIGN KEY (`prepared_assignment_id`) REFERENCES `prepared_assignment` (`id`),
  ADD CONSTRAINT `fk_attempt_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`),
  ADD CONSTRAINT `fk_attempt_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`),
  ADD CONSTRAINT `fk_attempt_pk` FOREIGN KEY (`peserta_kegiatan_id`) REFERENCES `peserta_kegiatan` (`id`),
  ADD CONSTRAINT `fk_attempt_root_jadwal` FOREIGN KEY (`root_jadwal_id`) REFERENCES `jadwal` (`id`),
  ADD CONSTRAINT `fk_attempt_supersedes` FOREIGN KEY (`supersedes_attempt_id`) REFERENCES `attempt` (`id`);

ALTER TABLE `attempt_active_lock`
  ADD CONSTRAINT `fk_active_lock_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_active_lock_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE CASCADE;

ALTER TABLE `attempt_answer_mutations`
  ADD CONSTRAINT `fk_answer_mutation_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_answer_mutation_item` FOREIGN KEY (`prepared_assignment_item_id`) REFERENCES `prepared_assignment_item` (`id`);

ALTER TABLE `attempt_client_event`
  ADD CONSTRAINT `fk_client_event_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE;

ALTER TABLE `attempt_control_operations`
  ADD CONSTRAINT `fk_attempt_control_actor` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `attempt_pause_event`
  ADD CONSTRAINT `fk_pause_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pause_ended_by` FOREIGN KEY (`ended_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_pause_started_by` FOREIGN KEY (`started_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `attempt_response`
  ADD CONSTRAINT `fk_response_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_response_item` FOREIGN KEY (`prepared_assignment_item_id`) REFERENCES `prepared_assignment_item` (`id`);

ALTER TABLE `attempt_time_adjustment`
  ADD CONSTRAINT `fk_time_adjust_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_time_adjust_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `bank_soal`
  ADD CONSTRAINT `fk_bank_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_bank_kegiatan` FOREIGN KEY (`kegiatan_id`) REFERENCES `kegiatan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bank_mapel` FOREIGN KEY (`mapel_id`) REFERENCES `mata_pelajaran` (`id`),
  ADD CONSTRAINT `fk_bank_updater` FOREIGN KEY (`updated_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `bank_type_config`
  ADD CONSTRAINT `fk_bank_type_bank` FOREIGN KEY (`bank_soal_id`) REFERENCES `bank_soal` (`id`) ON DELETE CASCADE;

ALTER TABLE `credential_operations`
  ADD CONSTRAINT `fk_credential_operation_actor` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `import_jobs`
  ADD CONSTRAINT `fk_import_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `import_staging_items`
  ADD CONSTRAINT `fk_staging_job` FOREIGN KEY (`import_job_id`) REFERENCES `import_jobs` (`id`) ON DELETE CASCADE;

ALTER TABLE `jadwal`
  ADD CONSTRAINT `fk_jadwal_bank` FOREIGN KEY (`bank_soal_id`) REFERENCES `bank_soal` (`id`),
  ADD CONSTRAINT `fk_jadwal_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_jadwal_finalizer` FOREIGN KEY (`results_finalized_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_jadwal_kegiatan` FOREIGN KEY (`kegiatan_id`) REFERENCES `kegiatan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_jadwal_parent` FOREIGN KEY (`parent_jadwal_id`) REFERENCES `jadwal` (`id`),
  ADD CONSTRAINT `fk_jadwal_psych` FOREIGN KEY (`psych_instrument_id`) REFERENCES `psych_instrument` (`id`),
  ADD CONSTRAINT `fk_jadwal_psych_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`);

ALTER TABLE `jadwal_operations`
  ADD CONSTRAINT `fk_jadwal_operation_actor` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_jadwal_operation_result` FOREIGN KEY (`result_jadwal_id`) REFERENCES `jadwal` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_jadwal_operation_root` FOREIGN KEY (`root_jadwal_id`) REFERENCES `jadwal` (`id`);

ALTER TABLE `jadwal_peserta_target`
  ADD CONSTRAINT `fk_target_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_target_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_target_pk` FOREIGN KEY (`peserta_kegiatan_id`) REFERENCES `peserta_kegiatan` (`id`),
  ADD CONSTRAINT `fk_target_supersede_attempt` FOREIGN KEY (`supersede_attempt_id`) REFERENCES `attempt` (`id`) ON DELETE NO ACTION;

ALTER TABLE `jadwal_type_selection`
  ADD CONSTRAINT `fk_jadwal_type_selection_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`) ON DELETE CASCADE;

ALTER TABLE `kegiatan`
  ADD CONSTRAINT `fk_kegiatan_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `live_scoring_config`
  ADD CONSTRAINT `fk_live_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_live_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `media_assets`
  ADD CONSTRAINT `fk_media_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `official_result_pointer`
  ADD CONSTRAINT `fk_official_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`),
  ADD CONSTRAINT `fk_official_pk` FOREIGN KEY (`peserta_kegiatan_id`) REFERENCES `peserta_kegiatan` (`id`),
  ADD CONSTRAINT `fk_official_root_jadwal` FOREIGN KEY (`root_jadwal_id`) REFERENCES `jadwal` (`id`),
  ADD CONSTRAINT `fk_official_snapshot` FOREIGN KEY (`result_snapshot_id`) REFERENCES `result_snapshot` (`id`);

ALTER TABLE `participant_operations`
  ADD CONSTRAINT `fk_participant_operation_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_participant_operation_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_participant_operation_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`) ON DELETE CASCADE;

ALTER TABLE `peserta`
  ADD CONSTRAINT `fk_peserta_rombel` FOREIGN KEY (`rombel_id`) REFERENCES `rombel` (`id`);

ALTER TABLE `peserta_kegiatan`
  ADD CONSTRAINT `fk_pk_kegiatan` FOREIGN KEY (`kegiatan_id`) REFERENCES `kegiatan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pk_peserta` FOREIGN KEY (`peserta_id`) REFERENCES `peserta` (`id`),
  ADD CONSTRAINT `fk_pk_ruang` FOREIGN KEY (`ruang_id`) REFERENCES `ruang` (`id`);

ALTER TABLE `prepared_assignment`
  ADD CONSTRAINT `fk_assignment_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_assignment_jadwal` FOREIGN KEY (`generated_for_jadwal_id`) REFERENCES `jadwal` (`id`),
  ADD CONSTRAINT `fk_assignment_pk` FOREIGN KEY (`peserta_kegiatan_id`) REFERENCES `peserta_kegiatan` (`id`),
  ADD CONSTRAINT `fk_assignment_psych_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`);

ALTER TABLE `prepared_assignment_item`
  ADD CONSTRAINT `fk_pai_assignment` FOREIGN KEY (`prepared_assignment_id`) REFERENCES `prepared_assignment` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pai_psych_item` FOREIGN KEY (`psych_item_id`) REFERENCES `psych_item` (`id`),
  ADD CONSTRAINT `fk_pai_psych_revision` FOREIGN KEY (`psych_item_revision_id`) REFERENCES `psych_item_revision` (`id`),
  ADD CONSTRAINT `fk_pai_revision` FOREIGN KEY (`soal_revision_id`) REFERENCES `soal_revision` (`id`),
  ADD CONSTRAINT `fk_pai_soal` FOREIGN KEY (`soal_id`) REFERENCES `soal` (`id`);

ALTER TABLE `prepared_assignment_media`
  ADD CONSTRAINT `fk_pam_assignment` FOREIGN KEY (`prepared_assignment_id`) REFERENCES `prepared_assignment` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pam_media` FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`);

ALTER TABLE `psych_dimension`
  ADD CONSTRAINT `fk_dimension_instrument` FOREIGN KEY (`psych_instrument_id`) REFERENCES `psych_instrument` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_dimension_result`
  ADD CONSTRAINT `fk_psych_result_dimension` FOREIGN KEY (`psych_dimension_id`) REFERENCES `psych_dimension` (`id`),
  ADD CONSTRAINT `fk_psych_result_snapshot` FOREIGN KEY (`result_snapshot_id`) REFERENCES `result_snapshot` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_import_jobs`
  ADD CONSTRAINT `fk_psych_import_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_psych_import_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_import_staging_items`
  ADD CONSTRAINT `fk_psych_import_item_job` FOREIGN KEY (`psych_import_job_id`) REFERENCES `psych_import_jobs` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_instrument`
  ADD CONSTRAINT `fk_psych_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_psych_kegiatan` FOREIGN KEY (`kegiatan_id`) REFERENCES `kegiatan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_psych_updater` FOREIGN KEY (`updated_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `psych_instrument_version`
  ADD CONSTRAINT `fk_psych_version_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_psych_version_instrument` FOREIGN KEY (`psych_instrument_id`) REFERENCES `psych_instrument` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_item`
  ADD CONSTRAINT `fk_psych_item_instrument` FOREIGN KEY (`psych_instrument_id`) REFERENCES `psych_instrument` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_item_revision`
  ADD CONSTRAINT `fk_psych_revision_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_psych_revision_item` FOREIGN KEY (`psych_item_id`) REFERENCES `psych_item` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_item_revision_media`
  ADD CONSTRAINT `fk_pmedia_asset` FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`),
  ADD CONSTRAINT `fk_pmedia_revision` FOREIGN KEY (`psych_item_revision_id`) REFERENCES `psych_item_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_norm`
  ADD CONSTRAINT `fk_norm_dimension` FOREIGN KEY (`psych_dimension_id`) REFERENCES `psych_dimension` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_norm_instrument` FOREIGN KEY (`psych_instrument_id`) REFERENCES `psych_instrument` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_option`
  ADD CONSTRAINT `fk_psych_option_revision` FOREIGN KEY (`psych_item_revision_id`) REFERENCES `psych_item_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_scoring_matrix`
  ADD CONSTRAINT `fk_matrix_dimension` FOREIGN KEY (`psych_dimension_id`) REFERENCES `psych_dimension` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_matrix_option` FOREIGN KEY (`psych_option_id`) REFERENCES `psych_option` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_matrix_revision` FOREIGN KEY (`psych_item_revision_id`) REFERENCES `psych_item_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_section`
  ADD CONSTRAINT `fk_psych_section_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_version_dimension`
  ADD CONSTRAINT `fk_psych_version_dimension_dimension` FOREIGN KEY (`psych_dimension_id`) REFERENCES `psych_dimension` (`id`),
  ADD CONSTRAINT `fk_psych_version_dimension_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_version_item`
  ADD CONSTRAINT `fk_psych_version_item_item` FOREIGN KEY (`psych_item_id`) REFERENCES `psych_item` (`id`),
  ADD CONSTRAINT `fk_psych_version_item_revision` FOREIGN KEY (`psych_item_revision_id`) REFERENCES `psych_item_revision` (`id`),
  ADD CONSTRAINT `fk_psych_version_item_section` FOREIGN KEY (`psych_section_id`) REFERENCES `psych_section` (`id`),
  ADD CONSTRAINT `fk_psych_version_item_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_version_item_dimension`
  ADD CONSTRAINT `fk_psych_item_dimension_dimension` FOREIGN KEY (`psych_dimension_id`) REFERENCES `psych_dimension` (`id`),
  ADD CONSTRAINT `fk_psych_item_dimension_item` FOREIGN KEY (`psych_version_item_id`) REFERENCES `psych_version_item` (`id`) ON DELETE CASCADE;

ALTER TABLE `psych_version_norm`
  ADD CONSTRAINT `fk_psych_version_norm_dimension` FOREIGN KEY (`psych_dimension_id`) REFERENCES `psych_dimension` (`id`),
  ADD CONSTRAINT `fk_psych_version_norm_version` FOREIGN KEY (`psych_instrument_version_id`) REFERENCES `psych_instrument_version` (`id`) ON DELETE CASCADE;

ALTER TABLE `result_item_snapshot`
  ADD CONSTRAINT `fk_result_item_prepared` FOREIGN KEY (`prepared_assignment_item_id`) REFERENCES `prepared_assignment_item` (`id`),
  ADD CONSTRAINT `fk_result_item_snapshot` FOREIGN KEY (`result_snapshot_id`) REFERENCES `result_snapshot` (`id`) ON DELETE CASCADE;

ALTER TABLE `result_snapshot`
  ADD CONSTRAINT `fk_result_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`),
  ADD CONSTRAINT `fk_result_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`);

ALTER TABLE `score_adjustment_log`
  ADD CONSTRAINT `fk_score_adjust_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_score_adjust_response` FOREIGN KEY (`attempt_response_id`) REFERENCES `attempt_response` (`id`) ON DELETE CASCADE;

ALTER TABLE `soal`
  ADD CONSTRAINT `fk_soal_bank` FOREIGN KEY (`bank_soal_id`) REFERENCES `bank_soal` (`id`) ON DELETE CASCADE;

ALTER TABLE `soal_matching_pair`
  ADD CONSTRAINT `fk_matching_revision` FOREIGN KEY (`soal_revision_id`) REFERENCES `soal_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `soal_opsi`
  ADD CONSTRAINT `fk_opsi_revision` FOREIGN KEY (`soal_revision_id`) REFERENCES `soal_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `soal_revision`
  ADD CONSTRAINT `fk_revision_creator` FOREIGN KEY (`created_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_revision_soal` FOREIGN KEY (`soal_id`) REFERENCES `soal` (`id`) ON DELETE CASCADE;

ALTER TABLE `soal_revision_media`
  ADD CONSTRAINT `fk_qmedia_asset` FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`),
  ADD CONSTRAINT `fk_qmedia_revision` FOREIGN KEY (`soal_revision_id`) REFERENCES `soal_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `soal_short_answer_text`
  ADD CONSTRAINT `fk_short_answer_revision` FOREIGN KEY (`soal_revision_id`) REFERENCES `soal_revision` (`id`) ON DELETE CASCADE;

ALTER TABLE `sys_settings`
  ADD CONSTRAINT `fk_setting_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

ALTER TABLE `token_control`
  ADD CONSTRAINT `fk_token_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `manager_users` (`id`) ON DELETE SET NULL;

-- Repository-required Phase 5P index missing from the source dump.
ALTER TABLE attempt
  ADD INDEX idx_attempt_root_status_membership
  (root_jadwal_id, status, peserta_kegiatan_id);

-- Query-plan-supported composite index for Attempt START and Susulan target anti-join.
-- The representative MariaDB 10.4 fixture selects this index for the anti-join and
-- includes it in the index-merge plan for the Attempt START lookup.
ALTER TABLE attempt
  ADD INDEX idx_attempt_schedule_membership (jadwal_id, peserta_kegiatan_id);

-- Repository-required Phase 9 manual-score idempotency upgrade. These nullable
-- columns preserve all historical score_adjustment_log rows.
ALTER TABLE score_adjustment_log
  ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER created_at,
  ADD COLUMN payload_hash CHAR(64) NULL AFTER idempotency_key,
  ADD COLUMN result_snapshot_id BIGINT UNSIGNED NULL AFTER payload_hash,
  ADD UNIQUE KEY uq_score_adjustment_idempotency_key (idempotency_key);

-- OP-03: durable per-Attempt Live Edit revision events.
CREATE TABLE `attempt_live_edit_revision` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `attempt_id` bigint(20) UNSIGNED NOT NULL,
  `prepared_assignment_item_id` bigint(20) UNSIGNED NOT NULL,
  `soal_revision_id` bigint(20) UNSIGNED NOT NULL,
  `server_sync_revision` bigint(20) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attempt_live_edit_revision` (`attempt_id`, `prepared_assignment_item_id`, `server_sync_revision`),
  KEY `idx_attempt_live_edit_revision_cursor` (`attempt_id`, `server_sync_revision`),
  CONSTRAINT `fk_live_edit_revision_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `attempt` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_live_edit_revision_item` FOREIGN KEY (`prepared_assignment_item_id`) REFERENCES `prepared_assignment_item` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_live_edit_revision_revision` FOREIGN KEY (`soal_revision_id`) REFERENCES `soal_revision` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
