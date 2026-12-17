# Waste Truck Route Optimizer

Program skripsi **Optimasi Rute Armada Pengangkut Sampah Jakarta** (Teknik Informatika, Universitas Tarumanagara, 2026).

Aplikasi web untuk merencanakan rute armada pengangkut sampah DKI Jakarta dan membandingkan tiga metode pada data yang sama:

1. **MILP** (Mixed-Integer Linear Programming) yang diselesaikan dengan Gurobi, sebagai acuan solusi optimal;
2. **LNS-SA** (Large Neighbourhood Search dengan penerimaan Simulated Annealing);
3. **Nearest Neighbour** dengan penyaring kapasitas dan izin layanan.

Jarak dihitung dari jaringan jalan (OSRM, data OpenStreetMap), bukan garis lurus. Data TPS berasal dari SILIKA, data Satpel dan armada dari DLH Provinsi DKI Jakarta.

## Isi repositori

| Bagian | Isi |
|---|---|
| [`INSTALL.md`](INSTALL.md) | Cara instalasi dan menjalankan program (Windows tanpa WSL, Linux, macOS) |
| [`docs/Panduan_Pengguna_Waste_Truck_Route_Optimizer.pdf`](docs/Panduan_Pengguna_Waste_Truck_Route_Optimizer.pdf) | Manual pemakaian program |
| `setup.bat`, `start.bat` | Skrip siap pakai untuk Windows: pengaturan awal dan menjalankan program |
| `setup.sh`, `start.sh` | Skrip yang sama untuk Linux dan macOS |
| `app/` | Aplikasi web Laravel: data depot, kendaraan, TPS, preset, menjalankan optimasi, hasil, peta, dan itinerary |
| `src/route_optimizer/` | Layanan solver Python (FastAPI): pembentuk instance, ketiga metode, dan validator solusi |
| `src/route_optimizer/solvers/` | `gurobi_mip.py` (MILP), `lns_sa.py` (LNS-SA), `greedy_nn.py` (Nearest Neighbour) |
| `infra/` | Container MySQL dan OSRM, tempat berkas lisensi Gurobi |
| `data/raw/` | Data TPS SILIKA (`tps_jakarta_final_lengkap.csv`) |
| `tests/`, `app/tests/` | Pengujian otomatis solver dan aplikasi web |

## Mulai cepat

Setelah program pendukung terpasang (lihat [`INSTALL.md`](INSTALL.md)):

```text
setup.bat        (sekali saja)      atau   ./setup.sh
start.bat        (setiap kali)      atau   ./start.sh
```

Lalu buka <http://127.0.0.1:8000>.

## Arsitektur

```text
Browser ──> Laravel (app/, port 8000) ──HTTP──> FastAPI solver (src/, port 8100) ──> OSRM (port 5000)
                 │                                     ├── MILP (Gurobi)
                 └── MySQL (port 3307)                 ├── LNS-SA
                                                       └── Nearest Neighbour
```

Laravel menyimpan semua data dan menjalankan antrean run satu per satu, sehingga waktu komputasi setiap metode dapat dibandingkan. Layanan Python tidak menyimpan data; setiap run menerima satu snapshot data dan mengembalikan rute.
