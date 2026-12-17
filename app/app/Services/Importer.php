<?php

namespace App\Services;

use App\Models\Depot;
use App\Models\Tps;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

/**
 * Bulk CSV import with per-row validation. Every importer returns
 * ['created' => n, 'skipped' => n, 'errors' => [[line, message], ...]].
 * In strict mode any error rolls the whole import back.
 */
class Importer
{
    // Jakarta + Bantargebang; matches the OSRM extract, so a point outside it cannot be routed.
    public const BBOX = ['lat' => [-6.45, -6.05], 'lon' => [106.65, 107.10]];

    private const ALIASES = [
        'name' => ['name', 'nama tps', 'nama', 'nama_tps', 'nama depot', 'nama satpel'],
        'lat' => ['latitude', 'lat'],
        'lon' => ['longitude', 'lon', 'lng'],
        'kota' => ['city', 'wilayah kota', 'kota', 'kota_administrasi', 'kota administrasi', 'wilayah'],
        'kecamatan' => ['district', 'kecamatan'],
        'demand_ton' => ['timbulan sampah (ton/hari)', 'timbulan_ton_hari', 'demand_ton', 'timbulan', 'ton'],
        'source_id' => ['source_id', 'id tps', 'id_tps'],
        'tipe' => ['type', 'tipe tps', 'tipe'],
        'jenis_truk' => ['jenis truk'],
        'notes' => ['notes', 'catatan', 'keterangan'],
        'code' => ['code', 'kode', 'kode_kendaraan', 'id_kendaraan'],
        'type' => ['type', 'tipe_kendaraan', 'jenis', 'tipe kendaraan'],
        'capacity_ton' => ['capacity_ton', 'kapasitas_ton', 'kapasitas', 'kapasitas (ton)'],
        'depot' => ['depot', 'satpel', 'depot_id', 'nama_depot'],
        'active' => ['active', 'aktif'],
    ];

    /** @return array{0: array<string,int>, 1: resource} */
    private function open(string $path): array
    {
        $fh = fopen($path, 'r');
        if (! $fh) {
            throw new \RuntimeException("Cannot open $path");
        }
        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }
        $header = fgetcsv($fh, 0, ',', '"', '\\') ?: [];
        $map = [];
        foreach ($header as $i => $h) {
            $h = mb_strtolower(trim((string) $h));
            foreach (self::ALIASES as $field => $names) {
                if (in_array($h, $names, true) && ! isset($map[$field])) {
                    $map[$field] = $i;
                }
            }
        }

        return [$map, $fh];
    }

    private function val(array $row, array $map, string $f): ?string
    {
        if (! isset($map[$f])) {
            return null;
        }
        $v = trim((string) ($row[$map[$f]] ?? ''));

        return $v === '' ? null : $v;
    }

    private function run(string $path, array $required, callable $handle, bool $strict): array
    {
        [$map, $fh] = $this->open($path);
        $missing = array_values(array_diff($required, array_keys($map)));
        if ($missing) {
            fclose($fh);

            return ['created' => 0, 'skipped' => 0, 'errors' => [[1, 'Required columns not found: '.implode(', ', $missing)]]];
        }
        $out = ['created' => 0, 'skipped' => 0, 'errors' => []];
        DB::beginTransaction();
        $line = 1;
        while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            $line++;
            if ($row === [null] || count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            try {
                $res = $handle($row, $map);
                $res === 'skipped' ? $out['skipped']++ : $out['created']++;
            } catch (\InvalidArgumentException $e) {
                $out['errors'][] = [$line, $e->getMessage()];
            }
        }
        fclose($fh);
        ($strict && $out['errors']) ? DB::rollBack() : DB::commit();
        if ($strict && $out['errors']) {
            $out['created'] = 0;
        }

        return $out;
    }

    private function coords(?string $lat, ?string $lon): array
    {
        if (! is_numeric($lat) || ! is_numeric($lon)) {
            throw new \InvalidArgumentException('Coordinates are not numbers');
        }
        [$la, $lo] = [(float) $lat, (float) $lon];
        if ($la < self::BBOX['lat'][0] || $la > self::BBOX['lat'][1] || $lo < self::BBOX['lon'][0] || $lo > self::BBOX['lon'][1]) {
            throw new \InvalidArgumentException("Coordinates ($la, $lo) are outside the map area (Jakarta + Bantargebang)");
        }

        return [$la, $lo];
    }

    public function tps(string $path, bool $strict = false, string $source = 'csv'): array
    {
        $seen = [];

        return $this->run($path, ['name', 'lat', 'lon', 'kota', 'demand_ton'], function ($row, $map) use (&$seen, $source) {
            $name = $this->val($row, $map, 'name') ?? throw new \InvalidArgumentException('Name is empty');
            [$lat, $lon] = $this->coords($this->val($row, $map, 'lat'), $this->val($row, $map, 'lon'));
            $demand = $this->val($row, $map, 'demand_ton');
            if (! is_numeric($demand) || (float) $demand < 0) {
                throw new \InvalidArgumentException('Waste must be a number ≥ 0');
            }
            $kota = $this->val($row, $map, 'kota') ?? throw new \InvalidArgumentException('City is empty');
            $key = md5($name.$lat.$lon.$demand);
            if (isset($seen[$key])) {
                return 'skipped'; // exact duplicate row
            }
            $seen[$key] = true;
            Tps::create([
                'source_id' => is_numeric($this->val($row, $map, 'source_id')) ? (int) $this->val($row, $map, 'source_id') : null,
                'name' => $name, 'lat' => $lat, 'lon' => $lon, 'demand_ton' => (float) $demand,
                'kota' => $kota, 'kecamatan' => $this->val($row, $map, 'kecamatan'),
                'tipe' => $this->val($row, $map, 'tipe'), 'jenis_truk' => $this->val($row, $map, 'jenis_truk'),
                'is_transit' => stripos($name, 'transit') !== false,
                'source' => $source, 'notes' => $this->val($row, $map, 'notes'),
            ]);

            return 'created';
        }, $strict);
    }

    public function depots(string $path, bool $strict = false): array
    {
        return $this->run($path, ['name', 'kota'], function ($row, $map) {
            $name = $this->val($row, $map, 'name') ?? throw new \InvalidArgumentException('Name is empty');
            $kota = $this->val($row, $map, 'kota') ?? throw new \InvalidArgumentException('City is empty');
            $lat = $this->val($row, $map, 'lat');
            $lon = $this->val($row, $map, 'lon');
            [$la, $lo] = $lat !== null || $lon !== null ? $this->coords($lat, $lon) : [null, null];
            if (Depot::where('name', $name)->exists()) {
                return 'skipped';
            }
            Depot::create(['name' => $name, 'kota' => $kota, 'kecamatan' => $this->val($row, $map, 'kecamatan'),
                'lat' => $la, 'lon' => $lo, 'coord_source' => 'manual', 'notes' => $this->val($row, $map, 'notes')]);

            return 'created';
        }, $strict);
    }

    public function vehicles(string $path, bool $strict = false): array
    {
        $types = config('fleet.types');

        return $this->run($path, ['code', 'type'], function ($row, $map) use ($types) {
            $code = $this->val($row, $map, 'code');
            $type = $this->val($row, $map, 'type');
            if ($code === null || $type === null) {
                throw new \InvalidArgumentException('Code and type are required');
            }
            if (Vehicle::where('code', $code)->exists()) {
                return 'skipped';
            }
            $cap = $this->val($row, $map, 'capacity_ton') ?? ($types[$type]['capacity_ton'] ?? null);
            if (! is_numeric($cap) || (float) $cap <= 0) {
                throw new \InvalidArgumentException("Invalid or unknown capacity for type '$type'");
            }
            $depot = null;
            if ($d = $this->val($row, $map, 'depot')) {
                $depot = Depot::where('name', $d)->orWhere('name', "Satpel $d")->orWhere('id', is_numeric($d) ? $d : 0)->first()
                    ?? throw new \InvalidArgumentException("Depot '$d' not found");
            }
            $kota = $this->val($row, $map, 'kota') ?? $depot?->kota;
            Vehicle::create([
                'code' => $code, 'type' => $type, 'capacity_ton' => (float) $cap, 'capacity_m3' => $types[$type]['capacity_m3'] ?? null,
                'depot_id' => $depot?->id, 'kota' => $kota,
                'active' => ! in_array(mb_strtolower((string) $this->val($row, $map, 'active')), ['0', 'false', 'tidak', 'no'], true),
                'notes' => $this->val($row, $map, 'notes'),
            ]);

            return 'created';
        }, $strict);
    }
}
