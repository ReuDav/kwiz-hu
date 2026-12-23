-- Játékos szabályszegések (teljes képernyő elhagyása, vizsgálati eszköz megnyitása).
-- A hoszt a pontos időponttal együtt kap értesítést.
-- Idempotens: friss és régi sémán is biztonságosan futtatható.
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_23_focus_guard.sql

CREATE TABLE IF NOT EXISTS `participant_violations` (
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
