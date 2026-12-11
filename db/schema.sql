CREATE TABLE `domains` (
  `domain_id` int(11) NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `entity_domains` (
  `entity_domain_id` int(11) NOT NULL,
  `entity_type` enum('person','organisation','project','framework') COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int(11) NOT NULL,
  `domain_id` int(11) NOT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `entity_sources` (
  `entity_source_id` int(11) NOT NULL,
  `entity_type` enum('person','organisation','project','framework','funding_scheme') COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int(11) NOT NULL,
  `source_id` int(11) NOT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `frameworks` (
  `framework_id` int(11) NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abbreviation` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `owner_org_id` int(11) DEFAULT NULL,
  `scope` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `funding_schemes` (
  `funding_scheme_id` int(11) NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `funder_org_id` int(11) NOT NULL,
  `description` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `organisations` (
  `organisation_id` int(11) NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `org_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `website` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `persons` (
  `person_id` int(11) NOT NULL,
  `full_name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `preferred_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `person_organisation_roles` (
  `person_org_role_id` int(11) NOT NULL,
  `person_id` int(11) NOT NULL,
  `organisation_id` int(11) NOT NULL,
  `role_title` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_year` smallint(6) DEFAULT NULL,
  `end_year` smallint(6) DEFAULT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `person_project_roles` (
  `person_project_role_id` int(11) NOT NULL,
  `person_id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `role_title` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `projects` (
  `project_id` int(11) NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `acronym` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `project_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lead_org_id` int(11) DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_year` smallint(6) DEFAULT NULL,
  `end_year` smallint(6) DEFAULT NULL,
  `description` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `project_funding` (
  `project_funding_id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `funding_scheme_id` int(11) NOT NULL,
  `amount_currency` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount_value` decimal(18,2) DEFAULT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `sources` (
  `source_id` int(11) NOT NULL,
  `citation` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


ALTER TABLE `domains`
  ADD PRIMARY KEY (`domain_id`),
  ADD UNIQUE KEY `name` (`name`);


ALTER TABLE `entity_domains`
  ADD PRIMARY KEY (`entity_domain_id`),
  ADD KEY `fk_entity_domains_domain` (`domain_id`);


ALTER TABLE `entity_sources`
  ADD PRIMARY KEY (`entity_source_id`),
  ADD KEY `fk_entity_sources_source` (`source_id`);


ALTER TABLE `frameworks`
  ADD PRIMARY KEY (`framework_id`),
  ADD KEY `fk_frameworks_owner_org` (`owner_org_id`);


ALTER TABLE `funding_schemes`
  ADD PRIMARY KEY (`funding_scheme_id`),
  ADD KEY `fk_funding_schemes_funder` (`funder_org_id`);


ALTER TABLE `organisations`
  ADD PRIMARY KEY (`organisation_id`);


ALTER TABLE `persons`
  ADD PRIMARY KEY (`person_id`);


ALTER TABLE `person_organisation_roles`
  ADD PRIMARY KEY (`person_org_role_id`),
  ADD KEY `fk_person_org_person` (`person_id`),
  ADD KEY `fk_person_org_organisation` (`organisation_id`);


ALTER TABLE `person_project_roles`
  ADD PRIMARY KEY (`person_project_role_id`),
  ADD KEY `fk_person_proj_person` (`person_id`),
  ADD KEY `fk_person_proj_project` (`project_id`);


ALTER TABLE `projects`
  ADD PRIMARY KEY (`project_id`),
  ADD KEY `fk_projects_lead_org` (`lead_org_id`);


ALTER TABLE `project_funding`
  ADD PRIMARY KEY (`project_funding_id`),
  ADD KEY `fk_project_funding_project` (`project_id`),
  ADD KEY `fk_project_funding_scheme` (`funding_scheme_id`);


ALTER TABLE `sources`
  ADD PRIMARY KEY (`source_id`);


ALTER TABLE `domains`
  MODIFY `domain_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `entity_domains`
  MODIFY `entity_domain_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `entity_sources`
  MODIFY `entity_source_id` int(11) NOT NULL AUTO_INCREMENT;


ALTER TABLE `frameworks`
  MODIFY `framework_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `funding_schemes`
  MODIFY `funding_scheme_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `organisations`
  MODIFY `organisation_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `persons`
  MODIFY `person_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `person_organisation_roles`
  MODIFY `person_org_role_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `person_project_roles`
  MODIFY `person_project_role_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `projects`
  MODIFY `project_id` int(11) NOT NULL AUTO_INCREMENT,;


ALTER TABLE `entity_domains`
  ADD CONSTRAINT `fk_entity_domains_domain` FOREIGN KEY (`domain_id`) REFERENCES `domains` (`domain_id`) ON DELETE CASCADE ON UPDATE CASCADE;


ALTER TABLE `entity_sources`
  ADD CONSTRAINT `fk_entity_sources_source` FOREIGN KEY (`source_id`) REFERENCES `sources` (`source_id`) ON DELETE CASCADE ON UPDATE CASCADE;


ALTER TABLE `frameworks`
  ADD CONSTRAINT `fk_frameworks_owner_org` FOREIGN KEY (`owner_org_id`) REFERENCES `organisations` (`organisation_id`) ON DELETE SET NULL ON UPDATE CASCADE;


ALTER TABLE `funding_schemes`
  ADD CONSTRAINT `fk_funding_schemes_funder` FOREIGN KEY (`funder_org_id`) REFERENCES `organisations` (`organisation_id`) ON DELETE CASCADE ON UPDATE CASCADE;


ALTER TABLE `person_organisation_roles`
  ADD CONSTRAINT `fk_person_org_organisation` FOREIGN KEY (`organisation_id`) REFERENCES `organisations` (`organisation_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_person_org_person` FOREIGN KEY (`person_id`) REFERENCES `persons` (`person_id`) ON DELETE CASCADE ON UPDATE CASCADE;


ALTER TABLE `person_project_roles`
  ADD CONSTRAINT `fk_person_proj_person` FOREIGN KEY (`person_id`) REFERENCES `persons` (`person_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_person_proj_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE ON UPDATE CASCADE;


ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_lead_org` FOREIGN KEY (`lead_org_id`) REFERENCES `organisations` (`organisation_id`) ON DELETE SET NULL ON UPDATE CASCADE;


ALTER TABLE `project_funding`
  ADD CONSTRAINT `fk_project_funding_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_project_funding_scheme` FOREIGN KEY (`funding_scheme_id`) REFERENCES `funding_schemes` (`funding_scheme_id`) ON DELETE CASCADE ON UPDATE CASCADE;
