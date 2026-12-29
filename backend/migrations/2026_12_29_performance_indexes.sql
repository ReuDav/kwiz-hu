-- Teljesítmény indexek a gyakori listázó lekérdezésekhez.
-- Minden régi indexet lecserél egy bővebb indexre, ami ugyanazzal az oszloppal
-- kezdődik, így a régi index feleslegessé válik (nincs duplikált index).
-- Idempotens: többször is futtatható.
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_29_performance_indexes.sql

SET @schema := DATABASE();

-- 1) quizzes: saját kvízek listája (creator_id + updated_at szerinti rendezés)
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'quizzes' AND INDEX_NAME = 'idx_quizzes_creator_updated');
SET @sql := IF(@has = 0,
  'ALTER TABLE `quizzes` ADD INDEX `idx_quizzes_creator_updated` (`creator_id`, `updated_at`)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'quizzes' AND INDEX_NAME = 'idx_quizzes_creator');
SET @sql := IF(@has > 0, 'ALTER TABLE `quizzes` DROP INDEX `idx_quizzes_creator`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2) quizzes: nyilvános kvízek listája (is_public + updated_at szerinti rendezés)
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'quizzes' AND INDEX_NAME = 'idx_quizzes_public_updated');
SET @sql := IF(@has = 0,
  'ALTER TABLE `quizzes` ADD INDEX `idx_quizzes_public_updated` (`is_public`, `updated_at`)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'quizzes' AND INDEX_NAME = 'idx_quizzes_public');
SET @sql := IF(@has > 0, 'ALTER TABLE `quizzes` DROP INDEX `idx_quizzes_public`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) sessions: hoszt munkamenet-listája (host_id + created_at szerinti rendezés)
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'sessions' AND INDEX_NAME = 'idx_sessions_host_created');
SET @sql := IF(@has = 0,
  'ALTER TABLE `sessions` ADD INDEX `idx_sessions_host_created` (`host_id`, `created_at`)',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @schema AND TABLE_NAME = 'sessions' AND INDEX_NAME = 'idx_sessions_host');
SET @sql := IF(@has > 0, 'ALTER TABLE `sessions` DROP INDEX `idx_sessions_host`', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
