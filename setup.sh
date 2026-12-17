#!/usr/bin/env bash
# One-time setup on Linux / macOS (bash). Needs PHP 8.3+, Composer, Node.js 22+, uv and Docker.
set -euo pipefail
cd "$(dirname "$0")"
for c in php composer npm uv docker; do command -v $c >/dev/null || { echo "'$c' not found, see INSTALL.md"; exit 1; }; done

echo '== 1/6 MySQL container'
[ -f infra/mysql/.env ] || cp infra/mysql/.env.example infra/mysql/.env
docker compose -f infra/mysql/docker-compose.yml up -d --wait

echo '== 2/6 Python environment (solvers + API)'
uv sync

echo '== 3/6 Laravel dependencies'
cd app
[ -f .env ] || cp .env.example .env
composer install --no-interaction
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

echo '== 4/6 Front-end build'
npm install
npm run build

echo '== 5/6 Database tables and data (SILIKA TPS, Satpel depots, DLH fleet)'
php artisan migrate --seed --force
cd ..

echo '== 6/6 OSRM road graph (one-time, ~900 MB download)'
if [ -f data/osrm/jakarta.osrm.mldgr ]; then echo 'already built, skipped'; else ./infra/osrm/prepare.sh; fi

echo
echo 'Setup finished. Start the app with ./start.sh'
