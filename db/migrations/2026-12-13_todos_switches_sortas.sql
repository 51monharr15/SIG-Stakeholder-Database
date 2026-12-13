-- 2026-12-13: release switches, admin to-do list, sign-up agreement, "sort as" names, framework web address
-- Safe to run once on the live database. Adds tables and columns only; changes no existing data except filling sort_as.

CREATE TABLE IF NOT EXISTS app_settings (
  name       VARCHAR(64)  NOT NULL,
  value      VARCHAR(2000) NOT NULL,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Release switches and other settings superadmins change from the Admins page';

CREATE TABLE IF NOT EXISTS admin_todos (
  todo_id        INT NOT NULL AUTO_INCREMENT,
  kind           VARCHAR(40) NOT NULL COMMENT 'not_me, email_changed, email_not_me, self_merge, self_join',
  scope_type     ENUM('organisation','project') NULL COMMENT 'NULL = superadmins only',
  scope_id       INT NULL,
  person_id      INT NULL,
  raised_by      INT NULL COMMENT 'users.user_id, NULL if not signed in',
  summary        VARCHAR(500) NOT NULL,
  data_json      TEXT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  done_at        DATETIME NULL,
  done_by        INT NULL,
  outcome        VARCHAR(200) NULL,
  PRIMARY KEY (todo_id),
  KEY idx_todos_open (done_at, scope_type, scope_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Things an admin needs to look at';

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS agreed_at DATETIME NULL COMMENT 'When they agreed we may email them about genuine things';

ALTER TABLE persons
  ADD COLUMN IF NOT EXISTS sort_as VARCHAR(200) NULL COMMENT 'Used only for alphabetical order, for example "Wijck, Frederike van"' AFTER preferred_name;

ALTER TABLE frameworks
  ADD COLUMN IF NOT EXISTS url VARCHAR(500) NULL COMMENT 'Web address' AFTER scope;
