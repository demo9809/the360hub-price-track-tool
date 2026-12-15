#!/usr/bin/env bash
# Puts a saved database backup back. Usage: ./restore.sh backups/db-YYYYMMDD-HHMMSS.sql.gz
set -euo pipefail
cd "$(dirname "$0")"
f="${1:-}"
[ -n "$f" ] && [ -f "$f" ] || { echo "Usage: ./restore.sh backups/db-<date>.sql.gz" >&2; exit 1; }
read -r -p "This replaces ALL current data with the backup. Type YES to continue: " a
[ "$a" = "YES" ] || { echo "Cancelled."; exit 1; }
gunzip -c "$f" | docker compose exec -T db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
docker compose restart app
echo "Restored."
