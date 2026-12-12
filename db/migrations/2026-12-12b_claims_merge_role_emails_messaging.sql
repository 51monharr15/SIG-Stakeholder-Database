-- 2026-12-12 (second): claims, role emails, messaging
-- Database: logicalm_stroke_ecosystem (MariaDB). Adds only. Safe to run more than once.

-- An email for a person's role at an organisation or on a project (for example a work address)
ALTER TABLE `person_organisation_roles` ADD COLUMN IF NOT EXISTS `email` VARCHAR(255) NULL AFTER `role_title`;
ALTER TABLE `person_project_roles`      ADD COLUMN IF NOT EXISTS `email` VARCHAR(255) NULL AFTER `role_title`;

-- Messaging: each person can turn messages from database users off; a token lets them do it from an email without signing in
ALTER TABLE `persons`
  ADD COLUMN IF NOT EXISTS `accept_messages`   TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `unsubscribe_token` CHAR(32)   NULL;

-- Claim links: the address they were sent to, and whether it was typed in rather than taken from the record
ALTER TABLE `user_invites`
  ADD COLUMN IF NOT EXISTS `sent_to`     VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `typed_email` TINYINT(1)   NOT NULL DEFAULT 0;

-- Who claimed which entry, when and how
CREATE TABLE IF NOT EXISTS `person_claims` (
  `claim_id`   INT(11)      NOT NULL AUTO_INCREMENT,
  `person_id`  INT(11)      NULL,
  `user_id`    INT(11)      NULL,
  `method`     VARCHAR(40)  NOT NULL COMMENT 'claim link to recorded email, claim link to typed email, ORCID, sign-in email matched, created own entry',
  `email`      VARCHAR(255) NULL,
  `claimed_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`claim_id`),
  KEY `idx_claims_person` (`person_id`),
  CONSTRAINT `fk_claims_person` FOREIGN KEY (`person_id`) REFERENCES `persons` (`person_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_claims_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`user_id`)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who messaged whom and when (never the message text)
CREATE TABLE IF NOT EXISTS `message_log` (
  `message_id`          INT(11)     NOT NULL AUTO_INCREMENT,
  `sender_user_id`      INT(11)     NULL,
  `recipient_person_id` INT(11)     NULL COMMENT 'NULL for a group message',
  `group_type`          VARCHAR(20) NULL COMMENT 'organisation or project, for an admin group message',
  `group_id`            INT(11)     NULL,
  `via`                 VARCHAR(20) NOT NULL COMMENT 'main, organisation or project: which of the recipient''s addresses',
  `via_id`              INT(11)     NULL,
  `recipients`          INT(11)     NOT NULL DEFAULT 1,
  `sent_at`             DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`message_id`),
  KEY `idx_msg_sender` (`sender_user_id`, `sent_at`),
  CONSTRAINT `fk_msg_sender`    FOREIGN KEY (`sender_user_id`)      REFERENCES `users` (`user_id`)     ON DELETE SET NULL,
  CONSTRAINT `fk_msg_recipient` FOREIGN KEY (`recipient_person_id`) REFERENCES `persons` (`person_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Record the one claim that already happened (Simon, via his sign-in email, 12th December 2026)
INSERT INTO `person_claims` (`person_id`, `user_id`, `method`, `email`, `claimed_at`)
SELECT u.person_id, u.user_id, 'sign-in email matched', l.email, COALESCE(l.created_at, NOW())
FROM `users` u JOIN `user_logins` l ON l.user_id = u.user_id AND l.provider = 'email'
WHERE u.person_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `person_claims` c WHERE c.person_id = u.person_id)
GROUP BY u.user_id;
