<?php

use App\Models\Run;
use App\Services\FleetService;
use App\Services\RouteGeometry;
use Illuminate\Support\Facades\Artisan;

Artisan::command('runs:geometry {run? : Run id; all finished runs when omitted}', function (RouteGeometry $geometry) {
    $runs = $this->argument('run') ? Run::whereKey($this->argument('run'))->get() : Run::where('status', 'done')->get();
    foreach ($runs as $run) {
        $n = $geometry->fill($run);
        $this->info("Run #{$run->id} ({$run->method}): road geometry added to $n routes.");
    }
})->purpose('Fill in OSRM road geometry for the all-routes maps');

Artisan::command('satpel:sync {--force : also overwrite coordinates entered by hand}', function (FleetService $fleet) {
    $r = $fleet->applySatpelLocations((bool) $this->option('force'));
    $this->info("{$r['updated']} Satpel updated from ".FleetService::SATPEL_FILE.'.');
    if ($r['missing']) {
        $this->warn('No verified location yet: '.implode(', ', $r['missing']));
    }
})->purpose('Apply the researched Satpel LH locations to the depots table');
