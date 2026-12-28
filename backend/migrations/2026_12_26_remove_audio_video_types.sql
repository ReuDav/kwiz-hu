-- Hangválasz (audio_response) és videóválasz (video_response) kérdéstípusok
-- végleges eltávolítása: a meglévő ilyen kérdések és válaszaik törlése,
-- majd a question_type ENUM szűkítése.
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_26_remove_audio_video_types.sql

-- 1) Válaszok törlése a kivezetett típusú kérdésekhez
DELETE r FROM `responses` r
  JOIN `questions` q ON q.`id` = r.`question_id`
  WHERE q.`question_type` IN ('audio_response', 'video_response');

-- 2) Kivezetett típusú kérdések törlése
DELETE FROM `questions`
  WHERE `question_type` IN ('audio_response', 'video_response');

-- 3) question_type ENUM szűkítése
ALTER TABLE `questions`
  MODIFY COLUMN `question_type` ENUM(
    'multiple_choice', 'multiple_select', 'true_false',
    'fill_in_the_blank', 'open_ended', 'poll',
    'reorder', 'match', 'drag_and_drop',
    'hotspot', 'draw', 'slide',
    'math_response', 'graphing', 'hot_text', 'categorize',
    'drop_down', 'labeling', 'discussion_board', 'multi_part'
  ) NOT NULL DEFAULT 'multiple_choice';
