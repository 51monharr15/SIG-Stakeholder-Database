#!/bin/bash
# Nightly backup of everything needed to rebuild the stakeholder database.
# Runs from cron. Writes to /home/logicalm/stakeholder_backups (outside every web folder).
#
# Scheme: a full baseline at the start of each month, then each night only what changed since it.
#   db-baseline.sql.gz        the whole database at the first run of the month
#   db-YYYY-MM-DD.diff.gz     the difference between that baseline and the database that night
#   photos-baseline.tar.gz    the whole photos folder at the first run of the month
#   photos-YYYY-MM-DD.tar.gz  photos added or changed since the baseline
#   photos-YYYY-MM-DD.list    every photo present that night (shows which were removed)
#   settings-YYYY-MM-DD.tar.gz  the server-only settings files (tiny, kept whole)
# Months older than 12 keep only their baselines. See ops/REBUILD.md for restoring.

set -u
umask 077
ROOT=/home/logicalm/stakeholder_backups
APP=/home/logicalm/stroke/stakeholders
MAILU=/home/logicalm/stroke/SIG_email_util
DB=logicalm_stroke_ecosystem
TODAY=$(date +%F)
MONTH=$(date +%Y-%m)
D="$ROOT/$MONTH"
LOG="$ROOT/backup.log"
TMP=$(mktemp -d "$ROOT/.tmp.XXXXXX") || exit 1
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$D"; chmod 700 "$ROOT" "$D"
say() { echo "$(date '+%F %T') $*" >> "$LOG"; }
fail() { say "FAILED: $*"; exit 1; }

# --- database ---
PHP=/usr/local/bin/php
[ -x "$PHP" ] || fail "php not found at $PHP"
cat > "$TMP/cred.php" <<'PHPEOF'
<?php
$c = file_get_contents($argv[1]);
if (preg_match('/new PDO\(\s*\$dsn,\s*["\x27]([^"\x27]+)["\x27]\s*,\s*(?:\/\/[^\n]*\s*)?["\x27]([^"\x27]*)["\x27]/s', $c, $m)) echo $m[1] . "\n" . $m[2];
PHPEOF
CRED=$("$PHP" "$TMP/cred.php" "$APP/config.php")
DBUSER=$(printf '%s' "$CRED" | sed -n 1p)
DBPASS=$(printf '%s' "$CRED" | sed -n 2p)
[[ "$DBUSER" =~ ^[A-Za-z0-9_]+$ ]] || fail "could not read the database user from config.php"
printf '[client]\nuser=%s\npassword=%s\nhost=localhost\n' "$DBUSER" "$DBPASS" > "$TMP/my.cnf"
mysqldump --defaults-extra-file="$TMP/my.cnf" --single-transaction --skip-lock-tables --skip-extended-insert \
  --order-by-primary --skip-comments --routines "$DB" > "$TMP/db.sql" 2>"$TMP/dump.err" || fail "mysqldump: $(head -c 300 "$TMP/dump.err")"
[ -s "$TMP/db.sql" ] || fail "database dump was empty"
if [ ! -f "$D/db-baseline.sql.gz" ]; then
  gzip -c "$TMP/db.sql" > "$D/db-baseline.sql.gz"; say "database baseline for $MONTH ($(stat -c %s "$D/db-baseline.sql.gz") bytes)"
else
  gunzip -c "$D/db-baseline.sql.gz" > "$TMP/base.sql"
  diff -u "$TMP/base.sql" "$TMP/db.sql" | gzip > "$D/db-$TODAY.diff.gz"
  say "database difference for $TODAY ($(stat -c %s "$D/db-$TODAY.diff.gz") bytes)"
fi

# --- photos ---
PH="$APP/uploads/photos"
if [ -d "$PH" ]; then
  if [ ! -f "$D/photos-baseline.tar.gz" ]; then
    tar -C "$PH" -czf "$D/photos-baseline.tar.gz" . && touch -r "$D/photos-baseline.tar.gz" "$D/.photos-mark"
    say "photos baseline for $MONTH"
  else
    (cd "$PH" && find . -type f -newer "$D/.photos-mark" -print0 | tar --null -T - -czf "$D/photos-$TODAY.tar.gz" 2>/dev/null)
    (cd "$PH" && find . -type f | sort) > "$D/photos-$TODAY.list"
    say "photos changes for $TODAY"
  fi
fi

# --- server-only settings files (tiny, kept whole) ---
tar -czf "$D/settings-$TODAY.tar.gz" -P \
  "$APP/config.php" "$APP/auth_config.php" "$APP/.htpasswd" "$MAILU/config.php" 2>/dev/null || fail "settings archive"

# --- recovery instructions travel with every month's backups ---
[ -f "$ROOT/REBUILD.md" ] && cp "$ROOT/REBUILD.md" "$D/REBUILD.md"

# --- keep every file for 12 months; older months keep only their baselines ---
CUT=$(date -d '12 months ago' +%Y-%m)
for old in "$ROOT"/20??-??; do
  m=$(basename "$old"); [[ "$m" < "$CUT" ]] || continue
  find "$old" -type f ! -name '*baseline*' -delete 2>/dev/null
done
say "done $TODAY"
