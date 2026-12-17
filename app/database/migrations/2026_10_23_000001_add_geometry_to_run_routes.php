<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('run_routes', function (Blueprint $t) {
            $t->json('geometry')->nullable(); // simplified road polyline [[lat, lon], ...]; null = not fetched yet
        });
    }

    public function down(): void
    {
        Schema::table('run_routes', fn (Blueprint $t) => $t->dropColumn('geometry'));
    }
};
