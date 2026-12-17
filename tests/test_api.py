from conftest import make_problem
from fastapi.testclient import TestClient

from route_optimizer.api.main import app

client = TestClient(app)


def test_solve_all_methods_via_api():
    body = {"problem": make_problem(n_tps=8, n_veh=4).model_dump(), "options": {"cooling_rate": 0.97}}
    out = {}
    for m in ("greedy", "lns_sa", "gurobi"):
        r = client.post(f"/solve/{m}", json=body)
        assert r.status_code == 200, r.text
        out[m] = r.json()
        assert out[m]["summary"]["feasible"] and out[m]["summary"]["complete"]
    assert out["gurobi"]["distance_total"] <= out["lns_sa"]["distance_total"] + 1e-6 <= out["greedy"]["distance_total"] + 1e-6


def test_unknown_method_404():
    assert client.post("/solve/nope", json={"problem": make_problem().model_dump()}).status_code == 404


def test_feasibility_flags_shortfall():
    p = make_problem(n_tps=12, n_veh=2, trips_per_vehicle=1)
    r = client.post("/feasibility", json=p.model_dump()).json()
    assert r["total"]["tps"] == 12
    assert any(row["ratio"] is not None and row["ratio"] < 1 for row in r["per_kota"])


def test_geometry_batch_rejects_oversized_requests():
    r = client.post("/geometry/batch", json={"routes": [[[-6.2, 106.8], [-6.21, 106.81]]] * 501})
    assert r.status_code == 422


def test_gurobi_refuses_oversized_model_before_building():
    from route_optimizer.instance import build_instance
    from route_optimizer.models import SolveOptions
    from route_optimizer.solvers import gurobi_mip

    inst = build_instance(make_problem(n_tps=12, n_veh=4))
    old = gurobi_mip.MAX_VARIABLES
    gurobi_mip.MAX_VARIABLES = 10
    try:
        res = gurobi_mip.solve(inst, SolveOptions())
    finally:
        gurobi_mip.MAX_VARIABLES = old
    assert res.status == "too_large" and res.routes == []
    assert res.meta["variables_estimated"] > 10
    assert res.runtime_s < 1


def test_cancel_endpoint_stops_a_solve_by_token():
    assert client.post("/cancel/api-tok").json() == {"ok": True, "token": "api-tok"}
    body = {"problem": make_problem(n_tps=8, n_veh=4).model_dump(), "options": {"cooling_rate": 0.999999, "run_token": "api-tok"}}
    r = client.post("/solve/lns_sa", json=body)
    assert r.status_code == 200 and r.json()["status"] == "cancelled" and r.json()["runtime_seconds"] < 5
