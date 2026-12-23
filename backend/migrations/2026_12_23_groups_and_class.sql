-- Csoportok (újrahasználható résztvevő-listák) és saját osztály mezők a résztvevőknél.
-- Idempotens: friss és régi sémán is biztonságosan futtatható.
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_23_groups_and_class.sql

-- 1) Csoportok
CREATE TABLE IF NOT EXISTS `participant_groups` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_participant_groups_user` (`user_id`),
  CONSTRAINT `fk_participant_groups_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Csoporttagok (név + e-mail cím a házi feladat kiküldéséhez)
CREATE TABLE IF NOT EXISTS `participant_group_members` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_group_members_group` (`group_id`),
  CONSTRAINT `fk_group_members_group` FOREIGN KEY (`group_id`) REFERENCES `participant_groups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Osztály és tagozat a résztvevőknél ("Saját osztály részére" munkameneteknél)
SET @schema := DATABASE();
SET @has_class_grade := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'participants' AND COLUMN_NAME = 'class_grade');
SET @sql := IF(@has_class_grade = 0,
  'ALTER TABLE `participants` ADD COLUMN `class_grade` VARCHAR(10) NULL DEFAULT NULL AFTER `device_banned`, ADD COLUMN `class_track` CHAR(1) NULL DEFAULT NULL AFTER `class_grade`',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
