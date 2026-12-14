#!/usr/bin/env bash
set -euo pipefail

: "${MYSQL_HOST:=127.0.0.1}"
: "${MYSQL_PORT:=3306}"
: "${MYSQL_USER:=root}"
: "${MYSQL_PASSWORD:=cbt-hero-ci}"
: "${MYSQL_DATABASE:=cbt_hero_batch5f_test}"

mysql_cmd=(mysql --protocol=TCP --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$MYSQL_USER" "$MYSQL_DATABASE")
export MYSQL_PWD="$MYSQL_PASSWORD"

"${mysql_cmd[@]}" < docs/CBT-HERO_SCHEMA_v1.0.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_6D_ANSWER_SYNC_PAYLOAD_HASH_UPGRADE.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql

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

category_column="$(query "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_instrument' AND COLUMN_NAME='category'")"
assert_equals "1" "$category_column" "instrument stores school psychology category"

for table in psych_instrument_version psych_section psych_version_item psych_version_dimension psych_version_norm psych_version_item_dimension; do
  engine="$(query "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'")"
  assert_equals "InnoDB" "$engine" "$table uses InnoDB"
done

assert_equals "1" "$(query "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_instrument_version' AND INDEX_NAME='uq_psych_instrument_version' AND NON_UNIQUE=0")" "instrument version number is unique"
assert_equals "1" "$(query "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_version_item' AND INDEX_NAME='uq_psych_version_sequence' AND NON_UNIQUE=0")" "item sequence is unique per version"
assert_equals "1" "$(query "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='psych_version_item_dimension' AND INDEX_NAME='uq_psych_version_item_dimension' AND NON_UNIQUE=0")" "dimension allocation is unique per version item"

for table in prepared_assignment jadwal; do
  fk="$(query "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND COLUMN_NAME='psych_instrument_version_id' AND REFERENCED_TABLE_NAME='psych_instrument_version'")"
  assert_equals "1" "$fk" "$table pins the exact Psychology version"
done

suffix="$(date +%s)-$RANDOM"
kegiatan_id="$(query "INSERT INTO kegiatan (nama,jenis,tahun_pelajaran,semester,status) VALUES ('Batch 5F CI $suffix','PSIKOLOGIS','2026/2027','GANJIL','DRAFT'); SELECT LAST_INSERT_ID()")"
instrument_id="$(query "INSERT INTO psych_instrument (kegiatan_id,nama,status,scoring_model) VALUES ($kegiatan_id,'Psychology CI $suffix','DRAFT','MATRIX'); SELECT LAST_INSERT_ID()")"
dimension_id="$(query "INSERT INTO psych_dimension (psych_instrument_id,code,name) VALUES ($instrument_id,'D1','Dimension CI'); SELECT LAST_INSERT_ID()")"
item_id="$(query "INSERT INTO psych_item (psych_instrument_id,stable_key) VALUES ($instrument_id,'item-$suffix'); SELECT LAST_INSERT_ID()")"
revision_id="$(query "INSERT INTO psych_item_revision (psych_item_id,revision_no,item_type,content_html) VALUES ($item_id,1,'CHOICE','<p>CI item</p>'); SELECT LAST_INSERT_ID()")"
version_id="$(query "INSERT INTO psych_instrument_version (psych_instrument_id,version_no,version_label,status,scoring_model,fingerprint) VALUES ($instrument_id,1,'v1','READY','MATRIX',REPEAT('a',64)); SELECT LAST_INSERT_ID()")"
section_id="$(query "INSERT INTO psych_section (psych_instrument_version_id,section_key,name,section_type,response_mode) VALUES ($version_id,'OBJ','Objective','OBJECTIVE','SINGLE_CHOICE'); SELECT LAST_INSERT_ID()")"
version_item_id="$(query "INSERT INTO psych_version_item (psych_instrument_version_id,psych_section_id,psych_item_id,psych_item_revision_id,sequence_no,max_point) VALUES ($version_id,$section_id,$item_id,$revision_id,1,1); SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO psych_version_dimension (psych_instrument_version_id,psych_dimension_id) VALUES ($version_id,$dimension_id)"
"${mysql_cmd[@]}" --execute="INSERT INTO psych_version_item_dimension (psych_version_item_id,psych_dimension_id,weight_percent) VALUES ($version_item_id,$dimension_id,100)"
assert_equals "1" "$(query "SELECT COUNT(*) FROM psych_version_item_dimension WHERE psych_version_item_id=$version_item_id AND psych_dimension_id=$dimension_id AND weight_percent=100")" "versioned item dimension allocation persists"

if "${mysql_cmd[@]}" --execute="INSERT INTO psych_version_item_dimension (psych_version_item_id,psych_dimension_id,weight_percent) VALUES ($version_item_id,$dimension_id,50)" >/dev/null 2>&1; then
  echo "FAIL: duplicate item-dimension allocation accepted" >&2
  exit 1
fi
echo "PASS: duplicate item-dimension allocation rejected"

echo "PASS: Batch 5F Psychology versioning migration and MariaDB constraints"
