#!/bin/bash
# HazFat ERP - Linux installer. Run from the "docker" folder: sudo ./install-linux.sh
set -e
cd "$(dirname "$0")"

if ! docker version >/dev/null 2>&1; then
  echo "Docker is not installed or not running. Install Docker Engine first: https://docs.docker.com/engine/install/" >&2
  exit 1
fi

LAN_IP=$(hostname -I 2>/dev/null | awk '{print $1}')
LAN_IP=${LAN_IP:-localhost}

if [ ! -f .env ]; then
  APP_KEY="base64:$(openssl rand -base64 32)"
  sed -e "s|^APP_KEY=.*|APP_KEY=${APP_KEY}|" \
      -e "s|^APP_URL=.*|APP_URL=http://${LAN_IP}|" \
      -e "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=$(openssl rand -hex 16)|" \
      -e "s|^HAZFAT_DB_PASSWORD=.*|HAZFAT_DB_PASSWORD=$(openssl rand -hex 16)|" \
      .env.example > .env
  chmod 600 .env
  echo "Created docker/.env with random passwords. Keep a copy of it in a safe place."
fi

mkdir -p backups import
docker compose up -d --build

PORT=$(grep '^HAZFAT_PORT=' .env | cut -d= -f2)
PORT=${PORT:-80}
echo
echo "HazFat ERP is running: http://${LAN_IP}$([ "$PORT" != "80" ] && echo ":$PORT")"
echo "Daily backups folder:  $(pwd)/backups"
echo "Reference-system import: copy .mdf files to $(pwd)/import"
echo
echo "First run: open the address above to create the system administrator and the first company."
echo "Demo company for training: Settings > Companies > 'Create demo company', or run:"
echo "  docker compose exec -u www-data app php artisan hazfat:demo"
