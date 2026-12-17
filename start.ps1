# Starts everything: MySQL + OSRM containers, Python solver API (8100), Laravel (8000), queue worker and Vite.
# Open http://127.0.0.1:8000 in a browser. Stop with Ctrl+C.
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot 'app')
composer dev
