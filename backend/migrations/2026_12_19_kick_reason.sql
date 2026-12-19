-- Kitiltás időpontja és rövid oka a résztvevő sorban
ALTER TABLE `participants`
  ADD COLUMN `kicked_at` DATETIME NULL DEFAULT NULL AFTER `device_banned`,
  ADD COLUMN `kick_reason` VARCHAR(120) NULL DEFAULT NULL AFTER `kicked_at`;
