#!/usr/bin/env bash
set -euo pipefail

: "${MYSQL_HOST:=127.0.0.1}"
: "${MYSQL_PORT:=3306}"
: "${MYSQL_USER:=root}"
: "${MYSQL_PASSWORD:=cbt-hero-ci}"
: "${MYSQL_DATABASE:=cbt_hero_batch5d_test}"

mysql_cmd=(mysql --protocol=TCP --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$MYSQL_USER" "$MYSQL_DATABASE")
export MYSQL_PWD="$MYSQL_PASSWORD"

"${mysql_cmd[@]}" < docs/CBT-HERO_SCHEMA_v1.0.sql
"${mysql_cmd[@]}" < docs/CBT-HERO_PHASE_6D_ANSWER_SYNC_IDEMPOTENCY_UPGRADE.sql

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

engine="$(query "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attempt_answer_mutations'")"
assert_equals "InnoDB" "$engine" "durable Answer Sync ledger uses InnoDB"

unique_key="$(query "SELECT COUNT(*) FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attempt_answer_mutations'
                      AND INDEX_NAME='uq_attempt_answer_mutation' AND NON_UNIQUE=0
                      AND COLUMN_NAME IN ('attempt_id','mutation_id')")"
assert_equals "2" "$unique_key" "ledger enforces unique Attempt + mutation identity"

item_index="$(query "SELECT COUNT(*) FROM information_schema.STATISTICS
                     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attempt_answer_mutations'
                       AND INDEX_NAME='idx_answer_mutation_item'
                       AND COLUMN_NAME IN ('attempt_id','prepared_assignment_item_id','client_revision')")"
assert_equals "3" "$item_index" "ledger supports item/revision lookup"

foreign_keys="$(query "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
                       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='attempt_answer_mutations'
                         AND REFERENCED_TABLE_NAME IN ('attempt','prepared_assignment_item')")"
assert_equals "2" "$foreign_keys" "ledger references Attempt and assigned item ownership"

# Insert a real FK-backed Attempt + assigned item, then exercise the production ledger.
suffix="$(date +%s)-$RANDOM"
"${mysql_cmd[@]}" --execute="INSERT INTO rombel (tingkat,kode_rombel,display_name,status)
  VALUES (7,'D5$suffix','Batch 5D CI','ACTIVE')"
rombel_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO peserta (nisn,nama,jenis_kelamin,rombel_id,status)
  VALUES ('N5$suffix','Batch 5D Participant','L',$rombel_id,'ACTIVE')"
peserta_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO kegiatan (nama,jenis,tahun_pelajaran,semester,status)
  VALUES ('Batch 5D CI','AKADEMIK','2026/2027','GANJIL','DRAFT')"
kegiatan_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO peserta_kegiatan
  (kegiatan_id,peserta_id,nisn_snapshot,nama_snapshot,jenis_kelamin_snapshot,rombel_snapshot,assignment_source)
  VALUES ($kegiatan_id,$peserta_id,'N5$suffix','Batch 5D Participant','L','7-CI','UNKNOWN')"
membership_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO jadwal
  (kegiatan_id,jenis_jadwal,mulai_at,batas_mulai_at,durasi_seconds,access_state)
  VALUES ($kegiatan_id,'MAIN',NOW(),DATE_ADD(NOW(), INTERVAL 1 HOUR),3600,'BUKA')"
jadwal_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO prepared_assignment
  (generated_for_jadwal_id,peserta_kegiatan_id,assignment_seq,status)
  VALUES ($jadwal_id,$membership_id,1,'READY')"
assignment_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO prepared_assignment_item
  (prepared_assignment_id,sequence_no,metadata_json)
  VALUES ($assignment_id,1,'{}')"
item_id="$(query "SELECT LAST_INSERT_ID()")"
"${mysql_cmd[@]}" --execute="INSERT INTO attempt
  (peserta_id,peserta_kegiatan_id,jadwal_id,root_jadwal_id,prepared_assignment_id,
   attempt_no,status,client_uuid,client_generation,auth_generation,start_at,deadline_at,
   duration_seconds_snapshot,nama_snapshot,rombel_snapshot)
  VALUES ($peserta_id,$membership_id,$jadwal_id,$jadwal_id,$assignment_id,
   1,'ACTIVE','ci-client-$suffix',1,1,NOW(),DATE_ADD(NOW(), INTERVAL 1 HOUR),
   3600,'Batch 5D Participant','7-CI')"
attempt_id="$(query "SELECT LAST_INSERT_ID()")"

"${mysql_cmd[@]}" --execute="INSERT INTO attempt_answer_mutations
  (attempt_id,mutation_id,prepared_assignment_item_id,client_revision,server_revision)
  VALUES ($attempt_id,'ci-mutation-$suffix',$item_id,1,1)"
if "${mysql_cmd[@]}" --execute="INSERT INTO attempt_answer_mutations
  (attempt_id,mutation_id,prepared_assignment_item_id,client_revision,server_revision)
  VALUES ($attempt_id,'ci-mutation-$suffix',$item_id,1,1)" >/dev/null 2>&1; then
  echo "FAIL: duplicate Attempt mutation identity was accepted" >&2
  exit 1
fi
echo "PASS: real ledger rejects duplicate Attempt mutation identity"

# A mutation cannot be attached to an item from a different/nonexistent assignment.
if "${mysql_cmd[@]}" --execute="INSERT INTO attempt_answer_mutations
  (attempt_id,mutation_id,prepared_assignment_item_id,client_revision,server_revision)
  VALUES ($attempt_id,'ci-invalid-$suffix',999999999,1,2)" >/dev/null 2>&1; then
  echo "FAIL: ledger accepted a mutation for a nonexistent assigned item" >&2
  exit 1
fi
echo "PASS: ledger foreign key rejects nonexistent assigned items"

echo "PASS: Batch 5D MariaDB Answer Sync ledger migration smoke checks"
