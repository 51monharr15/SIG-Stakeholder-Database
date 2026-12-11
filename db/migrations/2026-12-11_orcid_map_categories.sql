-- 2026-12-11: ORCID, map locations, photos and person categories
-- Database: logicalm_stroke_ecosystem (MariaDB)
-- Adds only. Nothing existing is changed or removed. Safe to run more than once.

-- People: ORCID iD, town and map position, photo
ALTER TABLE `persons`
  ADD COLUMN IF NOT EXISTS `orcid`      CHAR(19)      NULL COMMENT 'Format 0000-0000-0000-000X' AFTER `preferred_name`,
  ADD COLUMN IF NOT EXISTS `town`       VARCHAR(100)  NULL AFTER `country`,
  ADD COLUMN IF NOT EXISTS `latitude`   DECIMAL(9,6)  NULL AFTER `town`,
  ADD COLUMN IF NOT EXISTS `longitude`  DECIMAL(9,6)  NULL AFTER `latitude`,
  ADD COLUMN IF NOT EXISTS `photo_file` VARCHAR(255)  NULL COMMENT 'File name in uploads/photos; uploaded with consent' AFTER `longitude`;

ALTER TABLE `persons`
  ADD UNIQUE INDEX IF NOT EXISTS `uq_persons_orcid` (`orcid`);

-- Organisations: town and map position
ALTER TABLE `organisations`
  ADD COLUMN IF NOT EXISTS `town`      VARCHAR(100) NULL AFTER `country`,
  ADD COLUMN IF NOT EXISTS `latitude`  DECIMAL(9,6) NULL AFTER `town`,
  ADD COLUMN IF NOT EXISTS `longitude` DECIMAL(9,6) NULL AFTER `latitude`;

-- Person categories, for pin colours and filtering. Editable list.
CREATE TABLE IF NOT EXISTS `person_categories` (
  `category_id` INT(11)      NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(100) NOT NULL,
  `pin_colour`  CHAR(7)      NOT NULL COMMENT 'Hex, for example #534AB7',
  `sort_order`  INT(11)      NOT NULL DEFAULT 0 COMMENT 'Lowest wins the pin colour when a person has several',
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_person_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A person can be in more than one category (for example survivor and researcher)
CREATE TABLE IF NOT EXISTS `person_category_links` (
  `person_id`   INT(11) NOT NULL,
  `category_id` INT(11) NOT NULL,
  PRIMARY KEY (`person_id`, `category_id`),
  KEY `fk_pcl_category` (`category_id`),
  CONSTRAINT `fk_pcl_person`   FOREIGN KEY (`person_id`)   REFERENCES `persons` (`person_id`)             ON DELETE CASCADE,
  CONSTRAINT `fk_pcl_category` FOREIGN KEY (`category_id`) REFERENCES `person_categories` (`category_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `person_categories` (`name`, `pin_colour`, `sort_order`) VALUES
  ('Stroke survivor', '#D85A30', 10),
  ('Researcher',      '#534AB7', 20),
  ('Clinician',       '#1D9E75', 30),
  ('Charity',         '#BA7517', 40);

-- Cached public ORCID records, refreshed about once a day by the person page
CREATE TABLE IF NOT EXISTS `orcid_cache` (
  `orcid`      CHAR(19)   NOT NULL,
  `record`     MEDIUMTEXT NOT NULL COMMENT 'JSON from pub.orcid.org v3.0',
  `fetched_at` DATETIME   NOT NULL,
  PRIMARY KEY (`orcid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
