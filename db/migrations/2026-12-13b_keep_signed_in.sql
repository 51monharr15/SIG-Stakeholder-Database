-- 2026-12-13: "Keep me signed in" — one row per device where someone chose to stay signed in
CREATE TABLE IF NOT EXISTS user_remember_tokens (
  token_id   INT NOT NULL AUTO_INCREMENT,
  user_id    INT NOT NULL,
  token_hash CHAR(64) NOT NULL COMMENT 'sha256 of the cookie value; the value itself is never stored',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  PRIMARY KEY (token_id),
  UNIQUE KEY uq_remember_hash (token_hash),
  KEY idx_remember_user (user_id),
  CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
