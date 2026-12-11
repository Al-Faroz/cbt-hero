#!/usr/bin/env bash
set -euo pipefail

: "${MYSQL_HOST:=127.0.0.1}"
: "${MYSQL_PORT:=3306}"
: "${MYSQL_USER:=root}"
: "${MYSQL_PASSWORD:?MYSQL_PASSWORD is required}"

mysql_cmd=(mysql --protocol=TCP --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$MYSQL_USER" --password="$MYSQL_PASSWORD" --default-character-set=utf8mb4 --ssl=0)

"${mysql_cmd[@]}" -e "CREATE DATABASE cbt_hero_phase9_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

"${mysql_cmd[@]}" cbt_hero_phase9_test <<'SQL'
CREATE TABLE score_adjustment_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attempt_response_id BIGINT UNSIGNED NOT NULL,
    old_manual_score DECIMAL(10,4) NULL,
    new_manual_score DECIMAL(10,4) NOT NULL,
    old_effective_score DECIMAL(10,4) NULL,
    new_effective_score DECIMAL(10,4) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL

"${mysql_cmd[@]}" cbt_hero_phase9_test < docs/CBT-HERO_PHASE_9_MANUAL_SCORE_IDEMPOTENCY_UPGRADE.sql

column_count=$("${mysql_cmd[@]}" --batch --skip-column-names cbt_hero_phase9_test -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'score_adjustment_log' AND COLUMN_NAME IN ('idempotency_key','payload_hash','result_snapshot_id')")
index_count=$("${mysql_cmd[@]}" --batch --skip-column-names cbt_hero_phase9_test -e "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'score_adjustment_log' AND INDEX_NAME = 'uq_score_adjustment_idempotency_key' AND NON_UNIQUE = 0")

[[ "$column_count" == "3" ]] || { echo "Expected 3 idempotency columns, found $column_count"; exit 1; }
[[ "$index_count" -ge "1" ]] || { echo "Unique idempotency index missing"; exit 1; }

"${mysql_cmd[@]}" cbt_hero_phase9_test <<'SQL'
INSERT INTO score_adjustment_log (attempt_response_id,new_manual_score,new_effective_score,reason)
VALUES (1,1,1,'legacy row one'),(2,2,2,'legacy row two');
INSERT INTO score_adjustment_log (attempt_response_id,new_manual_score,new_effective_score,reason,idempotency_key,payload_hash)
VALUES (3,3,3,'idempotent row','manual-key-0001',REPEAT('a',64));
SQL

if "${mysql_cmd[@]}" cbt_hero_phase9_test -e "INSERT INTO score_adjustment_log (attempt_response_id,new_manual_score,new_effective_score,reason,idempotency_key,payload_hash) VALUES (4,4,4,'duplicate key','manual-key-0001',REPEAT('b',64))" 2>/dev/null; then
    echo "Duplicate idempotency key was unexpectedly accepted"
    exit 1
fi

echo "MariaDB Phase 9 migration: PASS (3 columns, unique key, legacy NULL rows, duplicate rejection)"
