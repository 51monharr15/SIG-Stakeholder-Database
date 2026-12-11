-- Debug: find rows that look the same on list pages (same name + same key field)
-- Run in MySQL/MariaDB (no USE; set your database first).
--
-- HOW TO DEBUG "same-looking rows":
-- 1) Run this script: if you get rows, you have duplicate-looking data (same name + same funder/owner/lead).
-- 2) In the browser open the list with ?debug=1 (e.g. funding_schemes.php?debug=1). You'll see id= for each row.
--    If two rows show the same name and same "Funder:" but different ids, the issue is data (duplicates), not the code.
-- 3) Fix data: merge or delete duplicates, or add a distinguishing field (e.g. show description snippet in the UI).
--
-- If these return rows, the issue is DATA; then either merge/delete duplicates or add another distinguishing field in the UI.

-- 1) Funding schemes: same name AND same funder (only id differs)
SELECT 'Funding schemes: same name + same funder' AS check_label;
SELECT f.funding_scheme_id, f.name, f.funder_org_id, o.name AS funder_name
FROM funding_schemes f
LEFT JOIN organisations o ON f.funder_org_id = o.organisation_id
WHERE (f.name, COALESCE(f.funder_org_id, -1)) IN (
  SELECT f2.name, COALESCE(f2.funder_org_id, -1)
  FROM funding_schemes f2
  GROUP BY f2.name, COALESCE(f2.funder_org_id, -1)
  HAVING COUNT(*) > 1
)
ORDER BY f.name, f.funding_scheme_id;

-- 2) Frameworks: same name AND same owner
SELECT 'Frameworks: same name + same owner' AS check_label;
SELECT fr.framework_id, fr.name, fr.owner_org_id, o.name AS owner_name
FROM frameworks fr
LEFT JOIN organisations o ON fr.owner_org_id = o.organisation_id
WHERE (fr.name, COALESCE(fr.owner_org_id, -1)) IN (
  SELECT fr2.name, COALESCE(fr2.owner_org_id, -1)
  FROM frameworks fr2
  GROUP BY fr2.name, COALESCE(fr2.owner_org_id, -1)
  HAVING COUNT(*) > 1
)
ORDER BY fr.name, fr.framework_id;

-- 3) Projects: same name AND same lead org
SELECT 'Projects: same name + same lead org' AS check_label;
SELECT p.project_id, p.name, p.lead_org_id, o.name AS lead_org_name
FROM projects p
LEFT JOIN organisations o ON p.lead_org_id = o.organisation_id
WHERE (p.name, COALESCE(p.lead_org_id, -1)) IN (
  SELECT p2.name, COALESCE(p2.lead_org_id, -1)
  FROM projects p2
  GROUP BY p2.name, COALESCE(p2.lead_org_id, -1)
  HAVING COUNT(*) > 1
)
ORDER BY p.name, p.project_id;
