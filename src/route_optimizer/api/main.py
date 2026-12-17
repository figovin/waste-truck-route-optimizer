
from typing import Literal

import httpx
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

from .. import cancel
from ..data import distance
from ..instance import build_instance
from ..models import Problem, SolveRequest
from ..solution import Result, to_response
from ..solvers import METHODS

app = FastAPI(title="Route Optimizer API")


class GeometryRequest(BaseModel):
    points: list[tuple[float, float]]  # (lat, lon) in visiting order


class GeometryBatchRequest(BaseModel):
    routes: list[list[tuple[float, float]]] = Field(max_length=500)
    overview: Literal["simplified", "full"] = "simplified"


@app.get("/health")
def health() -> dict:
    try:
        httpx.get(f"{distance.OSRM_URL}/nearest/v1/driving/106.83,-6.2", timeout=3).raise_for_status()
        osrm = True
    except httpx.HTTPError:
        osrm = False
    from ..solvers.gurobi_mip import LICENSE_PATH

    return {"status": "ok", "osrm": osrm, "gurobi_license_file": LICENSE_PATH.exists(),
            "methods": list(METHODS)}


@app.post("/solve/{method}")
def solve(method: str, request: SolveRequest) -> dict:
    """Run one method on a profile-resolved problem. Blocking; Laravel calls it from a queue job."""
    if method not in METHODS:
        raise HTTPException(404, f"Unknown method '{method}'. Use one of {list(METHODS)}")
    try:
        inst = build_instance(request.problem)
        result: Result = METHODS[method](inst, request.options)
    except distance.OsrmUnavailable as exc:
        raise HTTPException(503, str(exc)) from exc
    except ImportError as exc:  # gurobipy missing
        raise HTTPException(500, f"Solver dependency missing: {exc}") from exc
    except Exception as exc:  # gurobipy.GurobiError etc.
        if type(exc).__name__ == "GurobiError":
            raise HTTPException(500, f"Gurobi error: {exc}") from exc
        raise
    return to_response(inst, result)


@app.post("/cancel/{token}")
def cancel_run(token: str) -> dict:
    """Ask a running (or not yet started) solve with options.run_token == token to stop."""
    cancel.request(token)
    return {"ok": True, "token": token}


@app.post("/feasibility")
def feasibility(problem: Problem) -> dict:
    """Quick capacity-vs-demand check per kota administrasi (no OSRM needed)."""
    p = problem.model_copy(deep=True)
    p.settings.distance_source = "haversine"  # matrices are irrelevant here
    inst = build_instance(p)
    tps = {t.id: t for t in p.tps}
    rows: dict[str, dict] = {}
    for t in p.tps:
        r = rows.setdefault(t.kota or "-", {"kota": t.kota or "-", "tps": 0, "demand_ton": 0.0,
                                            "nodes": 0, "capacity_ton": 0.0, "excluded_ton": 0.0})
        r["tps"] += 1
        r["demand_ton"] += t.demand_ton
    node_kota = [tps[i].kota or "-" for i in inst.node_tps_id]
    for kota, r in rows.items():
        idx = [i for i, k in enumerate(node_kota) if k == kota]
        r["nodes"] = len(idx)
        r["capacity_ton"] = sum(tr.cap for tr in inst.trips if idx and tr.allowed[idx].any())
    for e in inst.excluded:
        rows[tps[e["tps_id"]].kota or "-"]["excluded_ton"] += e["demand_ton"]
    for r in rows.values():
        r["ratio"] = round(r["capacity_ton"] / r["demand_ton"], 3) if r["demand_ton"] else None
        r["demand_ton"], r["excluded_ton"] = round(r["demand_ton"], 2), round(r["excluded_ton"], 2)
        r["capacity_ton"] = round(r["capacity_ton"], 2)
    total_d = sum(t.demand_ton for t in p.tps)
    return {
        "per_kota": sorted(rows.values(), key=lambda r: r["kota"]),
        "total": {
            "tps": len(p.tps), "demand_ton": round(total_d, 2), "nodes": inst.n,
            "trips_available": len(inst.trips), "vehicles": len(p.vehicles),
            "invalid_vehicles": inst.invalid_vehicles, "zero_demand_tps": len(inst.skipped_zero),
            "excluded": inst.excluded,
        },
    }


@app.post("/geometry")
def geometry(request: GeometryRequest) -> dict:
    try:
        return {"path": distance.route_geometry(request.points)}
    except distance.OsrmUnavailable as exc:
        raise HTTPException(503, str(exc)) from exc


@app.post("/geometry/batch")
def geometry_batch(request: GeometryBatchRequest) -> dict:
    try:
        return {"paths": distance.route_geometries(request.routes, request.overview)}
    except distance.OsrmUnavailable as exc:
        raise HTTPException(503, str(exc)) from exc
