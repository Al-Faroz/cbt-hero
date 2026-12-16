-- CBT-HERO — targeted repair for the missing Psychology category column
-- Context: the 2026-12-16 cbt_hero dump contains the Batch 5F versioning
-- tables, but psych_instrument.category (added by the 5F upgrade) is absent.
--
-- SAFETY:
-- 1. Take a database backup before running this script.
-- 2. Select the intended database first. This script changes only cbt_hero.
-- 3. This script adds one nullable metadata column only. It does not update
--    existing instrument rows or guess their category.
-- 4. Existing NULL categories must be explicitly selected by the Operator.

SET @cbt_schema := DATABASE();

SELECT @cbt_schema AS selected_database;

SELECT COUNT(*) INTO @cbt_table_exists
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = @cbt_schema
  AND TABLE_NAME = 'psych_instrument';

SELECT COUNT(*) INTO @cbt_category_exists
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = @cbt_schema
  AND TABLE_NAME = 'psych_instrument'
  AND COLUMN_NAME = 'category';

SET @cbt_repair_sql := CASE
    WHEN @cbt_schema = 'cbt_hero'
         AND @cbt_table_exists = 1
         AND @cbt_category_exists = 0
    THEN 'ALTER TABLE `psych_instrument` ADD COLUMN `category` VARCHAR(40) NULL AFTER `nama`'
    ELSE 'SELECT ''SKIPPED: wrong database, table missing, or category column already exists'' AS repair_status'
END;

PREPARE cbt_repair_stmt FROM @cbt_repair_sql;
EXECUTE cbt_repair_stmt;
DEALLOCATE PREPARE cbt_repair_stmt;

SELECT
    CASE
        WHEN @cbt_schema <> 'cbt_hero' THEN 'NOT RUN: select cbt_hero first'
        WHEN @cbt_table_exists = 0 THEN 'GAP: psych_instrument table is missing'
        WHEN EXISTS (
            SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = @cbt_schema
              AND TABLE_NAME = 'psych_instrument'
              AND COLUMN_NAME = 'category'
        ) THEN 'PASS: psych_instrument.category exists'
        ELSE 'GAP: category column was not added'
    END AS schema_repair_status;
