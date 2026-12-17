"""Large Neighbourhood Search dengan penerimaan Simulated Annealing (skripsi subbab 2.5.2).

Mulai dari solusi NN (subbab 2.5.1). Tiap iterasi: cabut sejumlah TPS (acak, terkait spasial
alias "Shaw", atau sekalian satu-dua rute penuh), sisipkan kembali ke posisi termurah di
rute-rute dekat TPS yang dicabut (atau buka armada-rit baru dari depot termurah), lalu solusi
barunya diterima atau ditolak pakai aturan SA. Gerakan yang dibangkitkan selalu layak -- SA
tidak pernah melonggarkan kapasitas atau izin armada.

Yang diminimalkan = jarak + denda besar per ton yang tidak terangkut. Dendanya bikin solusi
parsial di instance yang armadanya kurang tetap bisa diurutkan secara bermakna. Tidak ada
jaminan optimal.

T0 = start_temp_frac * (rata-rata biaya satu rute solusi awal), T_akhir = T0 * end_temp_ratio.
Pendinginan SA klasik tanpa batas waktu: T_k = T0 * cooling_rate**k setelah k iterasi, dan
pencarian berhenti saat T_k <= T_akhir, yaitu setelah ceil(ln(ratio)/ln(alpha)) iterasi.
Permintaan stop (cancel.requested) menghentikan pencarian lebih awal dengan solusi terbaik
yang sudah didapat.

PENTING buat skripsi: ini LNS biasa, BUKAN Adaptive LNS. Ketiga operator pencabutan dipilih
dengan probabilitas tetap (0,2 / 0,4 / 0,4) dan tidak ada bobot atau skor operator yang
diperbarui selama pencarian. Tidak ada logika waktu, waktu bongkar muat, atau jam kerja.

Nomor langkah di komentar bawah sama dengan nomor langkah di subbab 2.5.2:
  Langkah 1   solusi awal S_kini = S_terbaik = hasil Nearest Neighbour (subbab 2.5.1)
  Langkah 2   set suhu: T0 dihitung dari solusi awal, T_akhir = rho * T0
  Langkah 3   destroy: cabut q TPS pakai salah satu dari tiga operator
  Langkah 4   repair: sisipkan kembali semua TPS yang dicabut (termurah + noise, atau regret-2)
  Langkah 5   hitung biaya solusi baru dan selisihnya (delta E)
  Langkah 6   uji penerimaan SA
  Langkah 7   update S_terbaik
  Langkah 8   pendinginan suhu dan uji penghentian
  Langkah 3b  gerakan pembantu: pindah/tukar rute antar armada, hanya kalau membaik (5% iterasi)
"""

import math
import random
import time

import numpy as np

from .. import cancel
from ..instance import EPS, Instance
from ..models import SolveOptions
from ..solution import Result, Route
from . import greedy_nn

K_NEIGHBORS = 25
TOP_GROUPS = 12  # cheapest vehicle groups considered per TPS when opening a new route
OPEN_CANDIDATES = 5
REASSIGN_PROB = 0.05  # share of iterations spent on the route-reassignment move
NOISE_FACTOR = 3.0  # insertion noise = factor * temperature
REGRET_MAX = 12  # regret insertion only when few TPS are pending (it is O(pending^2))


def solve(inst: Instance, options: SolveOptions | None = None) -> Result:
    opt = options or SolveOptions()
    t0 = time.perf_counter()
    rng = random.Random(opt.seed)
    # --- Langkah 1: solusi awalnya adalah hasil Nearest Neighbour subbab 2.5.1.
    # Seed sama -> hasil sama; semua keacakan di file ini lewat `rng`.
    init = greedy_nn.solve(inst)
    n, nt = inst.n, len(inst.trips)
    D, loc, dem = inst.D, inst.node_loc, inst.node_demand
    if n == 0 or nt == 0:
        return Result("lns_sa", "feasible", init.routes, time.perf_counter() - t0, meta={"iterations": 0})

    # ---- state
    routes: list[list[int]] = [[] for _ in range(nt)]
    end = [-1] * nt
    load = np.zeros(nt)
    cost = np.zeros(nt)
    mins = np.zeros(nt)
    where = np.full(n, -1, dtype=int)
    for r in init.routes:
        routes[r.trip] = list(r.nodes)
        end[r.trip] = r.endpoint
        for i in r.nodes:
            where[i] = r.trip
    # interchangeable vehicle-trips share a group; empties are tracked per group
    gid_of: dict[tuple, int] = {}
    trip_group = np.zeros(nt, dtype=int)
    for ti, tr in enumerate(inst.trips):
        trip_group[ti] = gid_of.setdefault((tr.sig, tr.cap, tr.depot_loc, tuple(tr.endpoints.tolist())), len(gid_of))
    n_groups = len(gid_of)
    group_empty: list[set[int]] = [set() for _ in range(n_groups)]
    group_rep = [int(np.flatnonzero(trip_group == g)[0]) for g in range(n_groups)]

    def refresh(r: int) -> None:
        nodes = routes[r]
        if nodes:
            cost[r], mins[r], end[r] = inst.route_metrics(inst.trips[r], nodes)
            load[r] = dem[nodes].sum()
            group_empty[trip_group[r]].discard(r)
        else:
            cost[r] = mins[r] = load[r] = 0.0
            end[r] = -1
            group_empty[trip_group[r]].add(r)

    for r in range(nt):
        refresh(r)
    penalty = 10.0 * float(D.max()) + 1.0  # km-equivalent per unserved ton
    unserved: set[int] = set(np.flatnonzero(where < 0).tolist())

    # Cost(S) di skripsi = total jarak jalan + denda * tonase yang tidak terangkut. Kapasitas
    # dan izin armada tidak pernah didenda, karena gerakan tidak layak tidak pernah dibikin.
    def objective() -> float:
        return float(cost.sum()) + penalty * float(dem[list(unserved)].sum()) if unserved else float(cost.sum())

    # nearest-node lists (granular insertion neighbourhood)
    k = min(K_NEIGHBORS, n - 1)
    nd = D[np.ix_(loc, loc)].copy()
    np.fill_diagonal(nd, -1.0)  # a node is always its own first neighbour; drop it
    nbr = np.argsort(nd, axis=1)[:, 1 : k + 1] if k > 0 else np.zeros((n, 0), int)

    # cost of a one-stop route (depot -> x -> best end point -> depot) for every group
    one_stop = np.full((n, n_groups), np.inf)
    for g, rep in enumerate(group_rep):
        tr = inst.trips[rep]
        o, ends = tr.depot_loc, tr.endpoints
        c = D[o, loc] + np.min(D[np.ix_(loc, ends)] + D[ends, o][None, :], axis=1)
        ok = tr.allowed & (dem <= tr.cap + EPS)
        one_stop[ok, g] = c[ok]
    group_cap = np.array([inst.trips[rep].cap for rep in group_rep])
    # cheapest first; among equals prefer the bigger truck (more room for later stops)
    cheapest_groups = np.argsort(one_stop - 1e-6 * group_cap[None, :], axis=1)[:, :TOP_GROUPS]
    group_allowed = np.stack([inst.trips[rep].allowed for rep in group_rep])

    noise = [0.0]  # insertion-cost noise, annealed with the temperature (diversifies greedy repair)

    # ---- Langkah 4: operator perangkaian kembali (repair)
    def insertion_candidates(x: int) -> list[tuple[float, int, int]]:
        """Kandidat posisi sisip buat TPS x, diurutkan dari yang termurah.

        Lingkungan dibatasi (granular): yang dicoba cuma rute-rute yang sudah memuat salah
        satu dari K TPS terdekat x, ditambah beberapa armada-rit kosong yang depotnya paling
        murah buat x. Biayanya detour biasa D[prev,x] + D[x,next] - D[prev,next], ditambah
        noise yang ikut mendingin bareng suhu supaya destroy yang sama tidak selalu
        menghasilkan repair yang sama.
        """
        lx, out, seen = loc[x], [], set()
        for y in nbr[x]:
            r = where[y]
            if r < 0 or r in seen:
                continue
            seen.add(r)
            tr = inst.trips[r]
            if not tr.allowed[x] or load[r] + dem[x] > tr.cap + EPS:
                continue
            nodes, o, f = routes[r], tr.depot_loc, end[r]
            for p in {nodes.index(int(y)), nodes.index(int(y)) + 1}:
                prev = o if p == 0 else loc[nodes[p - 1]]
                nxt = f if p == len(nodes) else loc[nodes[p]]
                out.append((D[prev, lx] + D[lx, nxt] - D[prev, nxt] + noise[0] * rng.random(), r, p))
        # open a fresh vehicle-trip, preferring the cheapest depots for this TPS
        opened = 0
        for g in cheapest_groups[x]:
            if not np.isfinite(one_stop[x, g]):
                break
            if group_empty[g]:
                out.append((float(one_stop[x, g]) + noise[0] * rng.random(), next(iter(group_empty[g])), 0))
                opened += 1
                if opened == OPEN_CANDIDATES:
                    break
        out.sort(key=lambda c: c[0])
        return out

    def insert(x: int, touched: dict) -> bool:
        for _, r, p in insertion_candidates(x):
            trial = routes[r][:p] + [x] + routes[r][p:]
            touched.setdefault(r, (routes[r], cost[r], mins[r], load[r], end[r]))
            routes[r] = trial
            where[x] = r
            unserved.discard(x)
            refresh(r)
            return True
        return False

    def regret_repair(pending: list[int], touched: dict) -> None:
        """Regret-2: insert first the TPS that would lose most by waiting (Ropke & Pisinger)."""
        left = list(pending)
        while left:
            pick, pick_regret = None, -1.0
            for x in list(left):
                c = insertion_candidates(x)
                if not c:
                    left.remove(x)  # cannot be placed now; stays unserved
                    continue
                other = next((v[0] for v in c[1:] if v[1] != c[0][1]), c[0][0] + penalty)
                if other - c[0][0] > pick_regret:
                    pick, pick_regret = x, other - c[0][0]
            if pick is None:
                return
            insert(pick, touched)
            left.remove(pick)

    def swap_routes(used: list[int]) -> bool:
        """Exchange the stop lists of two used vehicle-trips (e.g. give the bigger truck to the fuller route)."""
        if len(used) < 2:
            return False
        r1, r2 = rng.sample(used, 2)
        if trip_group[r1] == trip_group[r2]:
            return False
        n1, n2 = routes[r1], routes[r2]
        t1, t2 = inst.trips[r1], inst.trips[r2]
        if load[r1] > t2.cap + EPS or load[r2] > t1.cap + EPS or not t2.allowed[n1].all() or not t1.allowed[n2].all():
            return False
        k1, _, _ = inst.route_metrics(t2, n1)
        k2, _, _ = inst.route_metrics(t1, n2)
        if k1 + k2 >= cost[r1] + cost[r2] - 1e-9:
            return False
        routes[r1], routes[r2] = n2, n1
        for i in n2:
            where[i] = r1
        for i in n1:
            where[i] = r2
        refresh(r1)
        refresh(r2)
        return True

    def reassign_route() -> bool:
        """Improving-only route moves: onto a better unused vehicle-trip, or swapped with another route."""
        used = [r for r in range(nt) if routes[r]]
        if not used:
            return False
        if rng.random() < 0.5 and swap_routes(used):
            return True
        r = rng.choice(used)
        nodes = routes[r]
        fits = group_allowed[:, nodes].all(axis=1) & (group_cap >= load[r] - EPS)
        best_r, best_c = None, cost[r] - 1e-9
        for g in np.flatnonzero(fits):
            if g == trip_group[r] or not group_empty[g]:
                continue
            r2 = next(iter(group_empty[g]))
            km, _, _ = inst.route_metrics(inst.trips[r2], nodes)
            if km < best_c:
                best_r, best_c = r2, km
        if best_r is None:
            return False
        routes[best_r], routes[r] = nodes, []
        for i in nodes:
            where[i] = best_r
        refresh(best_r)
        refresh(r)
        return True

    def remove(x: int, touched: dict) -> None:
        r = where[x]
        touched.setdefault(r, (routes[r], cost[r], mins[r], load[r], end[r]))
        routes[r] = [v for v in routes[r] if v != x]
        where[x] = -1
        unserved.add(x)
        refresh(r)

    # ---- main loop
    cur_f = objective()
    best_f, best = cur_f, ([list(r) for r in routes], list(end))
    # --- Langkah 2: T0 dihitung dari instance-nya, bukan konstanta. Gerakan yang membuka atau
    # menutup satu rute mengubah nilai objektif kira-kira sebesar biaya satu rute, jadi T0
    # diskalakan ke rata-rata biaya rute solusi awal (dikali start_temp_frac, bawaannya 0,2).
    T0 = max(opt.start_temp_frac * cur_f / max(int((load > 0).sum()), 1), 1e-9)
    trace = [[0.0, best_f]]
    it, accepted, improved = 0, 0, 0
    q_hi = min(60, max(3, int(0.1 * n) if n > 40 else n // 2))  # small instances need bigger bites
    T_end = T0 * opt.end_temp_ratio
    stopped_by = "temperature"
    while True:
        if it % 64 == 0 and cancel.requested(opt.run_token):
            stopped_by = "cancelled"
            break
        # --- Langkah 8: pendinginan geometrik T_k = T0 * alpha^k, plus uji henti T_k <= T_akhir.
        # Ditulis sebagai pangkat nomor iterasi, bukan T *= alpha, biar jadwalnya tidak melenceng
        # karena galat pembulatan; dua-duanya barisan yang sama. Jadi loop ini jalan sebanyak
        # ceil(ln(ratio) / ln(alpha)) iterasi, kecuali di-stop di tengah jalan.
        temp = T0 * opt.cooling_rate ** it
        if temp <= T_end:
            break
        noise[0] = NOISE_FACTOR * temp  # noise repair ikut mendingin bareng suhu
        it += 1
        assigned = np.flatnonzero(where >= 0)
        if assigned.size == 0:
            break
        # --- Langkah 3b: gerakan pembantu (5% iterasi). Bukan destroy/repair: isi satu rute
        # dipindah ke armada-rit nganggur yang lebih murah, atau isi dua rute ditukar. Cuma
        # dilakukan kalau terbukti membaik, jadi tidak lewat uji penerimaan SA di bawah.
        if rng.random() < REASSIGN_PROB and reassign_route():
            cur_f = objective()
            if cur_f < best_f - 1e-9:
                best_f, improved = cur_f, improved + 1
                best = ([list(r) for r in routes], list(end))
                trace.append([round(time.perf_counter() - t0, 2), best_f])
            continue
        # --- Langkah 3: destroy. q = banyaknya TPS yang dicabut di iterasi ini.
        q = min(rng.randint(2, q_hi), assigned.size)
        touched: dict = {}  # cadangan per rute, biar solusi yang ditolak bisa dibalikin
        was_unserved = set(unserved)
        # Tiga operator destroy, dipilih dengan probabilitas TETAP (ini alasannya kenapa metode
        # ini LNS dan bukan ALNS: tidak ada skor/bobot operator yang diperbarui pencarian).
        op = rng.random()
        if op < 0.2:  # (a) penghapusan rute, p = 0,20: kosongkan 1-2 rute sekaligus
            used = np.unique(where[assigned])
            victims = [i for r in rng.sample(used.tolist(), min(rng.randint(1, 2), used.size)) for i in routes[r]]
        elif op < 0.6:  # (b) penghapusan acak, p = 0,40: q TPS diundi seragam
            victims = rng.sample(assigned.tolist(), q)
        else:  # (c) penghapusan terkait ("Shaw"), p = 0,40: q TPS terdekat dari satu benih acak
            s0 = int(rng.choice(assigned))
            order = np.argsort(D[loc[s0], loc[assigned]])[:q]
            victims = assigned[order].tolist()
        for x in victims:
            remove(x, touched)
        # --- Langkah 4: repair. Tiap TPS yang dicabut disisipkan ke posisi layak termurah.
        # Kalau yang menunggu cuma sedikit, dipakai regret-2 (biayanya O(pending^2) jadi mahal
        # kalau banyak). TPS yang tidak punya posisi layak tetap tidak terangkut dan didenda.
        pending = list(unserved)
        rng.shuffle(pending)
        if len(pending) <= REGRET_MAX and rng.random() < 0.5:
            regret_repair(pending, touched)
        else:
            for x in pending:
                insert(x, touched)
        # --- Langkah 5: hitung biaya solusi baru; d = delta E = Cost(S_baru) - Cost(S_kini).
        new_f = objective()
        d = new_f - cur_f
        # --- Langkah 6: penerimaan SA. Perbaikan selalu diterima; kalau memburuk, diterima
        # dengan probabilitas Boltzmann P = exp(-delta E / T).
        if d < -1e-9 or rng.random() < math.exp(-d / temp):
            cur_f = new_f
            accepted += 1
            if new_f < best_f - 1e-9:
                best_f, improved = new_f, improved + 1
                best = ([list(r) for r in routes], list(end))
                trace.append([round(time.perf_counter() - t0, 2), best_f])
        else:  # revert
            for r, (rt, c, m_, l_, e_) in touched.items():
                routes[r], cost[r], mins[r], load[r], end[r] = rt, c, m_, l_, e_
                (group_empty[trip_group[r]].discard if rt else group_empty[trip_group[r]].add)(r)
            for r in touched:
                for i in routes[r]:
                    where[i] = r
            unserved.clear()
            unserved.update(was_unserved)
            for x in was_unserved:  # may have been inserted during this iteration
                where[x] = -1

    trace.append([round(time.perf_counter() - t0, 2), best_f])
    out = [Route(trip=r, nodes=nodes, endpoint=best[1][r]) for r, nodes in enumerate(best[0]) if nodes]
    return Result(
        "lns_sa", "cancelled" if stopped_by == "cancelled" else "feasible", out, time.perf_counter() - t0, trace=trace,
        meta={"iterations": it, "accepted": accepted, "improvements": improved,
              "T0": round(T0, 6), "T_end": round(T_end, 6), "T_final": round(temp if it else T0, 6),
              "stopped_by": stopped_by, "cooling_rate": opt.cooling_rate,
              "initial_distance_km": round(trace[0][1], 3), "seed": opt.seed},
    )
