-- =============================================================================
-- Add foreign keys and missing indexes (iterative; run and fix errors as needed)
-- Database: logicalm_stroke_ecosystem (structure from Stroke_EcoSTRUCTURE0603.sql)
-- =============================================================================
-- Current state from your dump: PRIMARY KEYs and AUTO_INCREMENT on all tables,
-- but NO foreign key constraints. Some tables have keys on FK columns, but
-- person_project_roles has no key on (person_id, project_id), and project_funding
-- has no index section in the dump (add if missing).
--
-- Run in order. If a step fails, note the error and we can fix (e.g. more orphan
-- cleanup or change CASCADE to SET NULL). Then re-run from the failed step.
--
-- TROUBLESHOOTING:
-- - "Duplicate key" / "Multiple primary key" in STEP 0: that index already exists;
--   comment out that ALTER or run SHOW INDEX FROM <table> and skip the line.
-- - errno 121 on 2g: run 2g-pre (DROP KEY) then re-run from 2g.
-- - #1553 "Cannot drop index ... needed in a foreign key constraint": that FK already
--   exists; skip that DROP and its ADD CONSTRAINT, continue from the next step.
-- - errno 150 on 2h: run 2h-fix (ADD PRIMARY KEY on sources), then retry 2h.
-- - #1091 "Can't DROP ... check that it exists" on 2h-pre: index already gone; skip 2h-pre, run 2h.
-- - "Cannot add foreign key" (err 1215/1452): usually orphan data; run the
--   corresponding orphan-cleanup block for that table and retry the ADD CONSTRAINT.
-- - To run only one iteration: run STEP 0, then run only the 1a–1d block (iter 1)
--   or only the 2a–2l block (iter 2). Fix any error before continuing.
-- =============================================================================

-- (Omit USE if your client or PHP rejects it; select the database in your client.)

-- -----------------------------------------------------------------------------
-- STEP 0: Add missing indexes (needed before adding FKs)
-- If you get "duplicate key" or "key already exists", skip that line.
-- -----------------------------------------------------------------------------

-- person_project_roles: FK columns need keys
ALTER TABLE `person_project_roles`
  ADD KEY `fk_person_proj_person` (`person_id`),
  ADD KEY `fk_person_proj_project` (`project_id`);

-- projects: lead_org_id for FK
ALTER TABLE `projects`
  ADD KEY `fk_projects_lead_org` (`lead_org_id`);

-- project_funding: dump had no index section for this table. If PRIMARY KEY already
-- exists, run only the two ADD KEY lines (skip ADD PRIMARY KEY).
ALTER TABLE `project_funding`
  ADD PRIMARY KEY (`project_funding_id`),
  ADD KEY `fk_project_funding_project` (`project_id`),
  ADD KEY `fk_project_funding_scheme` (`funding_scheme_id`);


-- =============================================================================
-- ITERATION 1: Clean orphans then add FKs that reference persons, organisations, projects
-- (Orphan = row in child where parent id doesn't exist. These break FK add.)
-- =============================================================================

-- 1a) Orphans in person_organisation_roles (LEFT JOIN avoids subquery update limits)
DELETE por FROM `person_organisation_roles` por
LEFT JOIN `persons` p ON por.`person_id` = p.`person_id`
LEFT JOIN `organisations` o ON por.`organisation_id` = o.`organisation_id`
WHERE p.`person_id` IS NULL OR o.`organisation_id` IS NULL;

-- 1b) Orphans in person_project_roles
DELETE pr FROM `person_project_roles` pr
LEFT JOIN `persons` p ON pr.`person_id` = p.`person_id`
LEFT JOIN `projects` proj ON pr.`project_id` = proj.`project_id`
WHERE p.`person_id` IS NULL OR proj.`project_id` IS NULL;

-- 1c) Add FKs for person_organisation_roles
ALTER TABLE `person_organisation_roles`
  ADD CONSTRAINT `fk_person_org_person`
    FOREIGN KEY (`person_id`) REFERENCES `persons` (`person_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_person_org_organisation`
    FOREIGN KEY (`organisation_id`) REFERENCES `organisations` (`organisation_id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- 1d) Add FKs for person_project_roles
ALTER TABLE `person_project_roles`
  ADD CONSTRAINT `fk_person_proj_person`
    FOREIGN KEY (`person_id`) REFERENCES `persons` (`person_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_person_proj_project`
    FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`)
    ON DELETE CASCADE ON UPDATE CASCADE;


-- =============================================================================
-- ITERATION 2: Clean remaining orphans then add FKs for domains, sources, orgs, projects, funding
-- =============================================================================

-- 2a) Orphans in entity_domains (only domain_id is enforced)
DELETE ed FROM `entity_domains` ed
LEFT JOIN `domains` d ON ed.`domain_id` = d.`domain_id`
WHERE d.`domain_id` IS NULL;

-- 2b) Orphans in entity_sources
DELETE es FROM `entity_sources` es
LEFT JOIN `sources` s ON es.`source_id` = s.`source_id`
WHERE s.`source_id` IS NULL;

-- 2c) Orphans in frameworks (owner_org_id) -> set NULL so FK can be SET NULL
UPDATE `frameworks` f
LEFT JOIN `organisations` o ON f.`owner_org_id` = o.`organisation_id`
SET f.`owner_org_id` = NULL
WHERE f.`owner_org_id` IS NOT NULL AND o.`organisation_id` IS NULL;

-- 2d) Orphans in funding_schemes (funder_org_id NOT NULL, so delete rows)
DELETE fs FROM `funding_schemes` fs
LEFT JOIN `organisations` o ON fs.`funder_org_id` = o.`organisation_id`
WHERE o.`organisation_id` IS NULL;

-- 2e) Orphans in projects (lead_org_id) -> set NULL
UPDATE `projects` proj
LEFT JOIN `organisations` o ON proj.`lead_org_id` = o.`organisation_id`
SET proj.`lead_org_id` = NULL
WHERE proj.`lead_org_id` IS NOT NULL AND o.`organisation_id` IS NULL;

-- 2f) Orphans in project_funding
DELETE pf FROM `project_funding` pf
LEFT JOIN `projects` proj ON pf.`project_id` = proj.`project_id`
LEFT JOIN `funding_schemes` fs ON pf.`funding_scheme_id` = fs.`funding_scheme_id`
WHERE proj.`project_id` IS NULL OR fs.`funding_scheme_id` IS NULL;

-- 2g-pre) Drop existing index on domain_id (avoids errno 121 when adding FK below).
-- If you get #1553 "Cannot drop index ... needed in a foreign key constraint", the FK
-- already exists — skip 2g-pre and 2g and continue from 2h-pre.
ALTER TABLE `entity_domains` DROP KEY `fk_entity_domains_domain`;

-- 2g) FK entity_domains -> domains (skip if 2g-pre failed with #1553 — FK already there)
ALTER TABLE `entity_domains`
  ADD CONSTRAINT `fk_entity_domains_domain`
    FOREIGN KEY (`domain_id`) REFERENCES `domains` (`domain_id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- 2h-fix) Structure dump may omit PRIMARY KEY on sources; FK requires it (errno 150). Add if missing.
-- If you get "Multiple primary key", skip this line.
ALTER TABLE `sources` ADD PRIMARY KEY (`source_id`);

-- 2h-pre) Drop existing index so ADD CONSTRAINT can create it (avoids errno 121).
-- If you get #1091 "Can't DROP ... check that it exists", skip this line and run 2h.
ALTER TABLE `entity_sources` DROP KEY `fk_entity_sources_source`;

-- 2h) FK entity_sources -> sources
ALTER TABLE `entity_sources`
  ADD CONSTRAINT `fk_entity_sources_source`
    FOREIGN KEY (`source_id`) REFERENCES `sources` (`source_id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- 2i-pre) Drop existing index so ADD CONSTRAINT can create it (avoids errno 121).
ALTER TABLE `frameworks` DROP KEY `fk_frameworks_owner_org`;

-- 2i) FK frameworks -> organisations (owner_org_id, SET NULL on delete)
ALTER TABLE `frameworks`
  ADD CONSTRAINT `fk_frameworks_owner_org`
    FOREIGN KEY (`owner_org_id`) REFERENCES `organisations` (`organisation_id`)
    ON DELETE SET NULL ON UPDATE CASCADE;

-- 2j-pre) Drop existing index so ADD CONSTRAINT can create it (avoids errno 121).
ALTER TABLE `funding_schemes` DROP KEY `fk_funding_schemes_funder`;

-- 2j) FK funding_schemes -> organisations
ALTER TABLE `funding_schemes`
  ADD CONSTRAINT `fk_funding_schemes_funder`
    FOREIGN KEY (`funder_org_id`) REFERENCES `organisations` (`organisation_id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- 2k) FK projects -> organisations (lead_org_id, SET NULL on delete)
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_lead_org`
    FOREIGN KEY (`lead_org_id`) REFERENCES `organisations` (`organisation_id`)
    ON DELETE SET NULL ON UPDATE CASCADE;

-- 2l) FKs project_funding -> projects, funding_schemes
ALTER TABLE `project_funding`
  ADD CONSTRAINT `fk_project_funding_project`
    FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_project_funding_scheme`
    FOREIGN KEY (`funding_scheme_id`) REFERENCES `funding_schemes` (`funding_scheme_id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- =============================================================================
-- NOTE: entity_domains (entity_type, entity_id) is polymorphic (person, org, project, framework).
-- We do NOT add FKs from entity_domains to persons/organisations/projects, so the app (or a trigger)
-- must delete entity_domains rows when a person/org/project is deleted. person_delete.php
-- already deletes entity_domains for the person before deleting the person.
-- =============================================================================
