-- Belépőkód hossza: 5 jegy (a kódgenerálás és a kódbevitel is 5 jegyű).
-- Futtatás: mysql -u <user> -p <database> < backend/migrations/2026_12_18_join_code_char5.sql

ALTER TABLE `sessions`
  MODIFY COLUMN `join_code` CHAR(5) NOT NULL;
