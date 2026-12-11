-- Add email, phone, address to persons, organisations, projects.
-- Run against your app database (no USE; set database in client).
-- Run this once before using the new fields in the app; otherwise form saves will fail.

ALTER TABLE persons
  ADD COLUMN email   VARCHAR(255) DEFAULT NULL AFTER country,
  ADD COLUMN phone   VARCHAR(100) DEFAULT NULL AFTER email,
  ADD COLUMN address TEXT         DEFAULT NULL AFTER phone;

ALTER TABLE organisations
  ADD COLUMN email   VARCHAR(255) DEFAULT NULL AFTER country,
  ADD COLUMN phone   VARCHAR(100) DEFAULT NULL AFTER email,
  ADD COLUMN address TEXT         DEFAULT NULL AFTER phone;

ALTER TABLE projects
  ADD COLUMN email   VARCHAR(255) DEFAULT NULL AFTER lead_org_id,
  ADD COLUMN phone   VARCHAR(100) DEFAULT NULL AFTER email,
  ADD COLUMN address TEXT         DEFAULT NULL AFTER phone;
