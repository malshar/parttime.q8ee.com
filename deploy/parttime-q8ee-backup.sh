#!/bin/bash
# Nightly backup for parttime.q8ee.com: DB + .env (APP_KEY — without it the
# encrypted civil IDs/IBANs are unreadable) + applicant documents and generated
# files under storage/app/private. Keeps 14 days. Installed by
# deploy/install-backup.sh to /usr/local/bin, run by /etc/cron.d/parttime-q8ee-backup.
#
# Every step is checked: a failed or empty dump stops the run and is recorded.
# The result of each run is written to storage/app/private/backup-status.json,
# which the admin dashboard reads, so a backup that stopped running is visible
# on the site without logging in to the server.
set -uo pipefail
D=/srv/backups/parttime.q8ee.com
APP=/srv/www/parttime.q8ee.com/app
STATUS="$APP/storage/app/private/backup-status.json"
TS=$(date +%Y%m%d)

status() { # ok db_bytes files_bytes error
    printf '{"at":"%s","ok":%s,"db_bytes":%s,"files_bytes":%s,"error":"%s"}\n' "$(date -Iseconds)" "$1" "$2" "$3" "$4" > "$STATUS.tmp" \
        && chmod 644 "$STATUS.tmp" && mv "$STATUS.tmp" "$STATUS"
}
fail() {
    echo "$(date -Iseconds) FAILED: $1"
    status false 0 0 "$1"
    exit 1
}

mkdir -p "$D" || fail "backup directory"
chmod 700 "$D"

mysqldump --defaults-file=/etc/mysql/debian.cnf --single-transaction parttime | gzip > "$D/db-$TS.sql.gz.tmp" || fail "database dump"
gzip -t "$D/db-$TS.sql.gz.tmp" || fail "database dump is damaged"
[ "$(stat -c %s "$D/db-$TS.sql.gz.tmp")" -gt 2000 ] || fail "database dump is empty"
mv "$D/db-$TS.sql.gz.tmp" "$D/db-$TS.sql.gz"

cp "$APP/.env" "$D/env-$TS" || fail "copy of .env"

# tar exits 1 when a file changed while it was read (an upload in progress): still a usable archive.
tar -czf "$D/private-$TS.tar.gz" --exclude=private/generated/tmp --exclude=private/backup-status.json -C "$APP/storage/app" private 2>/dev/null
[ $? -le 1 ] || fail "documents archive"

chmod 600 "$D"/*
find "$D" -type f -mtime +14 -delete

DB_BYTES=$(stat -c %s "$D/db-$TS.sql.gz")
FILES_BYTES=$(stat -c %s "$D/private-$TS.tar.gz")
status true "$DB_BYTES" "$FILES_BYTES" ""
echo "$(date -Iseconds) OK: database $DB_BYTES bytes, documents $FILES_BYTES bytes"
