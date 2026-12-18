-- Prémium kérdéstípusok: question_type ENUM + metadata_json
-- Friss és régi sémán is biztonságosan futtatható (idempotens).
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_17_premium_question_types.sql

SET @schema := DATABASE();

SET @has_type := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'questions' AND COLUMN_NAME = 'type');
SET @has_question_type := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'questions' AND COLUMN_NAME = 'question_type');

-- 1) Régi `type` oszlop átnevezése `question_type`-ra (csak ha a régi oszlop létezik)
SET @did_rename := IF(@has_type > 0 AND @has_question_type = 0, 1, 0);
SET @sql := IF(@did_rename = 1,
  'ALTER TABLE `questions` CHANGE COLUMN `type` `question_type` VARCHAR(40) NOT NULL DEFAULT ''multiple_choice''',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2) Régi értékek átnevezése (csak ha az oszlop most lett átnevezve)
UPDATE `questions` SET `question_type` = 'multiple_select' WHERE @did_rename = 1 AND `question_type` = 'multiple_choice';
UPDATE `questions` SET `question_type` = 'multiple_choice' WHERE @did_rename = 1 AND `question_type` = 'single_choice';
UPDATE `questions` SET `question_type` = 'fill_in_the_blank' WHERE @did_rename = 1 AND `question_type` = 'fill_blank';

-- 3) Végleges ENUM beállítása
ALTER TABLE `questions`
  MODIFY COLUMN `question_type` ENUM(
    'multiple_choice', 'multiple_select', 'true_false',
    'fill_in_the_blank', 'open_ended', 'poll',
    'reorder', 'match', 'drag_and_drop',
    'hotspot', 'draw', 'audio_response', 'video_response', 'slide'
  ) NOT NULL DEFAULT 'multiple_choice';

-- 4) Metaadat mező hozzáadása, ha még nincs
SET @has_meta := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'questions' AND COLUMN_NAME = 'metadata_json');
SET @sql := IF(@has_meta = 0,
  'ALTER TABLE `questions` ADD COLUMN `metadata_json` JSON NULL AFTER `explanation`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
