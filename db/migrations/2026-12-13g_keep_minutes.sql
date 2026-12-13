-- 2026-12-13: "Stay signed in for n minutes without use" — the token slides forward on each use; 0 = until signed out
ALTER TABLE user_remember_tokens ADD COLUMN IF NOT EXISTS idle_minutes INT NOT NULL DEFAULT 0 COMMENT '0 = until signed out' AFTER token_hash;
