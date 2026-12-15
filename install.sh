#!/usr/bin/env bash
# One-step installer for The360Hub Price Intelligence (needs Docker).
# Usage:  ./install.sh
# Optional: ./install.sh --url https://prices.example.com --email you@example.com --name "Your Name" --port 8080 --domain prices.example.com
set -euo pipefail
cd "$(dirname "$0")"

say() { printf '\n%s\n' "$*"; }
die() { printf '\nProblem: %s\n' "$*" >&2; exit 1; }

URL=""; EMAIL=""; NAME=""; PORT=""; DOMAIN=""
while [ $# -gt 0 ]; do
  case "$1" in
    --url) URL="$2"; shift 2 ;;
    --email) EMAIL="$2"; shift 2 ;;
    --name) NAME="$2"; shift 2 ;;
    --port) PORT="$2"; shift 2 ;;
    --domain) DOMAIN="$2"; shift 2 ;;
    *) die "Unknown option $1" ;;
  esac
done

command -v docker >/dev/null 2>&1 || die "Docker is not installed. On Ubuntu run:  curl -fsSL https://get.docker.com | sh   then run ./install.sh again."
docker compose version >/dev/null 2>&1 || die "Docker Compose is missing. Install the 'docker-compose-plugin' package, then run ./install.sh again."
command -v openssl >/dev/null 2>&1 || die "openssl is needed to create secret keys. Install it (apt install openssl) and run again."
docker info >/dev/null 2>&1 || die "Docker is installed but not running, or you need 'sudo'. Try:  sudo ./install.sh"

[ ! -f .env ] || die "This folder is already installed (a .env file exists). To upgrade use ./update.sh. To start over, move the .env file away first. Never delete it without a backup: it holds the key that protects your saved WooCommerce keys."

PORT="${PORT:-8080}"
if [ -n "$DOMAIN" ] && [ -z "$URL" ]; then URL="https://$DOMAIN"; fi
if [ -z "$URL" ]; then
  IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
  DEFAULT="http://${IP:-localhost}:${PORT}"
  if [ -t 0 ]; then read -r -p "Web address of this tool [${DEFAULT}]: " URL || true; fi
  URL="${URL:-$DEFAULT}"
fi
URL="${URL%/}"
if [ -z "$EMAIL" ]; then
  if [ -t 0 ]; then read -r -p "Your email (this becomes your login) [admin@the360hub.com]: " EMAIL || true; fi
  EMAIL="${EMAIL:-admin@the360hub.com}"
fi
NAME="${NAME:-Administrator}"

rand() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-"$1"; }
APP_KEY="base64:$(openssl rand -base64 32)"
DB_PASSWORD="$(rand 28)"
DB_ROOT_PASSWORD="$(rand 28)"
ADMIN_PASSWORD="$(rand 16)-$(rand 4)"

SECURE=false; BIND=0.0.0.0
case "$URL" in https://*) SECURE=true ;; esac
if [ -n "$DOMAIN" ]; then BIND=127.0.0.1; fi

cp .env.production.example .env
chmod 600 .env
setv() { # setv KEY VALUE  (values here never contain | or newlines)
  sed -i.bak "s|^$1=.*|$1=$2|" .env && rm -f .env.bak
}
setv APP_KEY "$APP_KEY"
setv APP_URL "$URL"
setv APP_PORT "$PORT"
setv BIND_ADDRESS "$BIND"
setv DOMAIN "$DOMAIN"
setv DB_PASSWORD "$DB_PASSWORD"
setv DB_ROOT_PASSWORD "$DB_ROOT_PASSWORD"
setv SESSION_SECURE_COOKIE "$SECURE"

FILES="-f docker-compose.yml"
if [ -n "$DOMAIN" ]; then FILES="$FILES -f docker-compose.https.yml"; fi
echo "COMPOSE_FILE=$(echo "$FILES" | sed 's/-f //g; s/ /:/g')" >> .env

say "Building and starting (the first time takes a few minutes)..."
# shellcheck disable=SC2086
docker compose $FILES up -d --build

say "Waiting for the app to become ready..."
for i in $(seq 1 100); do
  state="$(docker inspect --format '{{.State.Health.Status}}' "$(docker compose ps -q app)" 2>/dev/null || true)"
  [ "$state" = "healthy" ] && break
  sleep 3
  if [ "$i" -eq 100 ]; then
    docker compose logs --tail 40 app || true
    die "The app did not start. The messages above say why. Fix the cause and run:  docker compose up -d"
  fi
done

docker compose exec -T app php artisan app:create-admin "$EMAIL" --name="$NAME" --password="$ADMIN_PASSWORD" >/dev/null

cat <<EOM

==================================================================
 Installed.

 Open:      $URL
 Log in:    $EMAIL
 Password:  $ADMIN_PASSWORD

 Write the password down now and change it after logging in
 (top right menu). It is not stored anywhere else.

 Next steps are in docs/INSTALL.md ("After installing"):
   1. Settings > WooCommerce: add your store address and API keys
   2. Products > Add products: pick the products to track
   3. Add competitor links and the supplier cost

 Keep a copy of the .env file somewhere safe (./backup.sh does it).
==================================================================
EOM
