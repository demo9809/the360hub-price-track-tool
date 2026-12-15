#!/usr/bin/env bash
# Saves the database and the .env file into ./backups. Keeps the newest 14. Safe to run from cron.
set -euo pipefail
cd "$(dirname "$0")"
mkdir -p backups
stamp="$(date +%Y%m%d-%H%M%S)"
docker compose exec -T db sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --no-tablespaces "$MYSQL_DATABASE"' | gzip > "backups/db-$stamp.sql.gz"
[ -s "backups/db-$stamp.sql.gz" ] || { echo "Backup failed (empty file)." >&2; rm -f "backups/db-$stamp.sql.gz"; exit 1; }
cp .env "backups/env-$stamp.txt"
chmod 600 "backups/env-$stamp.txt" "backups/db-$stamp.sql.gz"
ls -1t backups/db-*.sql.gz 2>/dev/null | tail -n +15 | xargs -r rm -f
ls -1t backups/env-*.txt 2>/dev/null | tail -n +15 | xargs -r rm -f
echo "Backup saved: backups/db-$stamp.sql.gz (and backups/env-$stamp.txt). Copy the backups folder to another computer or storage too."
