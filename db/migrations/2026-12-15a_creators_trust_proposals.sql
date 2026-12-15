-- 2026-12-15: who created an organisation or project (blank means "system"), and the 72-hour wait after claiming with a typed-in email address.
-- Admin proposals use the existing admin_todos table (kind 'admin_proposal'), so no new table.
ALTER TABLE organisations ADD COLUMN IF NOT EXISTS created_by_user_id INT NULL COMMENT 'users.user_id of whoever added it; NULL means system';
ALTER TABLE projects ADD COLUMN IF NOT EXISTS created_by_user_id INT NULL COMMENT 'users.user_id of whoever added it; NULL means system';
ALTER TABLE users ADD COLUMN IF NOT EXISTS trusted_from DATETIME NULL COMMENT 'Cannot add other people, organisations or projects before this time';
ALTER TABLE admin_todos MODIFY COLUMN kind varchar(40) NOT NULL COMMENT 'not_me, email_changed, email_not_me, self_merge, self_join, admin_proposal';
