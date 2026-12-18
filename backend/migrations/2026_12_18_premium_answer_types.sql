-- Prémium válaszadási típusok (math_response, graphing, hot_text, categorize,
-- drop_down, labeling, discussion_board, multi_part) + Discussion Board táblák.
-- Biztonságosan futtatható friss és régi sémán is (idempotens).
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_18_premium_answer_types.sql

-- 1) question_type ENUM bővítése
ALTER TABLE `questions`
  MODIFY COLUMN `question_type` ENUM(
    'multiple_choice', 'multiple_select', 'true_false',
    'fill_in_the_blank', 'open_ended', 'poll',
    'reorder', 'match', 'drag_and_drop',
    'hotspot', 'draw', 'audio_response', 'video_response', 'slide',
    'math_response', 'graphing', 'hot_text', 'categorize',
    'drop_down', 'labeling', 'discussion_board', 'multi_part'
  ) NOT NULL DEFAULT 'multiple_choice';

-- 2) Discussion Board táblák
CREATE TABLE IF NOT EXISTS `discussion_posts` (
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

CREATE TABLE IF NOT EXISTS `discussion_comments` (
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

CREATE TABLE IF NOT EXISTS `discussion_likes` (
  `post_id` INT UNSIGNED NOT NULL,
  `participant_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`post_id`, `participant_id`),
  CONSTRAINT `fk_discussion_likes_post` FOREIGN KEY (`post_id`) REFERENCES `discussion_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_discussion_likes_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
