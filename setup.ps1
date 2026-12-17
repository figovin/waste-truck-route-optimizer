# One-time setup on Windows (PowerShell). No WSL needed: PHP, Composer, Node.js, uv and Docker Desktop run natively.
# Usage:  powershell -ExecutionPolicy Bypass -File setup.ps1      (or double-click setup.bat)
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
function Need($c, $hint) { if (-not (Get-Command $c -ErrorAction SilentlyContinue)) { throw "'$c' not found. $hint (see INSTALL.md)" } }
function Ok($what) { if ($LASTEXITCODE -ne 0) { throw "$what failed" } }
Need php 'Install PHP 8.3+'; Need composer 'Install Composer'; Need npm 'Install Node.js 22+'; Need uv 'Install uv'; Need docker 'Install Docker Desktop'

Write-Host '== 1/6 MySQL container'
if (-not (Test-Path infra\mysql\.env)) { Copy-Item infra\mysql\.env.example infra\mysql\.env }
docker compose -f infra\mysql\docker-compose.yml up -d --wait; Ok 'docker compose (mysql)'

Write-Host '== 2/6 Python environment (solvers + API)'
uv sync; Ok 'uv sync'

Write-Host '== 3/6 Laravel dependencies'
Push-Location app
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
composer install --no-interaction; Ok 'composer install'
if (-not (Select-String -Path .env -Pattern '^APP_KEY=base64:' -Quiet)) { php artisan key:generate --force; Ok 'key:generate' }

Write-Host '== 4/6 Front-end build'
npm install; Ok 'npm install'
npm run build; Ok 'npm run build'

Write-Host '== 5/6 Database tables and data (SILIKA TPS, Satpel depots, DLH fleet)'
php artisan migrate --seed --force; Ok 'migrate --seed'
Pop-Location

Write-Host '== 6/6 OSRM road graph (one-time, ~900 MB download)'
if (Test-Path data\osrm\jakarta.osrm.mldgr) { Write-Host 'already built, skipped' } else { & .\infra\osrm\prepare.ps1 }

Write-Host ''
Write-Host 'Setup finished. Start the app with start.bat (or: powershell -ExecutionPolicy Bypass -File start.ps1).'
