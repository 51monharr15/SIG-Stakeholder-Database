-- 2026-12-13: addresses a person has checked by hand and found working; skipped by Check links until the address changes
CREATE TABLE IF NOT EXISTS link_checks_ok (
  url_hash   CHAR(64) NOT NULL COMMENT 'sha256 of the address as stored',
  checked_by INT NULL,
  checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (url_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
