# Instalasi

Program berjalan langsung di **Windows 10/11 tanpa WSL**, dan juga di Linux atau macOS. MySQL dan OSRM (server rute jalan) dijalankan di dalam container Docker, jadi tidak perlu dipasang sendiri.

## 1. Program yang dibutuhkan

| Program | Versi | Windows | Linux / macOS |
|---|---|---|---|
| Docker Desktop | terbaru | <https://www.docker.com/products/docker-desktop/> | Docker Engine + Compose v2 |
| PHP | 8.3 atau lebih baru | `winget install PHP.PHP.8.3` | paket `php8.3` beserta ekstensinya |
| Composer | 2.x | <https://getcomposer.org/Composer-Setup.exe> | <https://getcomposer.org/download/> |
| Node.js | 22 atau lebih baru | `winget install OpenJS.NodeJS.LTS` | <https://nodejs.org/> |
| uv (Python) | 0.12 atau lebih baru | `winget install astral-sh.uv` | `curl -LsSf https://astral.sh/uv/install.sh \| sh` |
| Git | terbaru | `winget install Git.Git` | paket `git` |

Python tidak perlu dipasang terpisah: `uv` mengunduh Python 3.12 sendiri.

Ekstensi PHP yang harus aktif: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `zip`, `intl`. Di Windows, buka `php.ini` (lihat lokasinya dengan `php --ini`), lalu hapus tanda `;` di depan baris `extension=...` untuk ekstensi tersebut.

Catatan Windows: Docker Desktop memakai mesin virtual bawaannya sendiri. WSL tidak perlu dibuka atau diatur. Pastikan Docker Desktop sudah menyala (ikon paus di taskbar) sebelum menjalankan skrip.

Periksa semuanya di PowerShell atau terminal:

```text
php -v
composer -V
node -v
uv --version
docker compose version
```

## 2. Ambil kode program

```text
git clone https://github.com/figovin/waste-truck-route-optimizer.git
cd waste-truck-route-optimizer
```

Repositori ini memakai format SHA-256, jadi perlu Git 2.29 atau lebih baru (`git --version`). Cara lain: unduh ZIP dari halaman GitHub (tombol **Code → Download ZIP**) lalu ekstrak.

## 3. Pengaturan awal (sekali saja)

Windows: klik dua kali `setup.bat`, atau di PowerShell:

```text
powershell -ExecutionPolicy Bypass -File setup.ps1
```

Linux / macOS:

```text
./setup.sh
```

Skrip melakukan enam langkah:

1. menyalakan container MySQL (port 3307, hanya dari komputer ini);
2. `uv sync`: memasang lingkungan Python (FastAPI, NumPy, gurobipy);
3. `composer install` dan membuat `app/.env` beserta kunci aplikasi;
4. `npm install` dan `npm run build`: membangun tampilan web;
5. `php artisan migrate --seed`: membuat tabel dan memuat data awal, yaitu TPS dari SILIKA, Satpel (depot), titik akhir (TPST Bantargebang dan RDF Rorotan), armada DLH, dan preset Default;
6. membuat graf jalan OSRM untuk Jakarta dan Bantargebang. Langkah ini mengunduh data OpenStreetMap Pulau Jawa sekitar 900 MB dan memprosesnya beberapa menit. Hanya dilakukan sekali.

## 4. Lisensi Gurobi (untuk metode MILP)

Metode MILP memakai Gurobi. Lisensi uji coba bawaan `gurobipy` dibatasi 2.000 variabel, sedangkan skala terkecil di halaman Optimize (8 TPS) sudah membentuk sekitar 27.600 variabel. Jadi untuk menjalankan MILP dibutuhkan lisensi Gurobi. Lisensi akademik gratis dapat diminta di <https://www.gurobi.com/academia/>. Simpan berkas lisensinya sebagai:

```text
infra/gurobi/gurobi.lic
```

Periksa dengan `uv run python -m route_optimizer.tools.gurobi_check`. Metode LNS-SA dan Nearest Neighbour tidak membutuhkan lisensi apa pun, sehingga keduanya dapat langsung dipakai.

## 5. Menjalankan program

Windows: klik dua kali `start.bat`. Linux / macOS: `./start.sh`.

Perintah ini menjalankan MySQL, OSRM, layanan solver Python (port 8100), server web Laravel (port 8000), queue worker, dan Vite dalam satu jendela. Buka <http://127.0.0.1:8000> di browser. Kartu **System status** di halaman Home menunjukkan apakah semua komponen sudah menyala.

Untuk berhenti, tekan `Ctrl+C` di jendela tersebut.

Cara memakai aplikasi (mengelola data, membuat preset, menjalankan optimasi, membaca hasil) dijelaskan di [manual pemakaian](docs/Panduan_Pengguna_Waste_Truck_Route_Optimizer.pdf).

## 6. Pengujian otomatis (opsional)

```text
uv run pytest                 # solver, pembentuk instance, API
cd app && php artisan test    # alur aplikasi web, preset, impor CSV
```

## Masalah yang sering muncul

| Gejala | Penyebab | Solusi |
|---|---|---|
| `docker: command not found` atau container tidak menyala | Docker Desktop belum berjalan | Nyalakan Docker Desktop, tunggu sampai siap, ulangi skrip |
| `could not find driver` saat migrate | Ekstensi `pdo_mysql` belum aktif | Aktifkan di `php.ini` (lihat bagian 1) |
| Port 8000, 8100, 5000, atau 3307 sudah dipakai | Program lain memakai port yang sama | Hentikan program tersebut, atau ubah port di `app/.env` dan berkas `docker-compose.yml` |
| Peta tidak menampilkan jalan, jarak tidak bisa dihitung | Container OSRM belum menyala atau graf belum dibuat | Jalankan ulang langkah 6 (`infra/osrm/prepare.ps1` atau `prepare.sh`) |
| Run Gurobi gagal dengan pesan lisensi (*size-limited license*) | Belum ada lisensi Gurobi, model melebihi batas lisensi uji coba | Pasang lisensi akademik (bagian 4) |
| `running scripts is disabled on this system` | Kebijakan eksekusi PowerShell | Pakai `setup.bat` / `start.bat`, atau tambahkan `-ExecutionPolicy Bypass` |
