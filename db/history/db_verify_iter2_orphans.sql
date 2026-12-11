-- =============================================================================
-- Verify whether iteration-2 orphan cleanups (2a–2f) are already done
-- Run this in logicalm_stroke_ecosystem. If every query returns 0 rows,
-- you can safely run from 2g-pre onward. If any return rows, run 2a–2f first.
-- =============================================================================
-- (Omit USE if your client or PHP rejects it; select the database in your client.)

-- 2a: Orphan entity_domains (domain_id not in domains) — should return 0 rows
SELECT '2a entity_domains orphans' AS check_step, COUNT(*) AS orphan_count
FROM entity_domains ed
LEFT JOIN domains d ON ed.domain_id = d.domain_id
WHERE d.domain_id IS NULL;

-- 2b: Orphan entity_sources — should return 0 rows
SELECT '2b entity_sources orphans' AS check_step, COUNT(*) AS orphan_count
FROM entity_sources es
LEFT JOIN sources s ON es.source_id = s.source_id
WHERE s.source_id IS NULL;

-- 2c: Frameworks with owner_org_id pointing to missing org — should return 0 rows
SELECT '2c frameworks bad owner_org_id' AS check_step, COUNT(*) AS orphan_count
FROM frameworks f
LEFT JOIN organisations o ON f.owner_org_id = o.organisation_id
WHERE f.owner_org_id IS NOT NULL AND o.organisation_id IS NULL;

-- 2d: Orphan funding_schemes (funder_org_id not in organisations) — should return 0 rows
SELECT '2d funding_schemes orphans' AS check_step, COUNT(*) AS orphan_count
FROM funding_schemes fs
LEFT JOIN organisations o ON fs.funder_org_id = o.organisation_id
WHERE o.organisation_id IS NULL;

-- 2e: Projects with lead_org_id pointing to missing org — should return 0 rows
SELECT '2e projects bad lead_org_id' AS check_step, COUNT(*) AS orphan_count
FROM projects proj
LEFT JOIN organisations o ON proj.lead_org_id = o.organisation_id
WHERE proj.lead_org_id IS NOT NULL AND o.organisation_id IS NULL;

-- 2f: Orphan project_funding (missing project or funding_scheme) — should return 0 rows
SELECT '2f project_funding orphans' AS check_step, COUNT(*) AS orphan_count
FROM project_funding pf
LEFT JOIN projects proj ON pf.project_id = proj.project_id
LEFT JOIN funding_schemes fs ON pf.funding_scheme_id = fs.funding_scheme_id
WHERE proj.project_id IS NULL OR fs.funding_scheme_id IS NULL;
