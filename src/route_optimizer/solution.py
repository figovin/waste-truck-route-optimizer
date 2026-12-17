"""Solution container, independent feasibility validator, and API serialization.

Solvers never report their own objective: everything is recomputed here from the
routes, so the three methods are compared on the same yardstick.
"""

from dataclasses import dataclass, field

import numpy as np

from .instance import Instance


@dataclass
class Route:
    trip: int  # index into Instance.trips
    nodes: list[int]
    endpoint: int  # location index of the end point


@dataclass
class Result:
    method: str
    status: str  # solver-specific: optimal | feasible | cancelled | infeasible | too_large | ...
    routes: list[Route]
    runtime_s: float
    meta: dict = field(default_factory=dict)
    trace: list[list[float]] = field(default_factory=list)  # [seconds, best objective]


def validate(inst: Instance, routes: list[Route]) -> dict:
    """Recompute distance and check every constraint of the model."""
    violations: list[str] = []
    seen = np.zeros(inst.n, bool)
    used_trips: set[int] = set()
    total_km = 0.0
    for r in routes:
        trip = inst.trips[r.trip]
        tag = f"{trip.code}#{trip.trip_no}"
        if r.trip in used_trips:
            violations.append(f"{tag}: trip used by more than one route")
        used_trips.add(r.trip)
        if not r.nodes:
            violations.append(f"{tag}: empty route")
            continue
        for i in r.nodes:
            if seen[i]:
                violations.append(f"{tag}: node {i} served more than once")
            seen[i] = True
            if not trip.allowed[i]:
                violations.append(f"{tag}: TPS {inst.node_tps_id[i]} not allowed (a_ik=0)")
        load = float(inst.node_demand[r.nodes].sum())
        if load > trip.cap + 1e-6:
            violations.append(f"{tag}: load {load:.2f} > capacity {trip.cap:g}")
        if r.endpoint not in set(trip.endpoints.tolist()):
            violations.append(f"{tag}: end point not allowed (b_fk=0)")
        km, _, _ = inst.route_metrics(trip, r.nodes, r.endpoint)
        total_km += km
    return {
        "feasible": not violations,
        "violations": violations,
        "distance_km": total_km,
        "unserved_nodes": np.flatnonzero(~seen).tolist(),
    }


def to_response(inst: Instance, res: Result) -> dict:
    p = inst.problem
    tps = {t.id: t for t in p.tps}
    depots = {d.id: d for d in p.depots}
    endpoints = {e.id: e for e in p.endpoints}
    loc_to_ep = {inst.endpoint_loc[e]: e for e in inst.endpoint_loc}
    veh_depot = {v.id: v.depot_id for v in p.vehicles}
    check = validate(inst, res.routes)

    routes = []
    for r in res.routes:
        trip = inst.trips[r.trip]
        km, mins, _ = inst.route_metrics(trip, r.nodes, r.endpoint)
        d = depots[veh_depot[trip.vehicle_id]]
        ep = endpoints[loc_to_ep[r.endpoint]]
        load = float(inst.node_demand[r.nodes].sum())
        routes.append({
            "vehicle_id": trip.vehicle_id, "vehicle_code": trip.code, "trip_no": trip.trip_no,
            "depot": {"id": d.id, "name": d.name, "lat": d.lat, "lon": d.lon},
            "endpoint": {"id": ep.id, "name": ep.name, "lat": ep.lat, "lon": ep.lon},
            "distance_km": round(km, 3), "duration_min": round(mins, 1),
            "load_ton": round(load, 3), "capacity_ton": trip.cap,
            "stops": [{
                "tps_id": inst.node_tps_id[i], "name": tps[inst.node_tps_id[i]].name,
                "lat": tps[inst.node_tps_id[i]].lat, "lon": tps[inst.node_tps_id[i]].lon,
                "demand_ton": round(float(inst.node_demand[i]), 3), "chunk": list(inst.node_chunk[i]),
            } for i in r.nodes],
        })

    unserved: dict[int, dict] = {}
    for i in check["unserved_nodes"]:
        t = tps[inst.node_tps_id[i]]
        u = unserved.setdefault(t.id, {"tps_id": t.id, "name": t.name, "demand_ton": 0.0,
                                       "reason": "Allowed fleet capacity/trips used up"})
        u["demand_ton"] = round(u["demand_ton"] + float(inst.node_demand[i]), 3)
    unserved_list = list(unserved.values()) + inst.excluded

    served = sum(r["load_ton"] for r in routes)
    unserved_ton = sum(u["demand_ton"] for u in unserved_list)
    util = [r["load_ton"] / r["capacity_ton"] for r in routes]
    return {
        "method": res.method,
        "status": res.status,
        "distance_total": round(check["distance_km"], 3),
        "runtime_seconds": round(res.runtime_s, 3),
        "routes": routes,
        "unserved": unserved_list,
        "summary": {
            "routes": len(routes),
            "vehicles_used": len({r["vehicle_id"] for r in routes}),
            "served_ton": round(served, 3),
            "unserved_ton": round(unserved_ton, 3),
            "avg_utilization": round(float(np.mean(util)), 4) if util else 0.0,
            "feasible": check["feasible"],
            "violations": check["violations"][:20],
            "complete": not unserved_list,
        },
        "meta": {**res.meta, "matrix": inst.matrix_info, "nodes": inst.n, "trips_available": len(inst.trips),
                 "idle_vehicles": inst.idle_vehicles, "invalid_vehicles": inst.invalid_vehicles,
                 "skipped_zero_demand": len(inst.skipped_zero)},
        "trace": res.trace,
    }

