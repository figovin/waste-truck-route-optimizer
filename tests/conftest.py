import random

import pytest

from route_optimizer.models import (
    Depot,
    EndPoint,
    Problem,
    RegionRule,
    Settings,
    Tps,
    Vehicle,
)


def make_problem(n_tps=12, n_veh=4, seed=1, **settings) -> Problem:
    settings.setdefault("trips_per_vehicle", 2)  # roomy enough that greedy packs everything
    rng = random.Random(seed)
    kotas = ["A", "B"]
    tps = [
        Tps(id=i + 1, name=f"TPS {i + 1}", lat=-6.20 + rng.uniform(-0.05, 0.05),
            lon=106.83 + rng.uniform(-0.05, 0.05), demand_ton=round(rng.uniform(0.5, 3.0), 1),
            kota=kotas[i % 2], kecamatan=f"K{i % 4}")
        for i in range(n_tps)
    ]
    depots = [Depot(id=1, name="Satpel A", lat=-6.19, lon=106.82, kota="A"),
              Depot(id=2, name="Satpel B", lat=-6.22, lon=106.85, kota="B")]
    endpoints = [EndPoint(id=1, name="Bantargebang", lat=-6.3448, lon=106.9925),
                 EndPoint(id=2, name="Rorotan", lat=-6.1408, lon=106.9484)]
    vehicles = [
        Vehicle(id=v + 1, code=f"V{v + 1}", capacity_ton=5.0, depot_id=1 + v % 2,
                regions=[RegionRule(level="kota", value=kotas[v % 2])], endpoint_ids=[1, 2])
        for v in range(n_veh)
    ]
    return Problem(depots=depots, endpoints=endpoints, tps=tps, vehicles=vehicles,
                   settings=Settings(distance_source="haversine", **settings))


@pytest.fixture
def small():
    return make_problem()
