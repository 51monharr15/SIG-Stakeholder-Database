-- 2026-12-13: testers see experimental features switched to "Testers"
ALTER TABLE users ADD COLUMN IF NOT EXISTS is_tester TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Sees experimental features enabled for Testers';
