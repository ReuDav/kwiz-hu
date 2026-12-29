-- Wayground kvízplatform - MySQL / MariaDB séma
-- Futtatás: mysql -u root < backend/schema.sql
-- Motor: InnoDB, karakterkódolás: utf8mb4_unicode_ci

CREATE DATABASE IF NOT EXISTS `wayground`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `wayground`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `discussion_likes`;
DROP TABLE IF EXISTS `discussion_comments`;
DROP TABLE IF EXISTS `discussion_posts`;
DROP TABLE IF EXISTS `participant_group_members`;
DROP TABLE IF EXISTS `participant_groups`;
DROP TABLE IF EXISTS `rate_limits`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `responses`;
DROP TABLE IF EXISTS `participants`;
DROP TABLE IF EXISTS `sessions`;
DROP TABLE IF EXISTS `questions`;
DROP TABLE IF EXISTS `quizzes`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Hosztok / felhasználók
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `totp_secret` VARCHAR(64) NULL,
  `backup_codes_json` JSON NULL,
  `password_changed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Kvízek
CREATE TABLE `quizzes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `creator_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  `category` VARCHAR(100) NULL,
  `is_public` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_quizzes_creator_updated` (`creator_id`, `updated_at`),
  KEY `idx_quizzes_public_updated` (`is_public`, `updated_at`),
  CONSTRAINT `fk_quizzes_creator` FOREIGN KEY (`creator_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Kérdések
-- question_type: multiple_choice | multiple_select | true_false | fill_in_the_blank | open_ended |
--   poll | reorder | match | drag_and_drop | hotspot | draw | slide |
--   math_response | graphing | hot_text | categorize | drop_down | labeling | discussion_board | multi_part
-- options_json: ["A", "B", "C"] ; correct_answers_json: [0] / [1,2] / ["válasz"]
CREATE TABLE `questions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quiz_id` INT UNSIGNED NOT NULL,
  `order_index` INT NOT NULL DEFAULT 0,
  `question_type` ENUM(
    'multiple_choice', 'multiple_select', 'true_false',
    'fill_in_the_blank', 'open_ended', 'poll',
    'reorder', 'match', 'drag_and_drop',
    'hotspot', 'draw', 'slide',
    'math_response', 'graphing', 'hot_text', 'categorize',
    'drop_down', 'labeling', 'discussion_board', 'multi_part'
  ) NOT NULL DEFAULT 'multiple_choice',
  `question_text` TEXT NOT NULL,
  `media_url` VARCHAR(500) NULL,
  `options_json` JSON NULL,
  `correct_answers_json` JSON NULL,
  `time_limit` INT NOT NULL DEFAULT 20,
  `points` INT NOT NULL DEFAULT 1000,
  `explanation` TEXT NULL,
  `metadata_json` JSON NULL,
  PRIMARY KEY (`id`),
  KEY `idx_questions_quiz_order` (`quiz_id`, `order_index`),
  CONSTRAINT `fk_questions_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Munkamenetek (élő vagy kiadott/aszinkron)
-- mode: live | assigned
-- pace_type: player | instructor
-- status: waiting | active | finished
-- settings_json: {"game_style":"classic|test","show_correct_after":true,"powerups":true,"shuffle_questions":false,"retry_count":1,"own_class":false}
CREATE TABLE `sessions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quiz_id` INT UNSIGNED NOT NULL,
  `host_id` INT UNSIGNED NOT NULL,
  `join_code` CHAR(5) NOT NULL,
  `mode` ENUM('live', 'assigned') NOT NULL DEFAULT 'live',
  `pace_type` ENUM('player', 'instructor') NOT NULL DEFAULT 'instructor',
  `status` ENUM('waiting', 'active', 'finished') NOT NULL DEFAULT 'waiting',
  `current_question_index` INT NOT NULL DEFAULT 0,
  `question_started_at` DATETIME(3) NULL,
  `opens_at` DATETIME NULL DEFAULT NULL, -- kiadott munkamenet: ettől tölthető ki
  `paused_at` DATETIME(3) NULL,
  `revealed_at` DATETIME(3) NULL,
  `settings_json` JSON NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sessions_join_code` (`join_code`),
  KEY `idx_sessions_quiz` (`quiz_id`),
  KEY `idx_sessions_host_created` (`host_id`, `created_at`),
  CONSTRAINT `fk_sessions_quiz` FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sessions_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Résztvevők (regisztráció nélkül, participant_token alapján)
CREATE TABLE `participants` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `participant_token` CHAR(36) NOT NULL,
  `nickname` VARCHAR(40) NOT NULL,
  `avatar` VARCHAR(40) NOT NULL DEFAULT 'fox',
  `score` INT NOT NULL DEFAULT 0,
  `streak` INT NOT NULL DEFAULT 0,
  `current_question_index` INT NOT NULL DEFAULT 0,
  `retry_question_id` INT UNSIGNED NULL DEFAULT NULL,
  `retries_used` INT NOT NULL DEFAULT 0,
  `question_started_at` DATETIME(3) NULL,
  `powerups_json` JSON NULL, -- bónusz és szuper képességek: {"progress":0,"choices":0,"strikes":0,"shield":0,"notice":null,"powers":["double_points","fifty_fifty","gift"]}
  `powerup_use_json` JSON NULL,
  `is_kicked` TINYINT(1) NOT NULL DEFAULT 0,
  `device_id` VARCHAR(64) NULL DEFAULT NULL,
  `device_banned` TINYINT(1) NOT NULL DEFAULT 0,
  `class_grade` VARCHAR(10) NULL DEFAULT NULL, -- saját osztály: 9 | 10 | 11 | 12 | esti
  `class_track` CHAR(1) NULL DEFAULT NULL, -- saját osztály tagozat: E | I (9. osztálynál csak E)
  `kicked_at` DATETIME NULL DEFAULT NULL,
  `kick_reason` VARCHAR(120) NULL DEFAULT NULL,
  `last_seen_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_participants_token` (`participant_token`),
  KEY `idx_participants_session` (`session_id`),
  KEY `idx_participants_session_device` (`session_id`, `device_id`, `device_banned`),
  CONSTRAINT `fk_participants_session` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Válaszok (egy játékos egy kérdésre egyszer válaszolhat)
CREATE TABLE `responses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `participant_id` INT UNSIGNED NOT NULL,
  `question_id` INT UNSIGNED NOT NULL,
  `selected_answer_json` JSON NULL,
  `is_correct` TINYINT(1) NULL,
  `response_time_ms` INT NOT NULL DEFAULT 0,
  `points_earned` INT NOT NULL DEFAULT 0,
  `attempt_count` INT NOT NULL DEFAULT 1,
  `first_try_correct` TINYINT(1) NULL DEFAULT NULL,
  `updated_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_responses_participant_question` (`session_id`, `participant_id`, `question_id`),
  KEY `idx_responses_session_question` (`session_id`, `question_id`),
  CONSTRAINT `fk_responses_session` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_responses_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_responses_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Jelszó-visszaállító tokenek (csak a hash tárolódik)
CREATE TABLE `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  KEY `idx_password_resets_user` (`user_id`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Belépési korlát számlálói (rate limit)
CREATE TABLE `rate_limits` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `action` VARCHAR(40) NOT NULL,
  `identifier` VARCHAR(190) NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `window_started_at` DATETIME NOT NULL,
  `blocked_until` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_limits_action_identifier` (`action`, `identifier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Discussion Board bejegyzések
CREATE TABLE `discussion_posts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `question_id` INT UNSIGNED NOT NULL,
  `participant_id` INT UNSIGNED NOT NULL,
  `body` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_discussion_posts_session_question` (`session_id`, `question_id`),
  CONSTRAINT `fk_discussion_posts_session` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_discussion_posts_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_discussion_posts_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Discussion Board hozzászólások
CREATE TABLE `discussion_comments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `participant_id` INT UNSIGNED NOT NULL,
  `body` VARCHAR(500) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_discussion_comments_post` (`post_id`),
  CONSTRAINT `fk_discussion_comments_post` FOREIGN KEY (`post_id`) REFERENCES `discussion_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_discussion_comments_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Discussion Board lájkok (egy játékos egy bejegyzést egyszer lájkolhat)
CREATE TABLE `discussion_likes` (
  `post_id` INT UNSIGNED NOT NULL,
  `participant_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`post_id`, `participant_id`),
  CONSTRAINT `fk_discussion_likes_post` FOREIGN KEY (`post_id`) REFERENCES `discussion_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_discussion_likes_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Csoportok (újrahasználható résztvevő-listák házi feladat kiküldéséhez)
CREATE TABLE `participant_groups` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_participant_groups_user` (`user_id`),
  CONSTRAINT `fk_participant_groups_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Csoporttagok (név + e-mail cím)
CREATE TABLE `participant_group_members` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_group_members_group` (`group_id`),
  CONSTRAINT `fk_group_members_group` FOREIGN KEY (`group_id`) REFERENCES `participant_groups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Játékos szabályszegések (teljes képernyő elhagyása, vizsgálati eszköz)
CREATE TABLE `participant_violations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `participant_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(20) NOT NULL DEFAULT 'fullscreen_exit',
  `occurred_at` DATETIME(3) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_violations_session` (`session_id`, `id`),
  KEY `idx_violations_participant` (`participant_id`),
  CONSTRAINT `fk_violations_session` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_violations_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
