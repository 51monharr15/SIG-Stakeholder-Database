# Rebuilding the stakeholder database from nothing

No secrets in this note. Everything it points to is either in this repository or in the backup folder.

## What lives where

| Part | Where it is kept |
|------|------------------|
| Code, access rules, database structure | This repository (`main`). The live build number is in the `VERSION` file. |
| Database contents | Nightly backups (below) |
| Photos | Nightly backups (below) |
| Server-only settings: `config.php`, `auth_config.php`, `.htpasswd` in the stakeholders folder, and `config.php` in `SIG_email_util` | Nightly backups (below) |
| Email sender code | Repository `SIG_email_util` |

## Backups

- Script: `ops/backup.sh`. Run each night by a scheduled task in cPanel.
- Folder: `/home/logicalm/stakeholder_backups`, one folder per month (for example `2026-12`). It is outside every web folder.
- Each month holds a full baseline (`db-baseline.sql.gz`, `photos-baseline.tar.gz`), then one small difference file per night.
- Every file is kept for 12 months. After that only the monthly baselines are kept.
- Progress and failures are written to `backup.log` in the same folder.

## Restoring a given day

1. Take the folder for that month. Unzip `db-baseline.sql.gz`.
2. If the day is not the first of the month, unzip that day's `db-YYYY-MM-DD.diff.gz` and apply it with `patch baseline.sql < diff`.
3. Load the result into an empty database with `mysql`.
4. Unpack `photos-baseline.tar.gz` into `stakeholders/uploads/photos`, then unpack that day's `photos-YYYY-MM-DD.tar.gz` over it. Remove any photo not named in that day's `photos-YYYY-MM-DD.list`.
5. Unpack that day's `settings-YYYY-MM-DD.tar.gz` (the files go back to their original paths).

## Rebuilding on a new server

1. Create the MariaDB database `logicalm_stroke_ecosystem` and a database user with all rights on it.
2. Put the code from this repository into the stakeholders folder (`/home/logicalm/stroke/stakeholders`).
3. Restore the settings files, the database and the photos as above. Make sure `config.php` holds the new database user's name and password.
4. Add the scheduled tasks:
   - nightly: `bash /home/logicalm/stakeholder_backups/backup.sh` (copy `ops/backup.sh` there first)
   - hourly at 26 minutes past: `/usr/local/bin/php /home/logicalm/stroke/SIG_email_util/cron/install_mail_tables.php >> /home/logicalm/stroke/SIG_email_util/install_log.txt 2>&1` (makes sure the mail tables exist)
5. Point `stroke.logicalmodel.net` at the server. The database lives under `/stakeholders`.

Not scheduled and not switched on: the welcome and re-engage mailings in `SIG_email_util`.
