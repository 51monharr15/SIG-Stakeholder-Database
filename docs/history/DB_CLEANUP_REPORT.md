# Database integrity report – logicalm_stroke_ecosystem

**Sources:** `FullData.sql` (data), `quickExport.sql` (schema, FK, A_I)  
**Checked:** Referential integrity, orphans, schema vs data

---

## 1. Referential integrity – issues found

### 1.1 Orphan rows in `entity_domains`

`entity_domains` links entities (person/organisation/project/framework) to `domains`. The `entity_id` must point to an existing row in the corresponding table.

| entity_domain_id | entity_type   | entity_id | domain_id | Issue |
|------------------|---------------|-----------|-----------|--------|
| **158**          | organisation  | **9**     | 1         | Organisation id 9 does not exist (organisations jump 8 → 10). |
| **390**          | organisation  | **160**   | 14        | Organisation id 160 does not exist. |

**Conclusion:** Two rows reference missing organisations and will violate a foreign key if you add one from `organisations` to `entity_domains`, or cause inconsistent data if FKs are not enforced.

---

## 2. What was checked and is OK

- **domains:** All `domain_id` values in `entity_domains` are 1–16; all exist. ✓  
- **entity_domains (person):** All `entity_id` values for `entity_type = 'person'` exist in `persons`. ✓  
- **entity_domains (project):** All `entity_id` values for `entity_type = 'project'` exist in `projects`. ✓  
- **entity_domains (framework):** All `entity_id` values for `entity_type = 'framework'` exist in `frameworks`. ✓  
- **person_organisation_roles:** All `person_id` and `organisation_id` exist. ✓  
- **person_project_roles:** All `person_id` and `project_id` exist. ✓  
- **projects.lead_org_id:** All non-NULL values exist in `organisations`. ✓  
- **frameworks.owner_org_id:** All non-NULL values exist in `organisations`. ✓  
- **funding_schemes.funder_org_id:** All exist in `organisations`. ✓  
- **project_funding:** All `project_id` and `funding_scheme_id` exist. ✓  

---

## 3. Optional / minor notes

- **Duplicate organisation names:** `organisations` has id 3 and 201 both as “Different Strokes” (different URLs). Decide if one should be merged or removed; no SQL change suggested here.
- **Test data:** Person 159 (Dummy), 160 (Test User); organisation 205 (Test Org); projects 92, 94; project_funding (0, 94, 3, …). Optional cleanup is in the SQL file as a separate section.
- **project_funding_id = 0:** One row uses `project_funding_id = 0`. Allowed if the column permits it; no change required for integrity.
- **Typo in URL:** Organisation 205 has `website = 'https:/stroke.logicalmodel.net/flarum/'` (one slash). Consider fixing to `https://`.

---

## 4. Summary

- **Must fix for integrity:** Remove the 2 orphan rows from `entity_domains` (organisation 9 and 160).
- **Optional:** Remove test data and fix URL typo; see `DB_CLEANUP.sql`.
