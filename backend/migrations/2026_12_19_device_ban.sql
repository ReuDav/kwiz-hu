-- Eszköz alapú kitiltás: a résztvevő eszköz-azonosítója és az eszköz-tiltás jelölése
ALTER TABLE `participants`
  ADD COLUMN `device_id` VARCHAR(64) NULL DEFAULT NULL AFTER `is_kicked`,
  ADD COLUMN `device_banned` TINYINT(1) NOT NULL DEFAULT 0 AFTER `device_id`,
  ADD KEY `idx_participants_session_device` (`session_id`, `device_id`, `device_banned`);
