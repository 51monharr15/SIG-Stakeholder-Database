-- 2026-12-13: separate title fields for people, and one fixed list of countries.

ALTER TABLE `persons`
  ADD COLUMN IF NOT EXISTS `title_before` VARCHAR(100) NULL COMMENT 'For example Dame Professor, Dr' AFTER `full_name`,
  ADD COLUMN IF NOT EXISTS `title_after`  VARCHAR(150) NULL COMMENT 'Qualifications and honours, for example OC, PhD' AFTER `title_before`;

-- Move titles and qualifications out of names. Only names that start with a title, or have a known qualification after a comma, are touched.
SET @pre  = '^((Dr|Prof|Professor|Mr|Mrs|Ms|Miss|Mx|Sir|Dame|Lady|Lord|Rev|Revd)[.]?[ ]+)+';
SET @post = ',[ ]*(PhD|MD|DPhil|DSc|MSc|BSc|MPH|MBBS|MBChB|OC|OBE|MBE|CBE|DBE|KBE|FRCP|FRCPE|FRCS|MRCP|FRS|FRSE|FMedSci|RN|FCSP|FRCPCH|FAHA)([ ,].*)?$';

INSERT INTO edit_log (page, entity_type, entity_id, action, before_json)
  SELECT 'migration', 'person', person_id, 'split_title', JSON_OBJECT('full_name', full_name)
  FROM persons
  WHERE title_before IS NULL AND title_after IS NULL AND (full_name REGEXP @pre OR full_name REGEXP @post);

UPDATE persons SET
  title_before = NULLIF(TRIM(REGEXP_SUBSTR(full_name, @pre)), ''),
  title_after  = NULLIF(TRIM(REGEXP_REPLACE(REGEXP_SUBSTR(full_name, @post), '^,[ ]*', '')), ''),
  full_name    = TRIM(REGEXP_REPLACE(REGEXP_REPLACE(full_name, @pre, ''), @post, ''))
WHERE title_before IS NULL AND title_after IS NULL AND (full_name REGEXP @pre OR full_name REGEXP @post);

-- One spelling for each country, and one place only
INSERT INTO edit_log (page, entity_type, entity_id, action, before_json)
  SELECT 'migration', 'person', person_id, 'tidy_country', JSON_OBJECT('country', country) FROM persons
  WHERE country IN ('UK','USA','Scotland (UK)','World','Global / India','New Zealand / Global','Netherlands / Europe','USA / Global','Brazil / LATAM','Norway / Europe','UK / Europe','Switzerland / Europe','Unknown');
INSERT INTO edit_log (page, entity_type, entity_id, action, before_json)
  SELECT 'migration', 'organisation', organisation_id, 'tidy_country', JSON_OBJECT('country', country) FROM organisations
  WHERE country IN ('UK','USA','Scotland (UK)','World','Global / India','New Zealand / Global','Netherlands / Europe','USA / Global','Brazil / LATAM','Norway / Europe','UK / Europe','Switzerland / Europe','Unknown');

UPDATE persons SET country = CASE country
  WHEN 'UK' THEN 'United Kingdom' WHEN 'USA' THEN 'United States' WHEN 'Scotland (UK)' THEN 'Scotland' WHEN 'World' THEN 'Global'
  WHEN 'Global / India' THEN 'India' WHEN 'New Zealand / Global' THEN 'New Zealand' WHEN 'Netherlands / Europe' THEN 'Netherlands'
  WHEN 'USA / Global' THEN 'United States' WHEN 'Brazil / LATAM' THEN 'Brazil' WHEN 'Norway / Europe' THEN 'Norway'
  WHEN 'UK / Europe' THEN 'United Kingdom' WHEN 'Switzerland / Europe' THEN 'Switzerland' WHEN 'Unknown' THEN NULL ELSE country END
WHERE country IN ('UK','USA','Scotland (UK)','World','Global / India','New Zealand / Global','Netherlands / Europe','USA / Global','Brazil / LATAM','Norway / Europe','UK / Europe','Switzerland / Europe','Unknown');
UPDATE organisations SET country = CASE country
  WHEN 'UK' THEN 'United Kingdom' WHEN 'USA' THEN 'United States' WHEN 'Scotland (UK)' THEN 'Scotland' WHEN 'World' THEN 'Global'
  WHEN 'Global / India' THEN 'India' WHEN 'New Zealand / Global' THEN 'New Zealand' WHEN 'Netherlands / Europe' THEN 'Netherlands'
  WHEN 'USA / Global' THEN 'United States' WHEN 'Brazil / LATAM' THEN 'Brazil' WHEN 'Norway / Europe' THEN 'Norway'
  WHEN 'UK / Europe' THEN 'United Kingdom' WHEN 'Switzerland / Europe' THEN 'Switzerland' WHEN 'Unknown' THEN NULL ELSE country END
WHERE country IN ('UK','USA','Scotland (UK)','World','Global / India','New Zealand / Global','Netherlands / Europe','USA / Global','Brazil / LATAM','Norway / Europe','UK / Europe','Switzerland / Europe','Unknown');
