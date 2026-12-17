<?php

namespace Database\Seeders;

use App\Models\EndPoint;
use App\Models\Profile;
use App\Services\FleetService;
use App\Services\Importer;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(FleetService $fleet, Importer $importer): void
    {
        foreach (config('fleet.end_points') as $e) {
            EndPoint::firstOrCreate(['name' => $e['name']], $e);
        }

        $csv = base_path('../data/raw/tps_jakarta_final_lengkap.csv');
        if (is_file($csv)) {
            $r = $importer->tps($csv, false, 'silika');
            $this->command?->info("TPS: {$r['created']} created, {$r['skipped']} duplicates skipped, ".count($r['errors']).' errors');
            foreach (array_slice($r['errors'], 0, 10) as [$line, $msg]) {
                $this->command?->warn("  line $line: $msg");
            }
        } else {
            $this->command?->warn("TPS file not found at $csv. Import it from the TPS tab.");
        }

        $this->command?->info('Satpel: '.$fleet->seedSatpel().' created, locations from '.FleetService::SATPEL_FILE);
        $this->command?->info('Vehicles: '.$fleet->seedFleet().' created, spread evenly over the Satpel');

        Profile::firstOrCreate(['name' => 'Default'], [
            'description' => 'Base configuration. Duplicate this preset to build a scenario.',
            'is_default' => true,
            'settings' => config('fleet.default_settings'),
        ]);
    }
}
