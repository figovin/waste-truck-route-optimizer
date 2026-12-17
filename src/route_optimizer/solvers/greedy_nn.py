"""Nearest Neighbour dengan penyaring kelayakan (skripsi subbab 2.5.1).

NN biasa: dari posisi sekarang selalu ke TPS terdekat yang belum dilayani. Yang disesuaikan
cuma daftar kandidatnya, yaitu TPS harus boleh dilayani armada ini (a_ik = 1) dan timbulannya
harus masih masuk sisa kapasitas truk. Jadi kelayakan dipakai sebagai penyaring keras,
sedangkan pemilihan di antara kandidat yang lolos tetap murni jarak terdekat. Tidak ada bobot,
tidak ada skor, jadi tidak ada yang "adaptif" di sini -- makanya namanya cukup NN saja.

Tiap armada-rit dibangun satu per satu. Kalau sudah tidak ada kandidat yang lolos, rutenya
ditutup ke titik akhir pembuangan termurah, lalu balik ke depot.

Tidak ada logika waktu, waktu bongkar muat, atau jam kerja (lingkup model sejak 2026-11-07:
cuma jarak + kapasitas + kompatibilitas).

Nomor langkah di komentar bawah sama dengan nomor langkah di subbab 2.5.1:
  Langkah 1  ambil armada-rit berikutnya, reset posisi dan muatannya
  Langkah 2  bentuk daftar kandidat (penyaring kelayakan)
  Langkah 3  pilih kandidat terdekat
  Langkah 4  update status (posisi, sisa kapasitas, daftar belum terlayani)
  Langkah 5  tutup rute: titik akhir termurah, lalu balik ke depot
"""

import time

import numpy as np

from ..instance import EPS, Instance
from ..models import SolveOptions
from ..solution import Result, Route


def solve(inst: Instance, options: SolveOptions | None = None) -> Result:
    t0 = time.perf_counter()
    D, loc, dem = inst.D, inst.node_loc, inst.node_demand
    unserved = np.ones(inst.n, bool)
    routes: list[Route] = []

    # --- Langkah 1: satu rute per armada-rit, urutannya ikut urutan kiriman dari Laravel.
    # inst.trips sudah rata: armada dengan trips_per_vehicle = 3 muncul 3 kali di daftar ini.
    # Jadi "k" di skripsi itu armada-rit, bukan armada.
    for ti, trip in enumerate(inst.trips):
        if not unserved.any():
            break
        # a_ik: TPS yang boleh dilayani armada ini, diiris dengan yang belum terlayani
        base = unserved & trip.allowed
        if not base.any():
            continue
        cur, rem = trip.depot_loc, trip.cap   # mulai kosong di depot (Satpel)
        nodes: list[int] = []
        while True:
            # --- Langkah 2: penyaring kelayakan -- timbulan harus masuk sisa kapasitas.
            # Izin armada (a_ik) sudah ikut ke dalam `base` di atas.
            cand = np.flatnonzero(base & (dem <= rem + EPS))
            if not cand.size:
                break   # truk penuh, atau sudah tidak ada TPS terizin -> tutup rute
            # --- Langkah 3: dari kandidat yang lolos, ambil yang jarak jalannya paling pendek.
            # Cuma ini kriterianya; tidak ada pembobotan timbulan, waktu, atau apa pun.
            j = int(cand[np.argmin(D[cur, loc[cand]])])
            # --- Langkah 4: update status -- truk pindah, muatan dikurangi, i ditandai terlayani.
            cur, rem = int(loc[j]), rem - dem[j]
            nodes.append(j)
            base[j] = False
            unserved[j] = False
        if nodes:
            # --- Langkah 5: tutup rute di titik akhir termurah (b_fk). "Termurah" harus ikut
            # menghitung leg wajib titik akhir -> depot, jadi yang diminimalkan adalah
            # D[terakhir, f] + D[f, depot], BUKAN cuma D[terakhir, f]. Bantargebang (jauh di
            # timur) dan RDF Rorotan (utara) posisinya beda jauh terhadap Satpel, jadi titik
            # akhir yang lebih dekat sering bukan yang lebih murah untuk perjalanan pulang.
            f = inst.best_endpoint(trip, cur)
            routes.append(Route(trip=ti, nodes=nodes, endpoint=f))

    # TPS yang tidak kebagian (kapasitas/rit armada yang mengizinkannya sudah habis) dilaporkan
    # apa adanya, tidak dipaksa masuk ke rute terakhir.
    return Result("greedy", "feasible", routes, time.perf_counter() - t0,
                  meta={"unserved_nodes": int(unserved.sum())})
