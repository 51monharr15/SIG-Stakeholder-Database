# SIG-Stakeholder-Database

Stakeholder database for the Stroke Improvement Group (SIG) digitally enabled peer support project: people, organisations, projects, funding schemes, frameworks and domains, and the roles linking them.

- **Live:** `stroke/stakeholders` on the logicalmodel.net server, behind a password (`.htaccess`).
- **Database:** MariaDB `logicalm_stroke_ecosystem`. Structure in `db/schema.sql`. Real data is never stored here.
- **Code:** plain PHP pages at the top level, mirroring the server folder. `config.php` holds the database login and is not in the repo; `config.example.php` shows its shape.
- `db/history/` and `docs/history/`: Cursor's one-off scripts and notes from March 2026, kept for reference.

Planned: ORCID iD for each person; town-level location for each person, shown on an OpenStreetMap map that groups and splits pins on zoom.

Other work lives in its own repo: MeetingScheduler, SIG_email_util, LUsers, UI-Style-Guide.
