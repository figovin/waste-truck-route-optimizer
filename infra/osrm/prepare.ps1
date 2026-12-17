# Windows (PowerShell) version of prepare.sh: one-time build of the OSRM road graph for Jakarta + Bantargebang.
# Downloads the Java OSM extract (~900 MB) into data\raw, crops it, then runs osrm-extract/partition/customize in Docker.
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..\..')
$root = (Get-Location).Path
$bbox = if ($env:BBOX) { $env:BBOX } else { '106.65,-6.45,107.10,-6.05' }
$image = if ($env:OSRM_IMAGE) { $env:OSRM_IMAGE } else { 'ghcr.io/project-osrm/osrm-backend:latest' }
$pbf = 'data\raw\java-latest.osm.pbf'
New-Item -ItemType Directory -Force -Path data\raw, data\osrm | Out-Null
if (-not (Test-Path $pbf)) {
    Write-Host 'Downloading the Java OSM extract (~900 MB)...'
    curl.exe -L --fail -C - -o $pbf https://download.geofabrik.de/asia/indonesia/java-latest.osm.pbf
    if ($LASTEXITCODE -ne 0) { throw 'Download failed' }
}
function Run([string[]]$cmd) { & docker @cmd; if ($LASTEXITCODE -ne 0) { throw "docker $($cmd -join ' ') failed" } }
Run @('build', '-q', '-t', 'route-osmium', '-f', 'infra/osrm/Dockerfile.osmium', 'infra/osrm')
Run @('run', '--rm', '-v', "${root}\data:/data", 'route-osmium', 'extract', '-b', $bbox, '--strategy=complete_ways', '--overwrite',
      '-o', '/data/osrm/jakarta.osm.pbf', '/data/raw/java-latest.osm.pbf')
foreach ($step in @(@('osrm-extract', '-p', '/opt/car.lua', '/data/jakarta.osm.pbf'), @('osrm-partition', '/data/jakarta.osrm'),
                    @('osrm-customize', '/data/jakarta.osrm'))) {
    Run (@('run', '--rm', '-v', "${root}\data\osrm:/data", $image) + $step)
}
Write-Host 'OSRM graph ready in data\osrm.'
