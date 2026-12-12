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

# Exercise the unique key itself independently of application code.
"${mysql_cmd[@]}" --execute="CREATE TEMPORARY TABLE cbt_hero_ledger_unique_probe (
  attempt_id BIGINT UNSIGNED NOT NULL,
  mutation_id VARCHAR(100) NOT NULL,
  PRIMARY KEY (attempt_id, mutation_id)
) ENGINE=InnoDB"
"${mysql_cmd[@]}" --execute="INSERT INTO cbt_hero_ledger_unique_probe VALUES (1,'ci-mutation-0001')"
if "${mysql_cmd[@]}" --execute="INSERT INTO cbt_hero_ledger_unique_probe VALUES (1,'ci-mutation-0001')" >/dev/null 2>&1; then
  echo "FAIL: duplicate mutation identity was accepted" >&2
  exit 1
fi
echo "PASS: duplicate mutation identity is rejected by unique constraint"

echo "PASS: Batch 5D MariaDB Answer Sync ledger migration smoke checks"
