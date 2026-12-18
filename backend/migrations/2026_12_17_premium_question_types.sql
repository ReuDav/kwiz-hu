-- Prémium kérdéstípusok: question_type ENUM + metadata_json
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_17_premium_question_types.sql

-- 1) Ideiglenes ENUM a régi és az új értékekkel, hogy az UPDATE-ek működjenek
ALTER TABLE `questions`
  MODIFY COLUMN `type` ENUM(
    'single_choice', 'multiple_choice', 'true_false', 'fill_blank', 'poll',
    'multiple_select', 'fill_in_the_blank', 'open_ended',
    'reorder', 'match', 'drag_and_drop', 'hotspot', 'draw',
    'audio_response', 'video_response', 'slide'
  ) NOT NULL DEFAULT 'single_choice';

-- 2) Régi értékek átnevezése az új nevekre
UPDATE `questions` SET `type` = 'multiple_select' WHERE `type` = 'multiple_choice';
UPDATE `questions` SET `type` = 'multiple_choice' WHERE `type` = 'single_choice';
UPDATE `questions` SET `type` = 'fill_in_the_blank' WHERE `type` = 'fill_blank';

-- 3) Oszlop átnevezése és szűkítése a végleges ENUM-ra
ALTER TABLE `questions`
  CHANGE COLUMN `type` `question_type` ENUM(
    'multiple_choice', 'multiple_select', 'true_false',
    'fill_in_the_blank', 'open_ended', 'poll',
    'reorder', 'match', 'drag_and_drop',
    'hotspot', 'draw', 'audio_response', 'video_response', 'slide'
  ) NOT NULL DEFAULT 'multiple_choice';

-- 4) Metaadat mező
ALTER TABLE `questions`
  ADD COLUMN `metadata_json` JSON NULL AFTER `explanation`;
