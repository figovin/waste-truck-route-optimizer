"""Turn a profile-resolved `Problem` into the arrays every solver consumes.

This is the single bridge between the UI/config and the math model, so MIP, NN and
LNS-SA are guaranteed to see identical constraints (a_ik, b_fk, capacities, trips).

Modeling extensions beyond the base thesis model, all controlled by `Settings`:
  * trips_per_vehicle: a vehicle may do several depot -> TPS.. -> end point -> depot
    trips; each trip is treated as its own "virtual vehicle".
  * split_demand: a TPS whose daily volume exceeds `split_chunk_ton` (or every allowed
    vehicle's capacity) is split into equal chunks (nodes at the same location) so it can
    be served by several trips. Without it such a TPS is reported as unserveable.
"""

import math
from dataclasses import dataclass, field

import numpy as np

from .data.distance import get_matrices
from .models import Problem

EPS = 1e-9


@dataclass
class Trip:
    vehicle_id: int
    code: str
    trip_no: int
    cap: float
    depot_loc: int
    allowed: np.ndarray  # bool[n_nodes]
    endpoints: np.ndarray  # int location indices (b_fk)
    endpoint_ids: list[int]
    sig: int  # allowlist signature id, shared by equivalent vehicles


@dataclass
class Instance:
    problem: Problem
    D: np.ndarray  # km, over `points`
    T: np.ndarray  # minutes
    points: list[tuple[float, float]]
    matrix_info: dict
    node_loc: np.ndarray
    node_tps_id: list[int]
    node_demand: np.ndarray
    node_chunk: list[tuple[int, int]]  # (chunk number, chunks total)
    trips: list[Trip]
    depot_loc: dict[int, int]
    endpoint_loc: dict[int, int]
    excluded: list[dict] = field(default_factory=list)  # TPS that cannot be routed at all
    skipped_zero: list[dict] = field(default_factory=list)
    idle_vehicles: int = 0
    invalid_vehicles: list[dict] = field(default_factory=list)

    @property
    def n(self) -> int:
        return len(self.node_loc)

    def best_endpoint(self, trip: Trip, last_loc: int) -> int:
        """Allowed end point minimizing last -> f -> depot distance (location index)."""
        f = trip.endpoints
        return int(f[np.argmin(self.D[last_loc, f] + self.D[f, trip.depot_loc])])

    def route_metrics(
        self, trip: Trip, nodes: list[int], endpoint: int | None = None
    ) -> tuple[float, float, int]:
        """(km, minutes, endpoint_loc) of depot -> nodes -> end point -> depot."""
        if not nodes:
            return 0.0, 0.0, -1
        o = trip.depot_loc
        locs = self.node_loc[nodes]
        f = endpoint if endpoint is not None else self.best_endpoint(trip, int(locs[-1]))
        seq = np.concatenate(([o], locs, [f, o]))
        km = float(self.D[seq[:-1], seq[1:]].sum())
        mins = float(self.T[seq[:-1], seq[1:]].sum())
        return km, mins, f


def build_instance(problem: Problem) -> Instance:
    s = problem.settings
    depots = {d.id: d for d in problem.depots}
    endpoints = {e.id: e for e in problem.endpoints}

    # --- vehicles that can be used at all
    vehicles, invalid = [], []
    for v in problem.vehicles:
        eps = [e for e in v.endpoint_ids if e in endpoints]
        if v.depot_id not in depots:
            invalid.append({"vehicle": v.code, "reason": "Depot not found"})
        elif not eps:
            invalid.append({"vehicle": v.code, "reason": "No allowed end point"})
        elif v.capacity_ton <= 0:
            invalid.append({"vehicle": v.code, "reason": "Capacity is not positive"})
        else:
            vehicles.append((v, eps))

    # --- TPS with demand
    tps_list, skipped = [], []
    for t in problem.tps:
        if t.demand_ton > 0:
            tps_list.append(t)
        else:
            skipped.append({"tps_id": t.id, "name": t.name, "reason": "Waste is 0 t"})
    m = len(tps_list)

    # --- allowlist signatures -> boolean mask over tps_list (a_ik)
    by_kota: dict[str, np.ndarray] = {}
    by_kec: dict[str, np.ndarray] = {}
    for i, t in enumerate(tps_list):
        by_kota.setdefault(t.kota, np.zeros(m, bool))[i] = True
        by_kec.setdefault(t.kecamatan, np.zeros(m, bool))[i] = True
    tps_pos = {t.id: i for i, t in enumerate(tps_list)}

    sig_ids: dict[tuple, int] = {}
    sig_mask: list[np.ndarray] = []
    sig_cap: list[float] = []
    veh_sig: list[int] = []
    for v, _ in vehicles:
        key = (
            frozenset((r.level, r.value if r.level != "provinsi" else "") for r in v.regions),
            frozenset(v.tps_ids),
        )
        if key not in sig_ids:
            mask = np.zeros(m, bool)
            for lvl, val in key[0]:
                if lvl == "provinsi":
                    mask[:] = True
                elif lvl == "kota" and val in by_kota:
                    mask |= by_kota[val]
                elif lvl == "kecamatan" and val in by_kec:
                    mask |= by_kec[val]
            for tid in key[1]:
                if tid in tps_pos:
                    mask[tps_pos[tid]] = True
            sig_ids[key] = len(sig_mask)
            sig_mask.append(mask)
            sig_cap.append(0.0)
        sid = sig_ids[key]
        sig_cap[sid] = max(sig_cap[sid], v.capacity_ton)
        veh_sig.append(sid)

    # largest capacity that may serve each TPS
    cmax = np.zeros(m)
    for mask, cap in zip(sig_mask, sig_cap, strict=True):
        cmax = np.where(mask, np.maximum(cmax, cap), cmax)

    # weighted median capacity of the vehicles allowed for each TPS: a chunk should be carryable
    # by at least half of them, otherwise a handful of big trucks become the bottleneck
    caps_sorted = sorted({v.capacity_ton for v, _ in vehicles})
    cnt = np.zeros((m, len(caps_sorted)))
    sig_counts = np.zeros((len(sig_mask), len(caps_sorted)))
    for (v, _), sid in zip(vehicles, veh_sig, strict=True):
        sig_counts[sid, caps_sorted.index(v.capacity_ton)] += 1
    for sid, mask in enumerate(sig_mask):
        cnt += mask[:, None] * sig_counts[sid][None, :]
    cum = cnt.cumsum(axis=1)
    med_cap = (np.asarray(caps_sorted)[(cum >= 0.5 * cum[:, -1:]).argmax(axis=1)]
               if len(caps_sorted) else np.zeros(m))

    # --- nodes (TPS or TPS chunks)
    node_tps_idx, node_demand, node_chunk, excluded = [], [], [], []
    for i, t in enumerate(tps_list):
        # a chunk must be carried by a reasonably common truck, not just the biggest one
        limit = cmax[i]
        if s.split_demand:
            limit = min(cmax[i], s.split_chunk_ton, med_cap[i] if s.split_auto else np.inf)
        if cmax[i] <= 0:
            excluded.append({"tps_id": t.id, "name": t.name, "demand_ton": t.demand_ton,
                             "reason": "No vehicle is allowed to serve this TPS"})
        elif t.demand_ton <= limit + EPS:
            node_tps_idx.append(i); node_demand.append(t.demand_ton); node_chunk.append((1, 1))
        elif s.split_demand:
            k = math.ceil(t.demand_ton / limit - EPS)
            for c in range(k):
                node_tps_idx.append(i); node_demand.append(t.demand_ton / k); node_chunk.append((c + 1, k))
        else:
            excluded.append({"tps_id": t.id, "name": t.name, "demand_ton": t.demand_ton,
                             "reason": f"Waste exceeds the largest allowed vehicle capacity ({cmax[i]:g} t)"})
    node_tps_idx = np.asarray(node_tps_idx, dtype=int)

    # --- locations (deduplicated) and matrices
    pts: list[tuple[float, float]] = []
    pos: dict[tuple[float, float], int] = {}

    def loc(lat: float, lon: float) -> int:
        k = (round(lat, 6), round(lon, 6))
        if k not in pos:
            pos[k] = len(pts)
            pts.append(k)
        return pos[k]

    depot_loc = {d.id: loc(d.lat, d.lon) for d in problem.depots}
    endpoint_loc = {e.id: loc(e.lat, e.lon) for e in problem.endpoints}
    tps_loc = np.array([loc(t.lat, t.lon) for t in tps_list], dtype=int)
    node_loc = tps_loc[node_tps_idx] if len(node_tps_idx) else np.zeros(0, dtype=int)
    D, T, info = get_matrices(pts, s.distance_source)

    # --- trips (virtual vehicles), round-robin so trip 1 of every vehicle comes first
    trips, idle = [], 0
    sig_node_mask = [mk[node_tps_idx] for mk in sig_mask]
    for trip_no in range(1, s.trips_per_vehicle + 1):
        for (v, eps), sid in zip(vehicles, veh_sig, strict=True):
            allowed = sig_node_mask[sid]
            if not allowed.any():
                idle += 1 if trip_no == 1 else 0
                continue
            trips.append(Trip(
                vehicle_id=v.id, code=v.code, trip_no=trip_no, cap=v.capacity_ton,
                depot_loc=depot_loc[v.depot_id], allowed=allowed,
                endpoints=np.array([endpoint_loc[e] for e in eps], dtype=int),
                endpoint_ids=list(eps), sig=sid,
            ))

    return Instance(
        problem=problem, D=D, T=T, points=pts, matrix_info=info, node_loc=node_loc,
        node_tps_id=[tps_list[i].id for i in node_tps_idx], node_demand=np.asarray(node_demand, float),
        node_chunk=node_chunk, trips=trips, depot_loc=depot_loc, endpoint_loc=endpoint_loc,
        excluded=excluded, skipped_zero=skipped, idle_vehicles=idle, invalid_vehicles=invalid,
    )
