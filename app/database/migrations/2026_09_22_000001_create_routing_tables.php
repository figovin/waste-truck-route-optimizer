<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depots', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('kota')->index();          // e.g. "Kota Adm. Jakarta Pusat"
            $t->string('kecamatan')->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lon', 10, 7)->nullable();
            $t->string('coord_source')->default('manual'); // manual | riset (database/data/satpel_lh.json, with sources)
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('end_points', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->decimal('lat', 10, 7);
            $t->decimal('lon', 10, 7);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('tps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('source_id')->nullable()->index(); // "ID TPS" in SILIKA; NOT unique (0 is reused)
            $t->string('name');
            $t->decimal('lat', 10, 7);
            $t->decimal('lon', 10, 7);
            $t->decimal('demand_ton', 9, 3);
            $t->string('kota')->index();
            $t->string('kecamatan')->nullable()->index();
            $t->string('tipe')->nullable();
            $t->string('jenis_truk')->nullable();   // truck type seen in the field, informational
            $t->boolean('is_transit')->default(false); // name says "Transit"; transit is out of model scope
            $t->string('source')->default('manual');   // silika | manual | csv
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('type')->index();
            $t->decimal('capacity_ton', 6, 2);
            $t->decimal('capacity_m3', 6, 2)->nullable();
            $t->foreignId('depot_id')->nullable()->constrained('depots')->nullOnDelete();
            $t->string('kota')->nullable()->index();     // kota administrasi penugasan
            $t->boolean('active')->default(true);
            $t->string('region_mode')->default('default');   // default = kota penugasan | custom = rows below
            $t->string('endpoint_mode')->default('default'); // default = all end points | custom
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('vehicle_allow_regions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $t->string('level');   // kota | kecamatan | provinsi
            $t->string('value')->default('');
        });
        Schema::create('vehicle_allow_tps', function (Blueprint $t) {
            $t->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tps_id')->constrained('tps')->cascadeOnDelete();
            $t->primary(['vehicle_id', 'tps_id']);
        });
        Schema::create('vehicle_allow_endpoints', function (Blueprint $t) {
            $t->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $t->foreignId('end_point_id')->constrained('end_points')->cascadeOnDelete();
            $t->primary(['vehicle_id', 'end_point_id']);
        });

        Schema::create('profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->text('description')->nullable();
            $t->foreignId('parent_id')->nullable()->constrained('profiles')->nullOnDelete();
            $t->boolean('is_default')->default(false);
            $t->json('settings');
            $t->timestamps();
        });
        // Profiles store only differences from the base data ("override" pattern).
        Schema::create('profile_overrides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $t->string('entity');       // vehicle | tps
            $t->unsignedBigInteger('entity_id');
            $t->string('attribute');    // capacity_ton | active | depot_id | demand_ton | allow | endpoint_ids
            $t->json('value')->nullable();
            $t->unique(['profile_id', 'entity', 'entity_id', 'attribute']);
        });

        Schema::create('runs', function (Blueprint $t) {
            $t->id();
            $t->string('batch')->index();           // runs launched together are compared together
            $t->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $t->string('method');                   // greedy | lns_sa | gurobi
            $t->string('status')->default('queued'); // queued | running | done | failed
            $t->json('scope')->nullable();
            $t->json('options')->nullable();
            $t->json('summary')->nullable();
            $t->json('meta')->nullable();
            $t->json('trace')->nullable();
            $t->json('unserved')->nullable();
            $t->string('solver_status')->nullable();
            $t->double('distance_km')->nullable();
            $t->double('runtime_seconds')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('run_routes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('run_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('vehicle_id')->nullable();
            $t->string('vehicle_code')->index();
            $t->unsignedTinyInteger('trip_no')->default(1);
            $t->string('depot_name');
            $t->string('endpoint_name');
            $t->double('distance_km');
            $t->double('duration_min');
            $t->double('load_ton');
            $t->double('capacity_ton');
            $t->unsignedInteger('stops_count');
            $t->json('stops');
            $t->json('depot');
            $t->json('endpoint');
        });
    }

    public function down(): void
    {
        foreach (['run_routes', 'runs', 'profile_overrides', 'profiles', 'vehicle_allow_endpoints', 'vehicle_allow_tps',
            'vehicle_allow_regions', 'vehicles', 'tps', 'end_points', 'depots'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
