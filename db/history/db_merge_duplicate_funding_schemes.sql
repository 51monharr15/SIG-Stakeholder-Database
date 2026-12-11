-- Merge duplicate funding schemes (Funding list had indistinguishable rows with ids in 6 groups).
-- Keep one id per group (lowest), point project_funding at it, then delete the duplicate schemes.
-- Run against your app database. Do a backup first if needed.
--
-- Groups (keep first, merge others into it):
--   8, 15, 22  -> keep 8
--   9, 16, 23  -> keep 9
--  10, 17, 24  -> keep 10
--  11, 18, 25  -> keep 11
--  12, 19, 26  -> keep 12
--  13, 20, 27  -> keep 13
--  14, 21, 28  -> keep 14

-- Step 1: Show what will be merged (run and confirm)
SELECT funding_scheme_id, name, funder_org_id,
       (SELECT name FROM organisations o WHERE o.organisation_id = f.funder_org_id) AS funder_name
FROM funding_schemes f
WHERE funding_scheme_id IN (8,9,10,11,12,13,14, 15,16,17,18,19,20,21, 22,23,24,25,26,27,28)
ORDER BY name, funding_scheme_id;

-- Step 2: Reassign project_funding from duplicate ids to keeper id (so no FK break)
UPDATE project_funding SET funding_scheme_id = 8  WHERE funding_scheme_id IN (15, 22);
UPDATE project_funding SET funding_scheme_id = 9  WHERE funding_scheme_id IN (16, 23);
UPDATE project_funding SET funding_scheme_id = 10 WHERE funding_scheme_id IN (17, 24);
UPDATE project_funding SET funding_scheme_id = 11 WHERE funding_scheme_id IN (18, 25);
UPDATE project_funding SET funding_scheme_id = 12 WHERE funding_scheme_id IN (19, 26);
UPDATE project_funding SET funding_scheme_id = 13 WHERE funding_scheme_id IN (20, 27);
UPDATE project_funding SET funding_scheme_id = 14 WHERE funding_scheme_id IN (21, 28);

-- Step 3: Delete the duplicate funding_schemes (kept 8,9,10,11,12,13,14)
DELETE FROM funding_schemes
WHERE funding_scheme_id IN (15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28);

-- Step 4: Verify (should show 7 unique + 7 kept = 14 schemes, no duplicates)
SELECT f.funding_scheme_id, f.name, o.name AS funder_name
FROM funding_schemes f
LEFT JOIN organisations o ON f.funder_org_id = o.organisation_id
ORDER BY f.name, f.funding_scheme_id;
