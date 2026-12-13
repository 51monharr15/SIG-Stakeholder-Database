-- 2026-12-13: tell people they are listed (persons.informed_at) and date each source link so growth (R number) can be worked out.
ALTER TABLE `persons` ADD COLUMN IF NOT EXISTS `informed_at` DATETIME NULL;
ALTER TABLE `entity_sources` ADD COLUMN IF NOT EXISTS `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
-- People who have signed in already know they are listed.
UPDATE `persons` SET `informed_at` = NOW() WHERE `informed_at` IS NULL AND `person_id` IN (SELECT `person_id` FROM `users` WHERE `person_id` IS NOT NULL);
