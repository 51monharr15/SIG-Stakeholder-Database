# Deploy to live server with git-ftp

Git-ftp uploads your project files to the server over FTP. Only changed files are sent. The server does **not** need Git.

---

## Quick deploy (after you’ve done one-time setup)

From your project folder:

```powershell
cd "d:\Obsidian\SIG\Stakeholder_EcoSystem\phpsource"

git add -A
git commit -m "Your message"
git ftp push
```

So: **commit** your changes, then **git ftp push** to upload. (If the DB scripts changed, run them on the server after the push — see “After deploy: run DB scripts” below.)

---

## What you need from your host

1. **FTP host** — e.g. `ftp.yoursite.com` or `your-server-ip`
2. **FTP username** — your hosting account’s FTP user
3. **FTP password** — that user’s password
4. **Remote path** — the folder on the server where the app should live, e.g. `/public_html/stakeholders` or `/htdocs/phpsource`. (Often the host’s control panel shows “FTP path” or “Document root”.)

---

## One-time setup (in your project folder)

Open PowerShell in `phpsource` and run these, **replacing the placeholders** with your real values:

```powershell
cd "d:\Obsidian\SIG\Stakeholder_EcoSystem\phpsource"

# FTP server address (no ftp:// prefix for git-ftp url)
git config git-ftp.url "FTP_HOST"

# Your FTP username
git config git-ftp.user "FTP_USERNAME"

# Your FTP password (stored only in this machine’s .git/config, not in the repo)
git config git-ftp.password "FTP_PASSWORD"

# Path on the server where the app goes (starts with /)
git config git-ftp.remote-root "/path/on/server"
```

**Example** (fake values):

```powershell
git config git-ftp.url "ftp.logicalmodel.net"
git config git-ftp.user "logicalm_ftpuser"
git config git-ftp.password "YourFtpPassword"
git config git-ftp.remote-root "/public_html/stakeholders"
```

---

## First time: upload everything

From the same folder:

```powershell
git ftp init
```

This sends all tracked files to the server. Use it only once (or when the server folder is empty).

---

## Later: upload only what changed

After you’ve committed changes locally:

```powershell
git ftp push
```

Only files that changed since the last `git ftp push` (or `init`) are uploaded.

---

## After deploy: run DB scripts on the server

The database lives on the server. After `git ftp push`, run these **two scripts in this order** on the server (see **DEPLOY_DB_SCRIPTS.md**):

1. **DB_DUPLICATE_ORGANISATION_FIX.sql**
2. **DB_REPRESENTATION_AMENDMENTS.sql**

**On the server** you can either:

- **Option A (PHP)** — From the app directory: `php run_db_deploy.php` (runs both scripts in order using `config.php`).
- **Option B (MySQL client)** — `mysql -h ... -u ... -p logicalm_stroke_ecosystem < DB_DUPLICATE_ORGANISATION_FIX.sql` then the same for `DB_REPRESENTATION_AMENDMENTS.sql`.

Back up the database before running. Credentials are in `config.php` on the server.

---

## Summary

| Step            | Command        | When |
|-----------------|----------------|------|
| One-time setup  | `git config git-ftp.*` (see above) | Once per machine |
| First upload    | `git ftp init` | Once per server folder |
| Every deploy    | `git ftp push` | After you commit and want to go live |
| DB on server    | Run the 2 SQL scripts in order (see above) | After deploy if DB scripts changed |

---

## If something goes wrong

- **“git-ftp not found”** — Install it (e.g. `choco install git-ftp` on Windows, or download from [git-ftp](https://git-ftp.github.io/)).
- **“Connection refused” / “Login incorrect”** — Check host, username, password and (if the host uses it) port; some hosts need FTPS (port 21 or 990).
- **Files in wrong place** — Adjust `git-ftp.remote-root` so it points to the correct folder on the server.

After you’ve set `git-ftp.url`, `user`, `password`, and `remote-root`, you only need to run **`git ftp init`** once, then **`git ftp push`** whenever you want to deploy.
