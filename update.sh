#!/usr/bin/env bash
# Upgrade to a newer version. Unpack the new release over this folder first (your .env and data stay).
set -euo pipefail
cd "$(dirname "$0")"
[ -f .env ] || { echo "No .env here, so nothing is installed in this folder. Run ./install.sh instead." >&2; exit 1; }
echo "Saving a backup first..."
./backup.sh
echo "Rebuilding..."
docker compose up -d --build
echo "Waiting for the app..."
for i in $(seq 1 100); do
  [ "$(docker inspect --format '{{.State.Health.Status}}' "$(docker compose ps -q app)" 2>/dev/null || true)" = "healthy" ] && { echo "Updated and running."; docker image prune -f >/dev/null 2>&1 || true; exit 0; }
  sleep 3
done
docker compose logs --tail 40 app
echo "The app did not become healthy. Your data is safe. The backup is in ./backups." >&2
exit 1
