#!/usr/bin/env bash
# One-time build of a small OSRM routing graph covering Jakarta + Bantargebang.
# Downloads the Java OSM extract (~900 MB, kept in data/raw/), crops it to BBOX,
# then runs osrm-extract/partition/customize (MLD) on the crop only.
set -euo pipefail
cd "$(dirname "$0")/../.."

# minlon,minlat,maxlon,maxlat — Jakarta mainland + TPST Bantargebang (Bekasi) + margin
BBOX="${BBOX:-106.65,-6.45,107.10,-6.05}"
OSRM_IMAGE="${OSRM_IMAGE:-ghcr.io/project-osrm/osrm-backend:latest}"
PBF=data/raw/java-latest.osm.pbf

mkdir -p data/raw data/osrm
[ -f "$PBF" ] || curl -L --fail -C - -o "$PBF" \
  https://download.geofabrik.de/asia/indonesia/java-latest.osm.pbf

docker build -q -t route-osmium -f infra/osrm/Dockerfile.osmium infra/osrm
docker run --rm -v "$PWD/data:/data" route-osmium extract \
  -b "$BBOX" --strategy=complete_ways --overwrite \
  -o /data/osrm/jakarta.osm.pbf /data/raw/java-latest.osm.pbf

run_osrm() { docker run --rm -v "$PWD/data/osrm:/data" "$OSRM_IMAGE" "$@"; }
run_osrm osrm-extract -p /opt/car.lua /data/jakarta.osm.pbf
run_osrm osrm-partition /data/jakarta.osrm
run_osrm osrm-customize /data/jakarta.osrm
echo "OSRM graph ready in data/osrm/. Start it with: docker compose -f infra/osrm/docker-compose.yml up -d"
