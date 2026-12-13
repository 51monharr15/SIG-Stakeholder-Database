-- 2026-12-13: project_funding and sources had no automatic numbering on their id, so adding a record failed
ALTER TABLE `project_funding` MODIFY `project_funding_id` INT(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `sources` MODIFY `source_id` INT(11) NOT NULL AUTO_INCREMENT;
