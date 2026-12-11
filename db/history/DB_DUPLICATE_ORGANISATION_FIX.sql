-- =============================================================================
-- DB_DUPLICATE_ORGANISATION_FIX.sql – logicalm_stroke_ecosystem
-- Duplicate organisation: "Different Strokes" exists as org_id 3 and org_id 201.
-- Keep 3; point any references from 201 to 3; delete 201.
-- Backup before running.
-- =============================================================================

-- 1. Point all link records from duplicate (201) to canonical (3)
UPDATE person_organisation_roles SET organisation_id = 3 WHERE organisation_id = 201;
UPDATE entity_domains SET entity_id = 3 WHERE entity_type = 'organisation' AND entity_id = 201;
UPDATE projects SET lead_org_id = 3 WHERE lead_org_id = 201;
UPDATE frameworks SET owner_org_id = 3 WHERE owner_org_id = 201;
UPDATE funding_schemes SET funder_org_id = 3 WHERE funder_org_id = 201;

-- 2. Remove the duplicate organisation row
DELETE FROM organisations WHERE organisation_id = 201;

-- NOTE: If you discover other duplicate organisations (same name or same entity),
-- run the same pattern: UPDATE all link tables to point to the kept org_id,
-- then DELETE the duplicate. Tables that reference organisation_id:
--   person_organisation_roles, entity_domains (entity_type='organisation'),
--   projects.lead_org_id, frameworks.owner_org_id, funding_schemes.funder_org_id
