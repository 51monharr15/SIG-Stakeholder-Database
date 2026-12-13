-- 2026-12-13: optional start and end year on each funding record
ALTER TABLE `project_funding`
  ADD COLUMN IF NOT EXISTS `start_year` SMALLINT NULL AFTER `amount_value`,
  ADD COLUMN IF NOT EXISTS `end_year`   SMALLINT NULL AFTER `start_year`;
