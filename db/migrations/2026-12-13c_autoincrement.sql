-- 2026-12-13: project_funding had no automatic numbering on its id (one row had id 0), so adding a funding record failed
UPDATE `project_funding` SET `project_funding_id` = 10 WHERE `project_funding_id` = 0 AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM `project_funding` WHERE `project_funding_id` = 10) x);
ALTER TABLE `project_funding` MODIFY `project_funding_id` INT(11) NOT NULL AUTO_INCREMENT;
