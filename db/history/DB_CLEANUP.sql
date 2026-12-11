-- =============================================================================
-- DB_CLEANUP.sql – logicalm_stroke_ecosystem
-- Run against database: logicalm_stroke_ecosystem
-- Backup before running.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. FIX REFERENTIAL INTEGRITY (recommended)
-- Remove entity_domains rows that reference non-existent organisations.
-- -----------------------------------------------------------------------------

-- Orphan: entity_domains references organisation_id 9 (no such organisation)
DELETE FROM entity_domains
WHERE entity_type = 'organisation' AND entity_id = 9;

-- Orphan: entity_domains references organisation_id 160 (no such organisation)
DELETE FROM entity_domains
WHERE entity_type = 'organisation' AND entity_id = 160;


-- -----------------------------------------------------------------------------
-- 2. OPTIONAL – Remove test / placeholder data
-- Uncomment only if you want to drop test users, orgs, and projects.
-- -----------------------------------------------------------------------------

-- Remove test user's org role (person 160 → org 205)
-- DELETE FROM person_organisation_roles WHERE person_id = 160 AND organisation_id = 205;

-- Remove entity_domains for test person 160 (e.g. person 160, domain 3)
-- DELETE FROM entity_domains WHERE entity_type = 'person' AND entity_id = 160;

-- Remove project_funding for test project 94
-- DELETE FROM project_funding WHERE project_id = 94;

-- Remove test projects (92, 94). Do only if no other tables reference them.
-- DELETE FROM projects WHERE project_id IN (92, 94);

-- Remove test organisation 205 (after roles above are removed)
-- DELETE FROM organisations WHERE organisation_id = 205;

-- Remove placeholder person 159 'Dummy' (only if nothing references it)
-- DELETE FROM persons WHERE person_id = 159;

-- Remove test person 160 (only after roles and entity_domains above are removed)
-- DELETE FROM persons WHERE person_id = 160;


-- -----------------------------------------------------------------------------
-- 3. OPTIONAL – Fix URL typo (organisation 205)
-- -----------------------------------------------------------------------------

 UPDATE organisations
 SET website = 'https://stroke.logicalmodel.net/flarum/'
 WHERE organisation_id = 205 AND website = 'https:/stroke.logicalmodel.net/flarum/';


-- -----------------------------------------------------------------------------
-- 4. VERIFICATION (run after section 1)
-- Should return 0 rows if integrity is restored.
-- -----------------------------------------------------------------------------

-- Orphan organisation refs in entity_domains (should be empty after cleanup):
-- SELECT ed.entity_domain_id, ed.entity_type, ed.entity_id, ed.domain_id
-- FROM entity_domains ed
-- LEFT JOIN organisations o ON ed.entity_id = o.organisation_id AND ed.entity_type = 'organisation'
-- WHERE ed.entity_type = 'organisation' AND o.organisation_id IS NULL;
