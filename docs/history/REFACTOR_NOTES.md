# Refactor and design notes

## UX: Where to add roles and tags

- **Organisation role** (person ↔ organisation): Can be added from the **People** list (“Add org role” per row), from **person detail** (“Add org role”), or from **organisation detail** (“Add person to this organisation”). The form pre-fills person or organisation when linked from the corresponding context (`person_id` or `organisation_id` in the URL).
- **Project role** (person ↔ project): Added only from **person detail** or **project detail** (“Add person to this project”). Not on the People list to avoid clutter; both sides of the link are on their detail pages.
- **Domain tag** (entity_domain): Added from **person**, **organisation**, or **project detail** (“Add domain tag”), or from **domain detail**. Requires choosing entity type and entity, so is always done from a specific entity’s page or the domain page.

So: organisation roles are quick to add from the list (one common task); project roles and domain tags are added from detail pages where context is clear. If you want the same “add from list” pattern for project role or domain, we could add those buttons to the People list and accept the extra buttons per row.

## Countries dropdown (person.country)

**Can a country be added?** Yes. In the person add/edit form, the country dropdown is populated from existing distinct `person.country` values. The last option is “+ Add new country…”. Choosing it shows a text field; whatever the user types there is saved as the person’s country. That value then appears in the dropdown on future loads (because it comes from `SELECT DISTINCT country FROM persons`). No separate “countries” table is used.

---

## Database cascades (person / organisation / role / entity_domain)

**Goal:** With no explicit PHP deletes for dependent rows, the database should cascade deletes where possible.

**From the last schema dump (Feb 2026):**

- **person_organisation_roles:**  
  - `person_id` → `persons(person_id)` **ON DELETE CASCADE**  
  - `organisation_id` → `organisations(organisation_id)` ON DELETE CASCADE  
  So deleting a person (or organisation) removes their org-role rows.

- **person_project_roles:**  
  - `person_id` → `persons(person_id)` **ON DELETE CASCADE**  
  - `project_id` → `projects(project_id)` ON DELETE CASCADE  
  So deleting a person (or project) removes their project-role rows.

- **entity_domains:**  
  Polymorphic table: `(entity_type, entity_id)` references person, organisation, project, etc. There is **no foreign key** from `entity_domains` to `persons` (or other entity tables), so the DB cannot cascade deletes from persons to entity_domains.  
  **Current approach:** In `person_delete.php`, we explicitly `DELETE FROM entity_domains WHERE entity_type = 'person' AND entity_id = ?` before deleting the person.  
  **Alternative:** A trigger on `persons` (e.g. BEFORE DELETE) that deletes matching `entity_domains` rows would allow “no explicit delete” in PHP; confirm with your DB before adding.

**Before changing cascade behaviour or adding triggers,** confirm the current schema with a fresh SQL dump.

**Current structure (Stroke_EcoSTRUCTURE0603.sql):** Tables have primary keys and AUTO_INCREMENT. The script `db_add_constraints_iterative.sql` adds FKs and indexes. **If you have run it through 2l successfully**, the following are in place: person_organisation_roles and person_project_roles → persons / organisations / projects (ON DELETE CASCADE); entity_domains → domains; entity_sources → sources; frameworks and projects (lead_org_id) → organisations; funding_schemes → organisations; project_funding → projects and funding_schemes. `entity_domains` has no FK to persons (polymorphic); `person_delete.php` still deletes entity_domains for the person before deleting the person.

---

## CSRF (cross-site request forgery)

**Bookmark for a later security pass:** Destructive actions (delete person, delete organisation, delete role, etc.) use POST but do not yet validate a CSRF token. A later pass should introduce session-based CSRF tokens for all forms that change or delete data and validate them in the receiving scripts.

---

## PHP `===` (triple-equal)

**Meaning:** Strict comparison: same value and same type (e.g. string vs string, no coercion).  
**Use here:** For form/query string values (e.g. `$person['country'] === $c`, `$country_select === '__other__'`), `===` is the right choice so we don’t get accidental matches from type juggling. Recommendation stands.

---

## Organisation–project relationship

**Current model:** One “lead” organisation per project (`projects.lead_org_id` → `organisations`). No many-to-many table.

**Decision:** Keep this as the main relationship. Any other organisation–project relationships can be described in notes (e.g. project description or organisation notes).  
**Future:** If we later need “project has many organisations” or “organisation has many projects” in a structured way, we can add a junction table (e.g. `project_organisations`) and a small note here or in the schema.

---

## Linux-friendly filenames

All references to the people list script use **lowercase** `persons.php`. The canonical filename is `persons.php`. If your repo or filesystem still has `Persons.php` (capital P), rename for Linux:

```bash
git mv Persons.php persons.php
```

---

## Flash messages and XSS

Flash messages can contain user content (e.g. “Person ‘Jane’ deleted”). All flash output goes through `show_flash()` in `includes/helpers.php`, which passes the message through `h()` before echoing. Do not echo flash keys directly; use `show_flash()` so output stays escaped.

`show_flash()` displays keys: `success`, `danger`, `info`, `error`. The `error` key is rendered with CSS class `alert-danger` so it matches other error styling.
