#!/usr/bin/env bash
set -euo pipefail

: "${MYSQL_HOST:=127.0.0.1}"
: "${MYSQL_PORT:=3306}"
: "${MYSQL_USER:=root}"
: "${MYSQL_PASSWORD:=cbt-hero-ci}"
: "${MYSQL_DATABASE:=cbt_hero_batch5g_test}"

mysql_cmd=(mysql --protocol=TCP --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$MYSQL_USER" "$MYSQL_DATABASE")
export MYSQL_PWD="$MYSQL_PASSWORD"

# Rebuild a disposable database in the exact supported upgrade order.
"${mysql_cmd[@]}" < docs/CBT-HERO_SCHEMA_v1.0.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_5G_PSYCHOLOGY_DIMENSION_SNAPSHOT_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_5H_PSYCHOLOGY_POPULATION_NORM_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_5I_PSYCHOLOGY_IMPORT_STAGING_UPGRADE.sql

query() {
  "${mysql_cmd[@]}" --batch --skip-column-names --execute="$1"
}
assert_equals() {
  local expected="$1" actual="$2" label="$3"
  if [[ "$actual" != "$expected" ]]; then
    echo "FAIL: $label (expected=$expected actual=$actual)" >&2
    exit 1
  fi
  echo "PASS: $label"
}

assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_import_jobs'")" "Psychology import jobs staging table exists"
assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_import_staging_items'")" "Psychology import staging rows table exists"
assert_equals "1" "$(query "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_import_staging_items' AND INDEX_NAME='uq_psych_import_row'")" "Psychology import staging row uniqueness exists"

assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attempt_answer_mutations' AND COLUMN_NAME='payload_hash' AND DATA_TYPE='char' AND CHARACTER_MAXIMUM_LENGTH=64")" "Answer Sync ledger stores SHA-256 payload fingerprint"
assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_version_dimension' AND COLUMN_NAME='dimension_code_snapshot'")" "instrument version freezes dimension code"
assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_version_dimension' AND COLUMN_NAME='dimension_name_snapshot'")" "instrument version freezes dimension name"
assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_dimension_result' AND COLUMN_NAME='dimension_code_snapshot'")" "result snapshot stores dimension code"
assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_dimension_result' AND COLUMN_NAME='dimension_name_snapshot'")" "result snapshot stores dimension name"
assert_equals "1" "$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='prepared_assignment' AND COLUMN_NAME='psych_population_key_snapshot' AND CHARACTER_MAXIMUM_LENGTH=64")" "prepared Psychology assignment freezes population key"
assert_equals "1" "$(query "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='prepared_assignment' AND INDEX_NAME='idx_assignment_psych_population'")" "population key lookup index exists"

suffix="$(date +%s)-$RANDOM"
kegiatan_id="$(query "INSERT INTO kegiatan (nama,jenis,tahun_pelajaran,semester,status) VALUES ('Batch 5G CI $suffix','PSIKOLOGIS','2026/2027','GANJIL','DRAFT'); SELECT LAST_INSERT_ID()")"
instrument_id="$(query "INSERT INTO psych_instrument (kegiatan_id,nama,status,scoring_model) VALUES ($kegiatan_id,'Psychology 5G $suffix','DRAFT','MATRIX'); SELECT LAST_INSERT_ID()")"
dimension_id="$(query "INSERT INTO psych_dimension (psych_instrument_id,code,name) VALUES ($instrument_id,'D5G','Dimensi Sebelum'); SELECT LAST_INSERT_ID()")"
version_id="$(query "INSERT INTO psych_instrument_version (psych_instrument_id,version_no,version_label,status,scoring_model,fingerprint) VALUES ($instrument_id,1,'v1','READY','MATRIX',REPEAT('5',64)); SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO psych_version_dimension (psych_instrument_version_id,psych_dimension_id,dimension_code_snapshot,dimension_name_snapshot,sort_order) VALUES ($version_id,$dimension_id,'D5G','Dimensi Sebelum',1)"
"${mysql_cmd[@]}" --execute="UPDATE psych_dimension SET code='D5G_RENAMED',name='Dimensi Sesudah' WHERE id=$dimension_id"
assert_equals "D5G|Dimensi Sebelum" "$(query "SELECT CONCAT(dimension_code_snapshot,'|',dimension_name_snapshot) FROM psych_version_dimension WHERE psych_instrument_version_id=$version_id AND psych_dimension_id=$dimension_id")" "published version labels remain unchanged after master dimension rename"

echo "PASS: Batch 5G MariaDB migration and snapshot contract"
