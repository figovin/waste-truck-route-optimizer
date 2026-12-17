"""Road-network distance/duration matrices from a local OSRM server.

Distances must be road-based (project rule). `haversine` exists only as an
explicit, labelled opt-in for tests or when OSRM is unavailable.
"""

import hashlib
import os
from pathlib import Path

import httpx
import numpy as np

OSRM_URL = os.environ.get("OSRM_URL", "http://127.0.0.1:5000")
CACHE_DIR = Path(__file__).resolve().parents[3] / "data" / "cache"
BLOCK = 100  # sources x destinations per /table request
UNREACHABLE_KM = 1e4  # stand-in when OSRM returns null (disconnected road island)


class OsrmUnavailable(RuntimeError):
    pass


def _key(points: list[tuple[float, float]], source: str) -> str:
    raw = source + ";" + ";".join(f"{la:.6f},{lo:.6f}" for la, lo in points)
    return hashlib.sha1(raw.encode()).hexdigest()[:20]


def haversine_matrices(points: list[tuple[float, float]]) -> tuple[np.ndarray, np.ndarray]:
    """Straight-line km and minutes at a flat 30 km/h. NOT road-based."""
    p = np.radians(np.asarray(points, dtype=float))
    dlat = p[:, None, 0] - p[None, :, 0]
    dlon = p[:, None, 1] - p[None, :, 1]
    a = np.sin(dlat / 2) ** 2 + np.cos(p[:, None, 0]) * np.cos(p[None, :, 0]) * np.sin(dlon / 2) ** 2
    km = 2 * 6371.0088 * np.arcsin(np.sqrt(a))
    return km, km / 30.0 * 60.0


def osrm_matrices(points: list[tuple[float, float]]) -> tuple[np.ndarray, np.ndarray, int]:
    """Return (km, minutes, n_unreachable_pairs) for `points` given as (lat, lon)."""
    n = len(points)
    km = np.zeros((n, n))
    mins = np.zeros((n, n))
    bad = 0
    coords = [f"{lo:.6f},{la:.6f}" for la, lo in points]
    try:
        with httpx.Client(timeout=120) as client:
            for i0 in range(0, n, BLOCK):
                for j0 in range(0, n, BLOCK):
                    src = list(range(i0, min(i0 + BLOCK, n)))
                    dst = list(range(j0, min(j0 + BLOCK, n)))
                    idx = sorted(set(src) | set(dst))
                    pos = {g: k for k, g in enumerate(idx)}
                    url = f"{OSRM_URL}/table/v1/driving/" + ";".join(coords[g] for g in idx)
                    r = client.get(
                        url,
                        params={
                            "sources": ";".join(str(pos[g]) for g in src),
                            "destinations": ";".join(str(pos[g]) for g in dst),
                            "annotations": "distance,duration",
                        },
                    )
                    r.raise_for_status()
                    body = r.json()
                    d = np.array(body["distances"], dtype=float)  # None -> nan
                    t = np.array(body["durations"], dtype=float)
                    bad += int(np.isnan(d).sum())
                    km[np.ix_(src, dst)] = np.nan_to_num(d / 1000.0, nan=UNREACHABLE_KM)
                    mins[np.ix_(src, dst)] = np.nan_to_num(t / 60.0, nan=UNREACHABLE_KM)
    except (httpx.TransportError, httpx.HTTPStatusError) as exc:
        raise OsrmUnavailable(f"OSRM at {OSRM_URL} failed: {exc}") from exc
    return km, mins, bad


def get_matrices(
    points: list[tuple[float, float]], source: str = "osrm"
) -> tuple[np.ndarray, np.ndarray, dict]:
    """Cached matrices plus a small info dict describing where they came from."""
    if source == "haversine":
        km, mins = haversine_matrices(points)
        return km, mins, {"source": "haversine (straight line, not road-based)", "cached": False}
    CACHE_DIR.mkdir(parents=True, exist_ok=True)
    f = CACHE_DIR / f"osrm_{_key(points, source)}.npz"
    if f.exists():
        z = np.load(f)
        return z["km"], z["mins"], {"source": "osrm", "cached": True, "unreachable_pairs": int(z["bad"])}
    km, mins, bad = osrm_matrices(points)
    np.savez_compressed(f, km=km, mins=mins, bad=bad)
    return km, mins, {"source": "osrm", "cached": False, "unreachable_pairs": bad}


def route_geometry(points: list[tuple[float, float]]) -> list[list[float]]:
    """Road polyline (list of [lat, lon]) through `points` in order."""
    if len(points) < 2:
        return [list(p) for p in points]
    coords = ";".join(f"{lo:.6f},{la:.6f}" for la, lo in points)
    try:
        r = httpx.get(
            f"{OSRM_URL}/route/v1/driving/{coords}",
            params={"overview": "full", "geometries": "geojson"},
            timeout=60,
        )
        r.raise_for_status()
    except (httpx.TransportError, httpx.HTTPStatusError) as exc:
        raise OsrmUnavailable(f"OSRM at {OSRM_URL} failed: {exc}") from exc
    return [[lat, lon] for lon, lat in r.json()["routes"][0]["geometry"]["coordinates"]]



def route_geometries(routes: list[list[tuple[float, float]]], overview: str = "simplified") -> list[list[list[float]] | None]:
    """Road polylines for many routes in one go (one OSRM call each, shared connection).

    `simplified` keeps a few dozen points per route, enough to draw thousands of routes at once.
    A route OSRM cannot match comes back as None so the caller can fall back to straight lines.
    """
    out: list[list[list[float]] | None] = []
    try:
        with httpx.Client(timeout=60) as client:
            for points in routes:
                if len(points) < 2:
                    out.append([list(p) for p in points])
                    continue
                coords = ";".join(f"{lo:.6f},{la:.6f}" for la, lo in points)
                r = client.get(f"{OSRM_URL}/route/v1/driving/{coords}",
                               params={"overview": overview, "geometries": "geojson"})
                if r.status_code != 200 or r.json().get("code") != "Ok":
                    out.append(None)
                    continue
                out.append([[round(la, 5), round(lo, 5)] for lo, la in r.json()["routes"][0]["geometry"]["coordinates"]])
    except httpx.TransportError as exc:
        raise OsrmUnavailable(f"OSRM at {OSRM_URL} failed: {exc}") from exc
    return out
