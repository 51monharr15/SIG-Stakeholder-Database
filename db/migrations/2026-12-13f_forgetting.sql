-- 2026-12-13: right to be forgotten. Requests are confirmed by email; a "do not list" keeps only scrambled identifiers.
CREATE TABLE IF NOT EXISTS forget_requests (
  request_id   INT NOT NULL AUTO_INCREMENT,
  token_hash   CHAR(64) NOT NULL,
  person_id    INT NULL COMMENT 'The entry they asked about, if they came from its page',
  email        VARCHAR(255) NOT NULL COMMENT 'The address the request came from; cleared once handled',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at   DATETIME NOT NULL,
  confirmed_at DATETIME NULL,
  PRIMARY KEY (request_id),
  UNIQUE KEY uq_forget_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS do_not_list (
  hash       CHAR(64) NOT NULL COMMENT 'sha256 of a lower-case email or an ORCID iD; the value itself is never stored',
  kind       ENUM('email','orcid') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
