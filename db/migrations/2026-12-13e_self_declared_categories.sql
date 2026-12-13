-- 2026-12-13: categories only the person themselves can set (for example Stroke survivor)
ALTER TABLE person_categories ADD COLUMN IF NOT EXISTS self_only TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Only the person themselves can tick this, and ticking it is their explicit agreement to us holding it';
UPDATE person_categories SET self_only = 1 WHERE name = 'Stroke survivor';
