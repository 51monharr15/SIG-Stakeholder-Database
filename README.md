# SIG-Stakeholder-Database

Stakeholder database for the Stroke Improvement Group (SIG) digitally enabled peer support project: people, organisations, projects, funding schemes, frameworks and domains, how they connect, and where they are on a map.

**How it works for users** (access, sign-in, permissions, structure): the in-app help page, `help.php`.

## Where things are

- **Live:** `stroke/stakeholders` on the logicalmodel.net server, behind the site password (`.htaccess`).
- **Database:** MariaDB `logicalm_stroke_ecosystem`. Structure in `db/schema.sql`; every change since in `db/migrations/`, in date order. Real data is never stored in this repo.
- **Code:** plain PHP pages at the top level, mirroring the server folder. Shared code in `includes/` (`helpers.php`, `auth.php` for sign-in and permissions).

## Server-only files (never committed)

- `config.php`: database login. Shape in `config.example.php`.
- `auth_config.php`: test mode on/off, ORCID / Google / LinkedIn credentials, mail settings. Shape in `auth_config.example.php`.
- `uploads/photos/`: people's photos.

## Related repos

MeetingScheduler, SIG_email_util (its mail settings send this site's sign-in emails), LUsers, UI-Style-Guide.

## Licence

GNU AGPL v3 (Affero General Public Licence), with one extra condition: keep a visible "Based on the SIG Stakeholder Database" link to this repository. See `LICENSE` and `NOTICE.md`.
