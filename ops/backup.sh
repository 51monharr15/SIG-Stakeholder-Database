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
STATUS="$APP/backup_status.txt"   # read by the page footer, home page and backup_log.php; never in GitHub
ALERTS="$ROOT/alert_to.txt"       # one email address per line (server-only); admin@ is always used
FREE() { df -B1 --output=avail "$ROOT" 2>/dev/null | tail -1 | tr -d ' '; }
write_status() {  # $1 = ok|failed; line 1 is what the footer shows, the rest is the end of the log
  local t="BACKUP OK"; [ "$1" = ok ] || t="BACKUP NOT OK"
  { echo "$1|$(date '+%F %T')|$(date +%b\ %-d) $t"; tail -n 200 "$LOG"; } > "$STATUS.new" 2>/dev/null && mv -f "$STATUS.new" "$STATUS"
}
alert() {  # email the people in alert_to.txt, plus admin@stroke.logicalmodel.net
  local to="admin@stroke.logicalmodel.net" a
  [ -f "$ALERTS" ] && while read -r a; do [[ "$a" == *@* ]] && to="$to,$a"; done < "$ALERTS"
  local last; last=$(grep -E ' done ' "$LOG" 2>/dev/null | tail -1 | awk '{print $1}')
  local body="The nightly backup of the stakeholder database failed at $(date '+%F %H:%M').

$1

No backup was made tonight. Last good backup: ${last:-not found in the log}.
Log: $LOG"
  "$PHP" -r 'mail($argv[1], "Stroke ecosystem backup. Failure.", $argv[2], "From: admin@stroke.logicalmodel.net\r\nContent-Type: text/plain; charset=UTF-8", "-fadmin@stroke.logicalmodel.net");' "$to" "$body" 2>/dev/null
}
fail() {  # called as: command || fail "$?" "what failed" "error text"   ("$?" must come first)
  local rc=$1; shift
  local msg="FAILED: $1. Exit code $rc. ${2:+Error: $2. }Disk free: $(FREE) bytes."
  say "$msg"; write_status failed; alert "$msg"; exit 1
}
made() { say "created $1 ($(stat -c %s "$1") bytes)"; }

# --- database ---
PHP=/usr/local/bin/php
[ -x "$PHP" ] || fail "$?" "php not found at $PHP"  # (no alert possible without php)
cat > "$TMP/cred.php" <<'PHPEOF'
<?php
$c = file_get_contents($argv[1]);
if (preg_match('/new PDO\(\s*\$dsn,\s*["\x27]([^"\x27]+)["\x27]\s*,\s*(?:\/\/[^\n]*\s*)?["\x27]([^"\x27]*)["\x27]/s', $c, $m)) echo $m[1] . "\n" . $m[2];
PHPEOF
CRED=$("$PHP" "$TMP/cred.php" "$APP/config.php")
DBUSER=$(printf '%s' "$CRED" | sed -n 1p)
DBPASS=$(printf '%s' "$CRED" | sed -n 2p)
[[ "$DBUSER" =~ ^[A-Za-z0-9_]+$ ]] || fail "$?" "could not read the database user from $APP/config.php" "the user name found was empty or had odd characters"
printf '[client]\nuser=%s\npassword=%s\nhost=localhost\n' "$DBUSER" "$DBPASS" > "$TMP/my.cnf"
mysqldump --defaults-extra-file="$TMP/my.cnf" --single-transaction --skip-lock-tables --skip-extended-insert \
  --order-by-primary --skip-comments --routines "$DB" > "$TMP/db.sql" 2>"$TMP/dump.err" || fail "$?" "mysqldump of $DB" "$(head -c 1000 "$TMP/dump.err")"
[ -s "$TMP/db.sql" ] || fail "$?" "database dump of $DB was empty" "mysqldump ran but wrote nothing"
if [ ! -f "$D/db-baseline.sql.gz" ]; then
  gzip -c "$TMP/db.sql" > "$D/db-baseline.sql.gz" || fail "$?" "writing $D/db-baseline.sql.gz"; say "database baseline for $MONTH"; made "$D/db-baseline.sql.gz"
else
  gunzip -c "$D/db-baseline.sql.gz" > "$TMP/base.sql"
  diff -u "$TMP/base.sql" "$TMP/db.sql" | gzip > "$D/db-$TODAY.diff.gz" || fail "$?" "writing $D/db-$TODAY.diff.gz"
  say "database difference for $TODAY"; made "$D/db-$TODAY.diff.gz"
fi

# --- photos ---
PH="$APP/uploads/photos"
if [ -d "$PH" ]; then
  if [ ! -f "$D/photos-baseline.tar.gz" ]; then
    tar -C "$PH" -czf "$D/photos-baseline.tar.gz" . 2>"$TMP/tar.err" || fail "$?" "photos baseline archive of $PH" "$(head -c 500 "$TMP/tar.err")"
    touch -r "$D/photos-baseline.tar.gz" "$D/.photos-mark"
    say "photos baseline for $MONTH"; made "$D/photos-baseline.tar.gz"
  else
    (cd "$PH" && find . -type f -newer "$D/.photos-mark" -print0 | tar --null -T - -czf "$D/photos-$TODAY.tar.gz" 2>/dev/null)
    (cd "$PH" && find . -type f | sort) > "$D/photos-$TODAY.list"
    say "photos changes for $TODAY"; made "$D/photos-$TODAY.tar.gz"; made "$D/photos-$TODAY.list"
  fi
fi

# --- server-only settings files (tiny, kept whole) ---
tar -czf "$D/settings-$TODAY.tar.gz" -P \
  "$APP/config.php" "$APP/auth_config.php" "$APP/.htpasswd" "$MAILU/config.php" 2>"$TMP/tar.err" || fail "$?" "settings archive" "$(head -c 500 "$TMP/tar.err")"
made "$D/settings-$TODAY.tar.gz"

# --- recovery instructions travel with every month's backups ---
[ -f "$ROOT/REBUILD.md" ] && cp "$ROOT/REBUILD.md" "$D/REBUILD.md"

# --- keep every file for 12 months, then delete the month, so removed details age out ---
CUT=$(date -d '12 months ago' +%Y-%m)
for old in "$ROOT"/20??-??; do
  m=$(basename "$old"); [[ "$m" < "$CUT" ]] || continue
  find "$old" -type f -delete 2>/dev/null; rmdir "$old" 2>/dev/null
done
say "month folder $D now holds $(du -sb "$D" | cut -f1) bytes; disk free $(FREE) bytes"
say "done $TODAY"
write_status ok
