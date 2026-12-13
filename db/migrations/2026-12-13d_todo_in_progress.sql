-- 2026-12-13: to-do items can be marked "in progress" by an admin, with a running note
ALTER TABLE admin_todos
  ADD COLUMN IF NOT EXISTS progress_by INT NULL COMMENT 'users.user_id of the admin looking into it' AFTER data_json,
  ADD COLUMN IF NOT EXISTS progress_at DATETIME NULL AFTER progress_by,
  ADD COLUMN IF NOT EXISTS note TEXT NULL COMMENT 'Running note for other admins, newest last' AFTER progress_at;
