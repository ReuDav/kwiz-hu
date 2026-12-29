-- Házi feladat ablak (metről meddig tölthető ki), újrapróbálkozások és
-- „nem sikerült elsőre" jelző. Idempotens: friss és régi sémán is fut.
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_28_homework_window_retry.sql

SET @schema := DATABASE();

-- 1) Munkamenet nyitási időpontja
SET @has_opens_at := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'sessions' AND COLUMN_NAME = 'opens_at');
SET @sql := IF(@has_opens_at = 0,
  'ALTER TABLE `sessions` ADD COLUMN `opens_at` DATETIME NULL DEFAULT NULL AFTER `question_started_at`',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2) Válaszok: próbálkozások száma, első próbálkozás eredménye
SET @has_attempt := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'responses' AND COLUMN_NAME = 'attempt_count');
SET @sql := IF(@has_attempt = 0,
  'ALTER TABLE `responses` ADD COLUMN `attempt_count` INT NOT NULL DEFAULT 1 AFTER `points_earned`, ADD COLUMN `first_try_correct` TINYINT(1) NULL DEFAULT NULL AFTER `attempt_count`, ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL AFTER `first_try_correct`',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) Résztvevők: függő újrapróbálkozás és felhasznált próbálkozások
SET @has_retry := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'participants' AND COLUMN_NAME = 'retry_question_id');
SET @sql := IF(@has_retry = 0,
  'ALTER TABLE `participants` ADD COLUMN `retry_question_id` INT UNSIGNED NULL DEFAULT NULL AFTER `current_question_index`, ADD COLUMN `retries_used` INT NOT NULL DEFAULT 0 AFTER `retry_question_id`',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4) Meglévő válaszok első próbálkozásának visszapótlása
UPDATE `responses` SET `first_try_correct` = `is_correct`
  WHERE `first_try_correct` IS NULL AND `is_correct` IS NOT NULL;
