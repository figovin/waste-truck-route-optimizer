<?php

// Truck types from the DLH interview + "Data Kendaraan Angkutan Sampah" (2026) and their capacities.
// Electric compactors are not in the interview; they are ASSUMED equal to the diesel compactors.
return [
    'types' => [
        'Arm Roll Besar' => ['capacity_ton' => 4.0, 'capacity_m3' => 11],
        'Arm Roll Kecil' => ['capacity_ton' => 1.5, 'capacity_m3' => 4],
        'Compactor Besar' => ['capacity_ton' => 5.0, 'capacity_m3' => null],
        'Compactor Kecil' => ['capacity_ton' => 3.0, 'capacity_m3' => null],
        'Compactor Listrik Besar' => ['capacity_ton' => 5.0, 'capacity_m3' => null], // assumed
        'Compactor Listrik Kecil' => ['capacity_ton' => 3.0, 'capacity_m3' => null], // assumed
        'Dump Truck Besar' => ['capacity_ton' => 5.0, 'capacity_m3' => null],
        'Dump Truck Kecil' => ['capacity_ton' => 2.5, 'capacity_m3' => null],
        'Tronton' => ['capacity_ton' => 10.0, 'capacity_m3' => null],
    ],

    // Vehicle counts per wilayah, from the DLH PDF. Kepulauan Seribu (islands, no road link),
    // UPS BA and UPST (not kota administrasi, no Satpel) are left out of seeding on purpose.
    'counts' => [
        'Kota Adm. Jakarta Barat' => ['Arm Roll Besar' => 23, 'Arm Roll Kecil' => 40, 'Compactor Besar' => 34, 'Compactor Kecil' => 20, 'Dump Truck Besar' => 107, 'Dump Truck Kecil' => 81, 'Tronton' => 5],
        'Kota Adm. Jakarta Pusat' => ['Arm Roll Besar' => 25, 'Arm Roll Kecil' => 32, 'Compactor Besar' => 46, 'Compactor Kecil' => 20, 'Dump Truck Besar' => 72, 'Dump Truck Kecil' => 64],
        'Kota Adm. Jakarta Selatan' => ['Arm Roll Besar' => 26, 'Arm Roll Kecil' => 34, 'Compactor Besar' => 32, 'Compactor Kecil' => 16, 'Dump Truck Besar' => 126, 'Dump Truck Kecil' => 76, 'Tronton' => 8],
        'Kota Adm. Jakarta Timur' => ['Arm Roll Besar' => 29, 'Arm Roll Kecil' => 43, 'Compactor Besar' => 62, 'Compactor Kecil' => 47, 'Compactor Listrik Kecil' => 2, 'Dump Truck Besar' => 117, 'Dump Truck Kecil' => 81, 'Tronton' => 7],
        'Kota Adm. Jakarta Utara' => ['Arm Roll Besar' => 24, 'Arm Roll Kecil' => 27, 'Compactor Besar' => 91, 'Compactor Kecil' => 35, 'Compactor Listrik Besar' => 5, 'Compactor Listrik Kecil' => 8, 'Dump Truck Besar' => 70, 'Dump Truck Kecil' => 66, 'Tronton' => 4],
    ],

    // One Satpel per kecamatan (docs/dlh_interview_notes.md §9).
    'satpel' => [
        'Kota Adm. Jakarta Utara' => ['Penjaringan', 'Tanjung Priok', 'Koja', 'Cilincing', 'Pademangan', 'Kelapa Gading'],
        'Kota Adm. Jakarta Selatan' => ['Tebet', 'Setiabudi', 'Mampang Prapatan', 'Pasar Minggu', 'Kebayoran Lama', 'Cilandak', 'Kebayoran Baru', 'Pancoran', 'Jagakarsa', 'Pesanggrahan'],
        'Kota Adm. Jakarta Timur' => ['Matraman', 'Pulogadung', 'Jatinegara', 'Kramatjati', 'Pasar Rebo', 'Cakung', 'Duren Sawit', 'Makasar', 'Ciracas', 'Cipayung'],
        'Kota Adm. Jakarta Pusat' => ['Gambir', 'Sawah Besar', 'Kemayoran', 'Senen', 'Cempaka Putih', 'Menteng', 'Tanah Abang', 'Johar Baru'],
        'Kota Adm. Jakarta Barat' => ['Cengkareng', 'Grogol Petamburan', 'Taman Sari', 'Tambora', 'Kebon Jeruk', 'Kalideres', 'Pal Merah', 'Kembangan'],
    ],

    'end_points' => [
        ['name' => 'TPST Bantargebang', 'lat' => -6.3493891, 'lon' => 106.9973779, 'notes' => 'OpenStreetMap: "TPA Bantar Gebang" (landuse=landfill), Bekasi.'],
        ['name' => 'RDF Rorotan', 'lat' => -6.1474161, 'lon' => 106.9685806, 'notes' => 'OpenStreetMap: "RDF Jakarta", Rorotan, Cilincing, Jakarta Utara.'],
    ],

    'default_settings' => [
        'trips_per_vehicle' => 3,      // ASSUMPTION: no ritase data yet (open gap); 1 trip cannot cover the volume
        'split_demand' => true,
        'split_chunk_ton' => 5.0,
        'split_auto' => true,          // also cap chunks at the median capacity of the vehicles allowed for that TPS
    ],

    // One-click scopes for the comparison experiments (Optimize page). Values were checked on the
    // SILIKA data with seed 1: "kecil" lets Gurobi prove optimality in seconds, "sedang" takes it much
    // longer, "batas" is where MILP finds nothing in minutes, "penuh" is the city. No time limits:
    // a Gurobi run that does not finish is stopped by hand and keeps its incumbent + gap.
    'scale_presets' => [
        'kecil' => ['label' => 'Small scale', 'desc' => '8 TPS in Cempaka Putih, 2 vehicles per depot. MILP reaches optimal in seconds.',
            'values' => ['kecamatan' => ['Cempaka Putih'], 'max_tps' => 8, 'max_vehicles_per_depot' => 2]],
        'sedang' => ['label' => 'Medium scale', 'desc' => '15 TPS in Jakarta Pusat, 3 vehicles per depot. MILP takes much longer; stop it to compare its incumbent and gap.',
            'values' => ['kota' => ['Kota Adm. Jakarta Pusat'], 'max_tps' => 15, 'max_vehicles_per_depot' => 3]],
        'batas' => ['label' => 'MILP limit', 'desc' => '30 TPS in Jakarta Pusat, 4 vehicles per depot. MILP may find nothing for a long time; stop it by hand.',
            'values' => ['kota' => ['Kota Adm. Jakarta Pusat'], 'max_tps' => 30, 'max_vehicles_per_depot' => 4]],
        'lewat' => ['label' => 'Above MILP limit', 'desc' => '45 TPS in Jakarta Pusat, 6 vehicles per depot. Beyond the MILP limit; stop Gurobi by hand if it runs too long.',
            'values' => ['kota' => ['Kota Adm. Jakarta Pusat'], 'max_tps' => 45, 'max_vehicles_per_depot' => 6]],
        // phase 2 (NN vs LNS-SA): city-wide random TPS sample with the same share of every depot's fleet
        'seperempat' => ['label' => 'Quarter city', 'desc' => '323 TPS (1/4) sampled city-wide, 1/4 of every depot\'s fleet. NN vs LNS-SA.',
            'values' => ['max_tps' => 323, 'vehicle_fraction' => 0.25]],
        'setengah' => ['label' => 'Half city', 'desc' => '645 TPS (1/2) sampled city-wide, 1/2 of every depot\'s fleet. NN vs LNS-SA.',
            'values' => ['max_tps' => 645, 'vehicle_fraction' => 0.5]],
        'penuh' => ['label' => 'Full scale', 'desc' => 'Every TPS and vehicle in DKI Jakarta. MILP is refused (too large), so NN vs LNS-SA.',
            'values' => []],
    ],
];
