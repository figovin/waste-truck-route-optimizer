"""Model MILP (skripsi subbab 2.4) yang diselesaikan pakai Gurobi.

Model aliran kendaraan tiga indeks, indeksnya "armada-rit" k (satu armada dengan 3 rit jadi
3 anggota k). Nomor persamaan di bawah ini sama dengan nomor di subbab 2.4:

  persamaan 1      min Z = sum_k sum_(p,q) c_pq * x_pqk   <-- fungsi tujuan, cari "PERSAMAAN 1"
  persamaan 2      tiap simpul dilayani tepat sekali
  persamaan 3, 4   derajat keluar = z_ik, derajat masuk = z_ik
  persamaan 5      armada-rit yang dipakai keluar depot sekali
  persamaan 6      masuk ke tepat satu titik akhir
  persamaan 7      pulang ke depot dari titik akhir yang sama
  persamaan 8      kapasitas berat, dikaitkan ke y_k
  persamaan 9, 10  eliminasi subtour MTZ dan batas nomor urutnya
  persamaan 11     pemutus simetri antar armada yang identik
  persamaan 12     domain variabel

Susunan kode mengikuti subbab 2.4: blok HIMPUNAN DAN PARAMETER, VARIABEL KEPUTUSAN, FUNGSI
TUJUAN, lalu KENDALA dengan satu m.addConstrs per persamaan (nama kendala "eq2_...", "eq3_...").
Bedanya dengan model CVRP biasa (x[i, j, k] untuk semua i, j, k): busur di sini hanya dibuat
untuk pasangan yang diizinkan (kamus `c`, kuncinya = himpunan busur A_k), karena model penuh
seluruh Jakarta akan berisi miliaran variabel. Penjumlahan per simpul memakai x.sum(i, "*", k).

Izin armada a_ik dan izin titik akhir b_fk tidak jadi baris kendala, tapi ditegakkan dengan
cara tidak membuat variabelnya sama sekali untuk pasangan yang tidak diizinkan. Cara yang
sama dipakai untuk menghapus busur TPS -> depot dan busur titik akhir -> TPS, jadi setiap
rute otomatis berbentuk depot -> TPS... -> titik akhir -> depot.

Tidak ada kendala waktu, waktu bongkar muat, maupun jendela waktu (keputusan 2026-11-07).
Model ini cuma jarak + kapasitas + kompatibilitas. inst.T tetap dihitung dan dilaporkan per
rute sebagai duration_min, tapi tidak pernah membatasi apa pun.

Persamaan 2 memakai tanda sama dengan, jadi instance yang armadanya tidak cukup bakal
dinyatakan "infeasible" tanpa rute sama sekali, beda dari dua metode heuristik yang tetap
mengembalikan solusi parsial. Jadi jarak cuma boleh dibandingkan antar solusi yang melayani
semua TPS.

Jalan sendiri (tidak dihangatkan dari hasil heuristik) dan tanpa batas waktu: jalan sampai
optimal, atau sampai gap-nya masuk options.mip_gap. options.force melewati penjaga ukuran
model. Permintaan stop (POST /cancel/{token}) menghentikan run: kalau masih membangun model ->
"cancelled" tanpa solusi, kalau sudah optimasi -> "cancelled" dengan solusi terbaik sementara
beserta gap-nya. Tidak pernah digantikan solver lain.
"""

import os
import time
from pathlib import Path

import numpy as np

from .. import cancel
from ..instance import Instance
from ..models import SolveOptions
from ..solution import Result, Route

LICENSE_PATH = Path(__file__).resolve().parents[3] / "infra" / "gurobi" / "gurobi.lic"
# Building the model in Python is O(sum_k |C_k|^2) and is NOT covered by Gurobi's TimeLimit,
# so oversized instances are refused before anything is built.
MAX_VARIABLES = 2_000_000
NODEFILE_GB = float(os.environ.get("GUROBI_NODEFILE_GB", "0.5"))
SOFT_MEM_GB = float(os.environ.get("GUROBI_SOFT_MEM_GB", "3.0"))
NODEFILE_DIR = Path(os.environ.get("GUROBI_NODEFILE_DIR", "/tmp/gurobi_nodes"))
THREADS = int(os.environ.get("GUROBI_THREADS", "4"))
PRESOLVE = int(os.environ.get("GUROBI_PRESOLVE", "0"))
ROOT_METHOD = int(os.environ.get("GUROBI_ROOT_METHOD", "1"))  # 1 = dual simplex


def estimate_size(trips: list) -> int:
    """Binary arc variables + assignment/order variables the model would create."""
    total = 0
    for _, t in trips:
        c, f = int(t.allowed.sum()), len(t.endpoints)
        total += 1 + c * (c - 1) + c * (3 + f) + f
    return total


def solve(inst: Instance, options: SolveOptions | None = None) -> Result:
    opt = options or SolveOptions()
    if LICENSE_PATH.exists():
        os.environ.setdefault("GRB_LICENSE_FILE", str(LICENSE_PATH))
    import gurobipy as gp
    from gurobipy import GRB

    t0 = time.perf_counter()
    n, D, loc, dem = inst.n, inst.D, inst.node_loc, inst.node_demand
    # Interchangeable virtual vehicles (same allowlist, capacity, depot, end points): a route
    # needs >= 1 node, so a group never needs more members than it has reachable nodes.
    # Dropping the rest is lossless and removes most of the symmetry.
    seen: dict[tuple, int] = {}
    trips: list[tuple[int, object]] = []
    for k, t in enumerate(inst.trips):
        key = (t.sig, t.cap, t.depot_loc, tuple(t.endpoints.tolist()))
        if seen.get(key, 0) < int(t.allowed.sum()):
            seen[key] = seen.get(key, 0) + 1
            trips.append((k, t))
    groups: dict[tuple, list[int]] = {}
    for k, t in trips:
        groups.setdefault((t.sig, t.cap, t.depot_loc, tuple(t.endpoints.tolist())), []).append(k)
    if n == 0 or not trips:
        return Result("gurobi", "optimal", [], 0.0, meta={"note": "nothing to route"})
    est = estimate_size(trips)
    if est > MAX_VARIABLES and not opt.force:
        return Result("gurobi", "too_large", [], time.perf_counter() - t0,
                      meta={"variables_estimated": est, "max_variables": MAX_VARIABLES,
                            "virtual_vehicles": len(trips),
                            "note": "Instance too large for MILP; model not built"})

    with gp.Env(empty=True) as env:
        env.setParam("OutputFlag", 0)
        env.start()
        with gp.Model("route", env=env) as m:
            m.Params.MIPGap = opt.mip_gap
            m.Params.Seed = opt.seed
            # Memory settings (2026-11-10). WSL has ~7 GB; on the "batas" scale (405k variables,
            # 388k constraints) Gurobi's default presolve grew past 4 GB within a minute and crashed
            # the whole VM, and the default concurrent/barrier root LP needs > 3 GB. Measured on that
            # instance: Presolve=0 + dual simplex root (Method=1) + 4 threads stays near 1.5 GB and
            # reached gap 0.86% in 5 min. These are memory settings, not a time limit.
            m.Params.Threads = opt.threads or THREADS
            m.Params.Presolve = PRESOLVE
            m.Params.Method = ROOT_METHOD
            # Nodes beyond NODEFILE_GB go to disk; at SOFT_MEM_GB Gurobi stops cleanly and keeps its
            # incumbent + gap (status "memory_limit").
            NODEFILE_DIR.mkdir(parents=True, exist_ok=True)
            m.Params.NodefileStart = NODEFILE_GB
            m.Params.NodefileDir = str(NODEFILE_DIR)
            m.Params.SoftMemLimit = SOFT_MEM_GB

            def stopped(phase: str) -> Result | None:
                if not cancel.requested(opt.run_token):
                    return None
                return Result("gurobi", "cancelled", [], time.perf_counter() - t0,
                              meta={"variables_estimated": est, "virtual_vehicles": len(trips), "stopped_in": phase,
                                    "note": "Stopped while building the model; no solution yet"})

            # ================================================================
            # HIMPUNAN DAN PARAMETER (subbab 2.4)
            #   K     armada-rit yang dimodelkan
            #   C[k]  simpul yang boleh dilayani armada-rit k        (a_ik = 1)
            #   F[k]  titik akhir yang boleh dituju armada-rit k     (b_fk = 1), label "f0", "f1", ...
            #   "o"   depot tempat armada-rit k berpangkal
            #   c     jarak tiap busur (km) dari matriks OSRM; kuncinya = himpunan busur A_k:
            #         depot->TPS, TPS->TPS, TPS->titik akhir, titik akhir->depot
            # Busur hanya dibuat untuk pasangan yang diizinkan, jadi izin a_ik dan b_fk sudah
            # tertanam di himpunan ini dan tidak perlu kendala tersendiri.
            # ================================================================
            T = dict(trips)
            K = list(T)
            C = {k: np.flatnonzero(T[k].allowed).tolist() for k in K}
            F = {k: [f"f{f}" for f in range(len(T[k].endpoints))] for k in K}

            def lok(k, p):
                """Lokasi pada matriks jarak: depot, titik akhir, atau lokasi simpul."""
                return T[k].depot_loc if p == "o" else T[k].endpoints[int(p[1:])] if isinstance(p, str) else loc[p]

            c = {}
            for k in K:
                for i in C[k]:
                    c["o", i, k] = 0
                    for j in C[k]:
                        if i != j:
                            c[i, j, k] = 0
                    for f in F[k]:
                        c[i, f, k] = 0
                for f in F[k]:
                    c[f, "o", k] = 0
            for p_, q_, k in c:
                c[p_, q_, k] = float(D[lok(k, p_), lok(k, q_)])
            IK = [(i, k) for k in K for i in C[k]]          # pasangan (simpul, armada-rit) yang diizinkan

            # ================================================================
            # VARIABEL KEPUTUSAN (persamaan 12; batas u dari persamaan 10)
            # ================================================================
            x = m.addVars(c.keys(), vtype=GRB.BINARY, name="x")                        # busur dilalui
            z = m.addVars(IK, vtype=GRB.BINARY, name="z")                              # simpul i dilayani k
            y = m.addVars(K, vtype=GRB.BINARY, name="y")                               # armada-rit k dipakai
            u = m.addVars(IK, lb=1, ub=[len(C[k]) for i, k in IK], name="u")           # urutan kunjungan (MTZ)
            if (r := stopped("build")) is not None:
                return r

            # ================================================================
            # FUNGSI TUJUAN (persamaan 1): min Z = sum_k sum_(p,q) c_pq * x_pqk
            # ================================================================
            m.setObjective(x.prod(c), GRB.MINIMIZE)

            # ================================================================
            # KENDALA (persamaan 2-11)
            # ================================================================
            # (2) setiap simpul dilayani tepat satu kali oleh satu armada-rit yang diizinkan
            m.addConstrs((z.sum(i, "*") == 1 for i in range(n)), name="eq2_layani_sekali")
            # (3) derajat keluar simpul = z_ik
            m.addConstrs((x.sum(i, "*", k) == z[i, k] for i, k in IK), name="eq3_keluar")
            # (4) derajat masuk simpul = z_ik
            m.addConstrs((x.sum("*", i, k) == z[i, k] for i, k in IK), name="eq4_masuk")
            # (5) armada-rit yang dipakai berangkat dari depotnya tepat satu kali
            m.addConstrs((x.sum("o", "*", k) == y[k] for k in K), name="eq5_berangkat")
            # (6) rute yang dipakai masuk ke tepat satu titik akhir
            m.addConstrs((gp.quicksum(x.sum("*", f, k) for f in F[k]) == y[k] for k in K), name="eq6_titik_akhir")
            # (7) kembali ke depot dari titik akhir yang sama dengan yang dimasuki
            m.addConstrs((x[f, "o", k] == x.sum("*", f, k) for k in K for f in F[k]), name="eq7_pulang")
            # (8) kapasitas berat (ton) armada-rit
            m.addConstrs((gp.quicksum(dem[i] * z[i, k] for i in C[k]) <= T[k].cap * y[k] for k in K),
                         name="eq8_kapasitas")
            # (9) eliminasi subtour Miller-Tucker-Zemlin, M = |C_k|
            m.addConstrs((u[i, k] - u[j, k] + len(C[k]) * x[i, j, k] <= len(C[k]) - 1
                          for k in K for i in C[k] for j in C[k] if i != j), name="eq9_mtz")
            # (11) pemutus simetri: armada-rit yang identik dipakai berurutan
            SYM = [(a, b) for ks in groups.values() for a, b in zip(ks, ks[1:])]    # pasangan (k, k+1) identik
            m.addConstrs((y[a] >= y[b] for a, b in SYM), name="eq11_simetri")
            m.update()
            build_s = time.perf_counter() - t0
            if (r := stopped("build")) is not None:
                return r

            def on_event(model, where):
                if where in (GRB.Callback.MIP, GRB.Callback.MIPNODE, GRB.Callback.PRESOLVE) and cancel.requested(opt.run_token):
                    model.terminate()

            m.optimize(on_event if opt.run_token else None)

            elapsed = time.perf_counter() - t0
            meta = {"variables": m.NumVars, "constraints": m.NumConstrs, "virtual_vehicles": len(trips),
                    "build_seconds": round(build_s, 2), "forced": opt.force and est > MAX_VARIABLES,
                    "gurobi": ".".join(map(str, gp.gurobi.version())),
                    "params": {"Threads": m.Params.Threads, "Presolve": PRESOLVE, "Method": ROOT_METHOD,
                               "MIPGap": opt.mip_gap, "NodefileStart": NODEFILE_GB, "SoftMemLimit": SOFT_MEM_GB}}
            interrupted = m.Status == GRB.INTERRUPTED
            memlimit = m.Status == GRB.MEM_LIMIT
            if memlimit:
                meta["soft_mem_limit_gb"] = SOFT_MEM_GB
            if m.Status == GRB.INFEASIBLE:
                return Result("gurobi", "infeasible", [], elapsed, meta=meta)
            if m.SolCount == 0:
                st = "cancelled" if interrupted else "memory_limit" if memlimit else f"status_{m.Status}"
                return Result("gurobi", st, [], elapsed, meta=meta)
            meta.update(mip_gap=round(m.MIPGap, 6), best_bound=round(m.ObjBound, 4), objective=round(m.ObjVal, 4))

            # rute dibaca dari busur bernilai 1: depot -> ... -> titik akhir
            routes = []
            for k in K:
                if y[k].X < 0.5:
                    continue
                nodes, cur = [], next(i for i in C[k] if x["o", i, k].X > 0.5)
                while True:
                    nodes.append(cur)
                    nxt = next((j for j in C[k] if j != cur and x[cur, j, k].X > 0.5), None)
                    if nxt is None:
                        f = next(f for f in F[k] if x[cur, f, k].X > 0.5)
                        break
                    cur = nxt
                routes.append(Route(trip=k, nodes=nodes, endpoint=int(T[k].endpoints[int(f[1:])])))
            status = ("optimal" if m.Status == GRB.OPTIMAL else "cancelled" if interrupted
                      else "memory_limit" if memlimit else f"status_{m.Status}")
            return Result("gurobi", status, routes, elapsed, meta=meta)
