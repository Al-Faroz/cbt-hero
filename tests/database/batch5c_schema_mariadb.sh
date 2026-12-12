#!/usr/bin/env bash
set -euo pipefail

: "${MYSQL_HOST:=127.0.0.1}"
: "${MYSQL_PORT:=3306}"
: "${MYSQL_USER:=root}"
: "${MYSQL_PASSWORD:=cbt-hero-ci}"
: "${MYSQL_DATABASE:=cbt_hero_batch5c_test}"

mysql_cmd=(mysql --protocol=TCP --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$MYSQL_USER" "$MYSQL_DATABASE")
export MYSQL_PWD="$MYSQL_PASSWORD"

"${mysql_cmd[@]}" < docs/CBT-HERO_SCHEMA_v1.0.sql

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

# The Batch 5C runtime depends on these durable InnoDB structures.
for table in jadwal jadwal_peserta_target jadwal_operations prepared_assignment prepared_assignment_item; do
  engine="$(query "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'")"
  assert_equals "InnoDB" "$engine" "$table uses InnoDB"
done

# Build a minimal, isolated academic schedule and participant fixture.
suffix="$(date +%s)-$RANDOM"
query "INSERT INTO manager_users (username,nama,password_hash,role,status)
       VALUES ('ci-5c-$suffix','Batch 5C CI','not-a-login-secret','ADMIN','ACTIVE')"
query "INSERT INTO rombel (tingkat,kode_rombel,display_name,status)
       VALUES (7,'C5$suffix','Batch 5C CI','ACTIVE')"
rombel_id="$(query "SELECT LAST_INSERT_ID()")"
query "INSERT INTO peserta (nisn,nama,jenis_kelamin,rombel_id,status)
       VALUES ('N5$suffix','Batch 5C Participant','L',$rombel_id,'ACTIVE')"
peserta_id="$(query "SELECT LAST_INSERT_ID()")"
query "INSERT INTO kegiatan (nama,jenis,tahun_pelajaran,semester,status)
       VALUES ('Batch 5C CI','AKADEMIK','2026/2027','GANJIL','DRAFT')"
kegiatan_id="$(query "SELECT LAST_INSERT_ID()")"
query "INSERT INTO peserta_kegiatan
       (kegiatan_id,peserta_id,nisn_snapshot,nama_snapshot,jenis_kelamin_snapshot,rombel_snapshot,assignment_source)
       VALUES ($kegiatan_id,$peserta_id,'N5$suffix','Batch 5C Participant','L','7-CI','UNKNOWN')"
membership_id="$(query "SELECT LAST_INSERT_ID()")"
query "INSERT INTO jadwal (kegiatan_id,jenis_jadwal,mulai_at,batas_mulai_at,durasi_seconds,access_state)
       VALUES ($kegiatan_id,'MAIN',NOW(),DATE_ADD(NOW(), INTERVAL 1 HOUR),3600,'BUKA')"
root_jadwal_id="$(query "SELECT LAST_INSERT_ID()")"
query "INSERT INTO jadwal (kegiatan_id,parent_jadwal_id,jenis_jadwal,mulai_at,batas_mulai_at,durasi_seconds,access_state)
       VALUES ($kegiatan_id,$root_jadwal_id,'SUSULAN',NOW(),DATE_ADD(NOW(), INTERVAL 1 HOUR),3600,'BUKA')"
susulan_id="$(query "SELECT LAST_INSERT_ID()")"

query "INSERT INTO jadwal_peserta_target (jadwal_id,peserta_kegiatan_id,target_mode,status)
       VALUES ($susulan_id,$membership_id,'FIRST_ATTEMPT','TARGETED')"
if query "INSERT INTO jadwal_peserta_target (jadwal_id,peserta_kegiatan_id,target_mode,status)
           VALUES ($susulan_id,$membership_id,'FIRST_ATTEMPT','TARGETED')" >/dev/null 2>&1; then
  echo "FAIL: duplicate Susulan participant target was accepted" >&2
  exit 1
fi
echo "PASS: Susulan target uniqueness prevents duplicate participant targets"

query "INSERT INTO jadwal_operations (idempotency_key,action,root_jadwal_id,result_jadwal_id,payload_hash,status)
       VALUES ('ci-5c-$suffix','PREPARE_JADWAL',$root_jadwal_id,$root_jadwal_id,REPEAT('a',64),'COMPLETED')"
if query "INSERT INTO jadwal_operations (idempotency_key,action,root_jadwal_id,result_jadwal_id,payload_hash,status)
           VALUES ('ci-5c-$suffix','PREPARE_JADWAL',$root_jadwal_id,$root_jadwal_id,REPEAT('a',64),'COMPLETED')" >/dev/null 2>&1; then
  echo "FAIL: duplicate Preparation idempotency key was accepted" >&2
  exit 1
fi
echo "PASS: Preparation idempotency key uniqueness is enforced"

echo "PASS: Batch 5C MariaDB schema/constraint smoke checks"
