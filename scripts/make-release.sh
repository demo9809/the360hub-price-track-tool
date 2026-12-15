#!/usr/bin/env bash
# Builds the files you upload to your server: releases/the360hub-price-intelligence-<version>.zip and .tar.gz
# Usage: scripts/make-release.sh [version]
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION="${1:-$(date +%Y.%m.%d)}"
NAME="the360hub-price-intelligence-$VERSION"
OUT="releases"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$STAGE/$NAME" "$OUT"
# copy the app without development files, secrets and local data
tar --exclude='./.git' --exclude='./.github' --exclude='./.env' --exclude='./.env.backup' --exclude='./vendor' --exclude='./releases' \
    --exclude='./backups' --exclude='./node_modules' --exclude='./tests' --exclude='./.phpunit.cache' --exclude='./.phpunit.result.cache' --exclude='./bootstrap/cache/*.php' --exclude='./database/*.sqlite' \
    --exclude='./storage/logs/*.log' --exclude='./storage/framework/cache/data' --exclude='./storage/framework/sessions' --exclude='./storage/framework/views' \
    -cf - . | tar -xf - -C "$STAGE/$NAME"
mkdir -p "$STAGE/$NAME/storage/framework/cache" "$STAGE/$NAME/storage/framework/sessions" "$STAGE/$NAME/storage/framework/views" "$STAGE/$NAME/storage/logs"
touch "$STAGE/$NAME/storage/logs/.gitignore"
echo "$VERSION" > "$STAGE/$NAME/VERSION"

# ship the PHP libraries so a plain server install (without Docker) needs no composer
( cd "$STAGE/$NAME" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-scripts --ignore-platform-reqs >/dev/null )
# drop what a running site never needs (git history, each library's own tests and docs)
find "$STAGE/$NAME/vendor" -name .git -prune -exec rm -rf {} + 2>/dev/null || true
find "$STAGE/$NAME/vendor" -mindepth 3 -maxdepth 3 -type d \( -name tests -o -name Tests -o -name docs \) -prune -exec rm -rf {} + 2>/dev/null || true

( cd "$STAGE" && tar -czf "$OLDPWD/$OUT/$NAME.tar.gz" "$NAME" && zip -qr "$OLDPWD/$OUT/$NAME.zip" "$NAME" )
# a flat zip for shared hosting (Hostinger): files sit at the top of the zip, no Docker files
( cd "$STAGE/$NAME" && zip -qr "$OLDPWD/$OUT/the360hub-hostinger-$VERSION.zip" . \
    -x 'docker/*' 'scripts/*' 'Dockerfile' '.dockerignore' 'docker-compose*' 'install.sh' 'update.sh' 'backup.sh' 'restore.sh' '.github/*' '.env.example' )
echo "Created:"
ls -lh "$OUT/$NAME.zip" "$OUT/$NAME.tar.gz" "$OUT/the360hub-hostinger-$VERSION.zip"
