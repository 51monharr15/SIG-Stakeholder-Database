# Database scripts – run on the server in order

Deploy files first with **git-ftp** (see **DEPLOY_GITFTP.md**). Then on the server run these **two scripts in this order**:

1. **DB_DUPLICATE_ORGANISATION_FIX.sql** – Merge Different Strokes (201→3), delete org 201.
2. **DB_REPRESENTATION_AMENDMENTS.sql** – Persons, orgs 17 & 10, project 60 URL, link table fix.

**On the server:**

- **PHP (both in one go):**  
  `php run_db_deploy.php`  
  (Uses `config.php`; runs script 1 then script 2.)

- **MySQL client:**  
  ```bash
  mysql -h localhost -u logicalm_strokesuperu -p logicalm_stroke_ecosystem < DB_DUPLICATE_ORGANISATION_FIX.sql
  mysql -h localhost -u logicalm_strokesuperu -p logicalm_stroke_ecosystem < DB_REPRESENTATION_AMENDMENTS.sql
  ```  
  Use the same credentials as in `config.php`.

**Backup the database before running.**
