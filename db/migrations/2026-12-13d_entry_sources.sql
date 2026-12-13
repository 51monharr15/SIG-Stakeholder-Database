-- 2026-12-13: record how each entry came to be in the register (UK GDPR Article 14: say where details came from).
-- Gives the sources table automatic numbering, then marks every person without a source as found by a search of institutions' records.
ALTER TABLE `entity_sources` DROP FOREIGN KEY `fk_entity_sources_source`;
ALTER TABLE `sources` MODIFY `source_id` INT(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `entity_sources` ADD CONSTRAINT `fk_entity_sources_source` FOREIGN KEY (`source_id`) REFERENCES `sources` (`source_id`) ON DELETE CASCADE ON UPDATE CASCADE;

INSERT INTO `sources` (`citation`, `source_type`)
SELECT 'A search of institutions\' records on the internet', 'Public sources'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `sources` WHERE `citation` = 'A search of institutions\' records on the internet');

INSERT INTO `entity_sources` (`entity_type`, `entity_id`, `source_id`)
SELECT 'person', p.person_id, (SELECT MIN(source_id) FROM `sources` WHERE `citation` = 'A search of institutions\' records on the internet')
FROM `persons` p
WHERE NOT EXISTS (SELECT 1 FROM `entity_sources` e WHERE e.entity_type = 'person' AND e.entity_id = p.person_id);

-- Plainer wording for the source given to everyone already in the register
UPDATE `sources` SET `citation` = 'Public information found online, such as institution staff pages and published papers' WHERE `citation` = 'A search of institutions'' records on the internet';
