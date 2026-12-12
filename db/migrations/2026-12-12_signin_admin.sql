-- 2026-12-12: sign-in, admins and change log
-- Database: logicalm_stroke_ecosystem (MariaDB)
-- Adds only. Safe to run more than once.
--
-- Rules these tables support:
--   .htaccess password = read everything
--   signed in          = plus edit your own person record
--   admin of an organisation or project = plus edit it and the links to it; can make others admin of it
--   superadmin         = everything; can make others superadmin (the last one can't be removed)

CREATE TABLE IF NOT EXISTS `users` (
  `user_id`       INT(11)      NOT NULL AUTO_INCREMENT,
  `person_id`     INT(11)      NULL COMMENT 'The person record this sign-in owns; NULL until claimed',
  `display_name`  VARCHAR(200) NULL,
  `is_superadmin` TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_login_at` DATETIME     NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_person` (`person_id`),
  CONSTRAINT `fk_users_person` FOREIGN KEY (`person_id`) REFERENCES `persons` (`person_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per way of signing in (a user can have several: ORCID and email, say)
CREATE TABLE IF NOT EXISTS `user_logins` (
  `login_id`         INT(11)      NOT NULL AUTO_INCREMENT,
  `user_id`          INT(11)      NOT NULL,
  `provider`         ENUM('orcid','google','linkedin','email') NOT NULL,
  `provider_subject` VARCHAR(255) NOT NULL COMMENT 'ORCID iD, Google or LinkedIn account id, or lower-case email',
  `email`            VARCHAR(255) NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at`     DATETIME     NULL,
  PRIMARY KEY (`login_id`),
  UNIQUE KEY `uq_login_provider_subject` (`provider`, `provider_subject`),
  KEY `idx_login_user` (`user_id`),
  CONSTRAINT `fk_login_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Personal invite links: the first sign-in through one claims that person record
CREATE TABLE IF NOT EXISTS `user_invites` (
  `invite_id`  INT(11)  NOT NULL AUTO_INCREMENT,
  `token_hash` CHAR(64) NOT NULL,
  `person_id`  INT(11)  NOT NULL,
  `created_by` INT(11)  NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  `used_at`    DATETIME NULL,
  PRIMARY KEY (`invite_id`),
  UNIQUE KEY `uq_invite_token` (`token_hash`),
  CONSTRAINT `fk_invite_person`  FOREIGN KEY (`person_id`)  REFERENCES `persons` (`person_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_invite_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-use email sign-in links
CREATE TABLE IF NOT EXISTS `email_login_tokens` (
  `token_id`     INT(11)      NOT NULL AUTO_INCREMENT,
  `token_hash`   CHAR(64)     NOT NULL,
  `email`        VARCHAR(255) NOT NULL,
  `requested_ip` VARCHAR(45)  NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at`   DATETIME     NOT NULL,
  `used_at`      DATETIME     NULL,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `uq_email_token` (`token_hash`),
  KEY `idx_email_token_email` (`email`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin grants, one table per kind of scope so each grant has a real foreign key
CREATE TABLE IF NOT EXISTS `user_org_admins` (
  `user_id`         INT(11)  NOT NULL,
  `organisation_id` INT(11)  NOT NULL,
  `granted_by`      INT(11)  NULL,
  `granted_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `organisation_id`),
  KEY `idx_uoa_org` (`organisation_id`),
  CONSTRAINT `fk_uoa_user` FOREIGN KEY (`user_id`)         REFERENCES `users` (`user_id`)                 ON DELETE CASCADE,
  CONSTRAINT `fk_uoa_org`  FOREIGN KEY (`organisation_id`) REFERENCES `organisations` (`organisation_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_project_admins` (
  `user_id`    INT(11)  NOT NULL,
  `project_id` INT(11)  NOT NULL,
  `granted_by` INT(11)  NULL,
  `granted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `project_id`),
  KEY `idx_upa_project` (`project_id`),
  CONSTRAINT `fk_upa_user`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`user_id`)       ON DELETE CASCADE,
  CONSTRAINT `fk_upa_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who changed what: one row per saved edit, with the row before and after
CREATE TABLE IF NOT EXISTS `edit_log` (
  `log_id`      INT(11)      NOT NULL AUTO_INCREMENT,
  `user_id`     INT(11)      NULL,
  `page`        VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(50)  NULL,
  `entity_id`   INT(11)      NULL,
  `action`      VARCHAR(20)  NOT NULL,
  `allowed`     TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '0 = would have been refused (test mode)',
  `before_json` MEDIUMTEXT   NULL,
  `after_json`  MEDIUMTEXT   NULL,
  `changed_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `idx_edit_log_entity` (`entity_type`, `entity_id`),
  KEY `idx_edit_log_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who created each person record (they can fix it until the person signs in)
ALTER TABLE `persons`
  ADD COLUMN IF NOT EXISTS `created_by_user_id` INT(11) NULL;

-- First superadmin: Simon Harris (person 1)
INSERT INTO `users` (`person_id`, `display_name`, `is_superadmin`)
SELECT 1, 'Simon Harris', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE `person_id` = 1);
