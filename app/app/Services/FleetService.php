<?php

namespace App\Services;

use App\Models\Depot;
use App\Models\Vehicle;
use Illuminate\Support\Collection;

class FleetService
{
    private const CODES = [
        'Arm Roll Besar' => 'ARB', 'Arm Roll Kecil' => 'ARK', 'Compactor Besar' => 'CB', 'Compactor Kecil' => 'CK',
        'Compactor Listrik Besar' => 'CLB', 'Compactor Listrik Kecil' => 'CLK', 'Dump Truck Besar' => 'DTB',
        'Dump Truck Kecil' => 'DTK', 'Tronton' => 'TR',
    ];

    private const KOTA = ['Barat' => 'JB', 'Pusat' => 'JP', 'Selatan' => 'JS', 'Timur' => 'JT', 'Utara' => 'JU'];

    public const SATPEL_FILE = 'database/data/satpel_lh.json';

    /**
     * One Satpel Lingkungan Hidup per kecamatan, with the researched location from
     * database/data/satpel_lh.json (address + sources per entry). A Satpel without a verified
     * location is created without coordinates; its vehicles are skipped until it gets one.
     */
    public function seedSatpel(): int
    {
        $n = 0;
        foreach (config('fleet.satpel') as $kota => $kecs) {
            foreach ($kecs as $kec) {
                $name = "Satpel $kec";
                if (! Depot::where('name', $name)->exists()) {
                    Depot::create(['name' => $name, 'kota' => $kota, 'kecamatan' => $kec, 'coord_source' => 'manual']);
                    $n++;
                }
            }
        }
        $this->applySatpelLocations();

        return $n;
    }

    /** @return array{updated: int, missing: string[]} */
    public function applySatpelLocations(bool $overwriteManual = false): array
    {
        $file = base_path(self::SATPEL_FILE);
        if (! is_file($file)) {
            return ['updated' => 0, 'missing' => ['(file '.self::SATPEL_FILE.' not found)']];
        }
        $updated = 0;
        $missing = [];
        foreach (json_decode(file_get_contents($file), true) as $row) {
            $depot = Depot::where('kota', $row['kota'])->where('kecamatan', $row['kecamatan'])->first();
            if (! $depot) {
                continue;
            }
            if ($row['lat'] === null || $row['lon'] === null) {
                $missing[] = $depot->name;

                continue;
            }
            if ($depot->coord_source === 'manual' && $depot->hasCoordinates() && ! $overwriteManual) {
                continue; // a location the user typed in wins over the research file
            }
            $depot->update([
                'lat' => round($row['lat'], 7), 'lon' => round($row['lon'], 7), 'coord_source' => 'riset',
                'notes' => trim(($row['address'] ?? '')."\nSumber: ".implode(' ; ', $row['sources'] ?? [])),
            ]);
            $updated++;
        }

        return ['updated' => $updated, 'missing' => $missing];
    }

    /** Create the fleet from the DLH per-wilayah counts, spread evenly over that wilayah's Satpel. */
    public function seedFleet(): int
    {
        $created = collect();
        foreach (config('fleet.counts') as $kota => $types) {
            $k = self::KOTA[substr($kota, strrpos($kota, ' ') + 1)] ?? 'XX';
            foreach ($types as $type => $count) {
                $spec = config("fleet.types.$type");
                for ($i = 1; $i <= $count; $i++) {
                    $code = sprintf('%s-%s-%03d', self::CODES[$type], $k, $i);
                    if (! Vehicle::where('code', $code)->exists()) {
                        $created->push(Vehicle::create([
                            'code' => $code, 'type' => $type, 'capacity_ton' => $spec['capacity_ton'],
                            'capacity_m3' => $spec['capacity_m3'], 'kota' => $kota,
                        ]));
                    }
                }
            }
        }
        $this->spreadEvenly($created);

        return $created->count();
    }

    /**
     * Park vehicles round-robin over the Satpel (with coordinates) of their own kota, in type order,
     * so every Satpel gets about the same number of vehicles and the same mix of types.
     *
     * @param  Collection<int, Vehicle>  $vehicles
     */
    public function spreadEvenly($vehicles): int
    {
        $n = 0;
        foreach ($vehicles->sortBy(['type', 'code'])->groupBy('kota') as $kota => $group) {
            $depots = Depot::where('kota', $kota)->whereNotNull('lat')->orderBy('name')->pluck('id')->all();
            if (! $depots) {
                continue;
            }
            foreach ($group->values() as $i => $v) {
                $v->update(['depot_id' => $depots[$i % count($depots)]]);
                $n++;
            }
        }

        return $n;
    }
}
