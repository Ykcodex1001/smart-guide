#!/usr/bin/env bash
# Installs Smart Furniture on an Ubuntu/Debian server with Docker, alongside
# anything already running there: its own Docker project, database and port.
#   bash docker/deploy-vps.sh
#   ANTHROPIC_API_KEY=... KIRI_API_KEY=... bash docker/deploy-vps.sh   (photo -> 3D with Claude, exact scans with KIRI)
set -euo pipefail
cd "$(dirname "$0")/.."
PROJECT=smart-furniture

if ! command -v docker >/dev/null 2>&1; then
  echo "== Installing Docker"
  curl -fsSL https://get.docker.com | sh
fi
docker compose version >/dev/null

# A free port (never touches services already on 80/443/8000...).
if [ -z "${APP_PORT:-}" ]; then
  for p in 8088 8090 8800 8899 9088; do
    if ! (exec 3<>"/dev/tcp/127.0.0.1/$p") 2>/dev/null; then APP_PORT=$p; break; fi
  done
fi
IP=$(curl -fsS https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')
echo "== Port $APP_PORT, address http://$IP:$APP_PORT"

# Settings kept next to docker-compose.yml (read by docker compose).
{
  echo "APP_PORT=$APP_PORT"
  echo "APP_URL=http://$IP:$APP_PORT"
  echo "KIRI_API_KEY=${KIRI_API_KEY:-$(grep -s '^KIRI_API_KEY=' .env | cut -d= -f2-)}"
  echo "ANTHROPIC_API_KEY=${ANTHROPIC_API_KEY:-$(grep -s '^ANTHROPIC_API_KEY=' .env | cut -d= -f2-)}"
} > .env.tmp && mv .env.tmp .env

echo "== Building and starting (first time: 10-30 minutes)"
docker compose -p "$PROJECT" up -d ${BUILD_FLAG---build}

if command -v ufw >/dev/null 2>&1 && ufw status | grep -q "Status: active"; then
  ufw allow "$APP_PORT"/tcp >/dev/null && echo "== Firewall: port $APP_PORT opened"
fi

echo "== Waiting for the API"
for i in $(seq 1 90); do
  if curl -fsS "http://127.0.0.1:$APP_PORT/api/v1/categories" >/dev/null 2>&1; then
    echo
    echo "Smart Furniture is running."
    echo "In the app (login screen, globe icon), server:  http://$IP:$APP_PORT"
    echo "Demo accounts (password: password): customer 0500000001, merchant GM3 0500000005"
    exit 0
  fi
  sleep 5
done
echo "The API did not answer yet. Logs: docker compose -p $PROJECT logs --tail 50 app"
exit 1
