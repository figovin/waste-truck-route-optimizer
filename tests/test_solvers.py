import pytest
from conftest import make_problem

from route_optimizer.instance import build_instance
from route_optimizer.models import SolveOptions
from route_optimizer.solution import to_response, validate
from route_optimizer.solvers import METHODS

# cooling rates for ~300 / ~1500 / ~6000 LNS-SA iterations at the default end_temp_ratio (1e-3)
FAST, MEDIUM, LONG = 0.977, 0.9954, 0.99885


def run(problem, method, **opt):
    inst = build_instance(problem)
    res = METHODS[method](inst, SolveOptions(**opt))
    return inst, res, validate(inst, res.routes)


@pytest.mark.parametrize("method", ["greedy", "lns_sa", "gurobi"])
def test_each_method_is_feasible_and_complete(small, method):
    inst, res, chk = run(small, method, cooling_rate=FAST)
    assert chk["feasible"], chk["violations"]
    assert chk["unserved_nodes"] == []


def test_compatibility_is_respected(small):
    inst, res, _ = run(small, "greedy")
    kota = {t.id: t.kota for t in small.tps}
    veh_kota = {v.id: v.regions[0].value for v in small.vehicles}
    for r in to_response(inst, res)["routes"]:
        assert all(kota[s["tps_id"]] == veh_kota[r["vehicle_id"]] for s in r["stops"])


def test_lns_never_worse_than_greedy_and_mip_never_worse_than_lns():
    p = make_problem(n_tps=9, n_veh=4, seed=3)
    _, _, g = run(p, "greedy")
    _, _, l = run(p, "lns_sa", cooling_rate=MEDIUM, seed=1)
    _, m_res, m = run(p, "gurobi")
    assert g["unserved_nodes"] == [] and l["unserved_nodes"] == []
    assert l["distance_km"] <= g["distance_km"] + 1e-6
    assert m_res.status == "optimal"
    assert m["distance_km"] <= l["distance_km"] + 1e-6


def test_split_demand_serves_tps_larger_than_any_truck():
    p = make_problem(n_tps=6, n_veh=6, seed=2, trips_per_vehicle=2)
    p.tps[0].demand_ton = 12.0  # trucks carry 5 t
    inst, res, chk = run(p, "greedy")
    assert chk["feasible"] and chk["unserved_nodes"] == []
    assert sum(1 for t in inst.node_tps_id if t == p.tps[0].id) == 3


def test_without_split_the_oversized_tps_is_reported_not_silently_dropped():
    p = make_problem(n_tps=6, n_veh=6, seed=2, split_demand=False)
    p.tps[0].demand_ton = 12.0
    inst = build_instance(p)
    assert [e["tps_id"] for e in inst.excluded] == [p.tps[0].id]


def test_no_allowed_vehicle_is_reported():
    p = make_problem(n_tps=6, n_veh=2, seed=2)
    p.vehicles = [v for v in p.vehicles if v.regions[0].value == "A"]
    inst = build_instance(p)
    assert {e["reason"] for e in inst.excluded} == {"No vehicle is allowed to serve this TPS"}


def test_lns_finds_the_right_vehicle_not_just_the_right_order():
    """Regression: LNS once got stuck using 4 t trucks where the optimum needs 5 t ones."""
    p = make_problem(n_tps=8, n_veh=8, seed=5, trips_per_vehicle=2)
    for i, v in enumerate(p.vehicles):  # mix small and big trucks, first ones small
        v.capacity_ton = 4.0 if i < 4 else 5.0
    _, m_res, m = run(p, "gurobi")
    _, _, lns = run(p, "lns_sa", cooling_rate=LONG, seed=1)
    assert m_res.status == "optimal"
    assert lns["distance_km"] <= m["distance_km"] * 1.01


def test_chunks_follow_the_typical_truck_not_the_single_biggest():
    """Regression: one 5 t truck among 4 t trucks must not force 4.5 t chunks nobody else can carry."""
    p = make_problem(n_tps=4, n_veh=8, seed=6, trips_per_vehicle=2)
    for v in p.vehicles:
        v.capacity_ton = 4.0
    p.vehicles[0].capacity_ton = 5.0
    p.tps[0].demand_ton = 9.0
    inst = build_instance(p)
    assert inst.node_demand.max() <= 4.0 + 1e-9
    _, _, chk = run(p, "greedy")
    assert chk["feasible"] and chk["unserved_nodes"] == []


def test_lns_stops_when_the_temperature_reaches_t_end(small):
    import math

    alpha, ratio = 0.99, 1e-2
    inst, res, chk = run(small, "lns_sa", cooling_rate=alpha, end_temp_ratio=ratio)
    assert chk["feasible"] and res.meta["stopped_by"] == "temperature"
    assert res.meta["iterations"] == math.ceil(math.log(ratio) / math.log(alpha))
    assert res.meta["T_final"] <= res.meta["T_end"] * (1 + 1e-9)


def test_stop_request_ends_lns_and_gurobi_early(small):
    from route_optimizer import cancel

    cancel.request("t-stop")
    _, lns, chk = run(small, "lns_sa", cooling_rate=0.999999, run_token="t-stop")
    assert lns.status == "cancelled" and chk["feasible"] and lns.runtime_s < 5  # best-so-far is still a valid solution
    _, mip, _ = run(small, "gurobi", run_token="t-stop")
    assert mip.status == "cancelled" and mip.runtime_s < 5


def test_gurobi_force_builds_an_oversized_model():
    from route_optimizer.solvers import gurobi_mip

    p = make_problem(n_tps=6, n_veh=2)
    old = gurobi_mip.MAX_VARIABLES
    gurobi_mip.MAX_VARIABLES = 10
    try:
        _, refused, _ = run(p, "gurobi")
        _, forced, chk = run(p, "gurobi", force=True)
    finally:
        gurobi_mip.MAX_VARIABLES = old
    assert refused.status == "too_large"
    assert forced.status == "optimal" and chk["feasible"] and forced.meta["forced"] is True
