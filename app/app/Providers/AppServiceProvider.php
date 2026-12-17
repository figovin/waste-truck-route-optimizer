<?php

namespace App\Providers;

use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // `composer dev` also starts the Python solver API, the local OSRM container and the
        // project's own MySQL container (127.0.0.1:3307, see infra/mysql/).
        DevCommands::register('cd '.base_path('..').' && uv run uvicorn route_optimizer.api.main:app --port 8100', 'api');
        DevCommands::register('docker compose -f '.base_path('../infra/osrm/docker-compose.yml').' up', 'osrm');
        DevCommands::register('docker compose -f '.base_path('../infra/mysql/docker-compose.yml').' up', 'mysql');
    }
}
