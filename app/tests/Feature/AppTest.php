<?php

namespace Tests\Feature;

use App\Jobs\RunSolverJob;
use App\Models\Depot;
use App\Models\EndPoint;
use App\Models\Profile;
use App\Models\Run;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Services\FleetService;
use App\Services\ProblemBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppTest extends TestCase
{
    use RefreshDatabase;

    private const PUSAT = 'Kota Adm. Jakarta Pusat';

    private const UTARA = 'Kota Adm. Jakarta Utara';

    private Profile $profile;

    private Depot $depot;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'osrm' => true, 'gurobi_license_file' => true, 'methods' => []]),
            '*/feasibility' => Http::response(['per_kota' => [['kota' => self::PUSAT, 'tps' => 1, 'demand_ton' => 2, 'nodes' => 1, 'capacity_ton' => 9, 'excluded_ton' => 0, 'ratio' => 4.5]],
                'total' => ['tps' => 1, 'demand_ton' => 2, 'nodes' => 1, 'trips_available' => 3, 'vehicles' => 1, 'invalid_vehicles' => [], 'zero_demand_tps' => 0, 'excluded' => []]]),
        ]);
        EndPoint::create(['name' => 'Bantargebang', 'lat' => -6.3448, 'lon' => 106.9925]);
        EndPoint::create(['name' => 'Rorotan', 'lat' => -6.1408, 'lon' => 106.9484]);
        $this->depot = Depot::create(['name' => 'Satpel Senen', 'kota' => self::PUSAT, 'kecamatan' => 'Senen', 'lat' => -6.18, 'lon' => 106.84]);
        foreach ([['V1', 'Dump Truck Besar', 5], ['V2', 'Arm Roll Kecil', 1.5]] as [$c, $t, $cap]) {
            Vehicle::create(['code' => $c, 'type' => $t, 'capacity_ton' => $cap, 'depot_id' => $this->depot->id, 'kota' => self::PUSAT]);
        }
        foreach ([['A', self::PUSAT, 'Senen', 2.0], ['B', self::PUSAT, 'Menteng', 3.0], ['C', self::UTARA, 'Koja', 4.0]] as [$n, $k, $kec, $d]) {
            Tps::create(['name' => "TPS $n", 'lat' => -6.19, 'lon' => 106.83, 'demand_ton' => $d, 'kota' => $k, 'kecamatan' => $kec]);
        }
        $this->profile = Profile::create(['name' => 'Default', 'is_default' => true, 'settings' => config('fleet.default_settings')]);
    }

    public function test_every_page_renders(): void
    {
        $v = Vehicle::first();
        $t = Tps::first();
        foreach ([
            '/', '/depots', '/depots/create', "/depots/{$this->depot->id}", "/depots/{$this->depot->id}/edit", '/vehicles', '/vehicles/create', "/vehicles/{$v->id}",
            "/vehicles/{$v->id}/edit", '/vehicles/import', '/tps', '/tps/create', "/tps/{$t->id}", "/tps/{$t->id}/edit", '/tps/import', '/depots/import', '/endpoints', '/endpoints/create',
            '/profiles', "/profiles/{$this->profile->id}", '/runs/create', '/runs', '/routes',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_depot_crud_and_vehicle_list(): void
    {
        $this->post('/depots', ['name' => 'Satpel Baru', 'kota' => self::PUSAT, 'lat' => -6.2, 'lon' => 106.85])->assertRedirect();
        $this->assertDatabaseHas('depots', ['name' => 'Satpel Baru', 'coord_source' => 'manual']);
        $this->post('/depots', ['name' => 'Jauh', 'kota' => self::PUSAT, 'lat' => -1.0, 'lon' => 106.85])->assertSessionHasErrors('lat');

        $this->get("/depots/{$this->depot->id}")->assertSee('V1')->assertSee('V2');
        $new = Depot::where('name', 'Satpel Baru')->first();
        $this->post("/depots/{$new->id}/attach", ['codes' => 'V1, NOPE'])->assertSessionHas('warn');
        $this->assertSame($new->id, Vehicle::where('code', 'V1')->value('depot_id'));
        $this->get("/depots/{$new->id}")->assertSee('>V1</a>', false)->assertDontSee('>V2</a>', false);
        $this->patch("/depots/{$new->id}/vehicles/".Vehicle::where('code', 'V1')->value('id'));
        $this->assertNull(Vehicle::where('code', 'V1')->value('depot_id'));
    }

    public function test_vehicle_default_and_custom_allowlist(): void
    {
        $base = ['code' => 'X1', 'type' => 'Tronton', 'capacity_ton' => 10, 'depot_id' => $this->depot->id, 'region_mode' => 'default', 'endpoint_mode' => 'default', 'active' => 1];
        $this->post('/vehicles', $base)->assertRedirect();
        $x = Vehicle::where('code', 'X1')->first();
        $this->assertSame(self::PUSAT, $x->kota);            // kota taken from depot
        $this->assertSame(0, $x->regions()->count());        // default mode stores no rows

        $this->put("/vehicles/{$x->id}", ['region_mode' => 'custom', 'endpoint_mode' => 'custom', 'kecamatan_allow' => 'Koja', 'tps_allow' => (string) Tps::first()->id,
            'endpoint_allow' => [EndPoint::first()->id]] + $base)->assertRedirect();
        $x->refresh();
        $this->assertSame(['Koja'], $x->regions->pluck('value')->all());
        $this->assertSame(1, $x->allowedTps()->count());
        $this->assertSame(1, $x->allowedEndpoints()->count());
        $this->get("/vehicles/{$x->id}")->assertOk()->assertSee('2 ');   // Koja TPS + TPS A → reachable
    }

    public function test_tps_import_reports_bad_rows_and_strict_mode_rolls_back(): void
    {
        $csv = "ID TPS,Nama TPS,Longitude,Latitude,Wilayah Kota,Kecamatan,Timbulan Sampah (ton/hari)\n"
            ."0,Baik 1,106.83,-6.2,Kota Adm. Jakarta Pusat,Senen,1.5\n"
            ."0,Baik 1,106.83,-6.2,Kota Adm. Jakarta Pusat,Senen,1.5\n"      // exact duplicate
            ."0,Luar peta,110.0,-6.2,Kota Adm. Jakarta Pusat,Senen,1.5\n"     // outside OSRM area
            ."0,Negatif,106.83,-6.2,Kota Adm. Jakarta Pusat,Senen,-3\n"
            ."0,Transit A (Transit),106.84,-6.21,Kota Adm. Jakarta Pusat,Senen,2\n";
        $file = fn () => UploadedFile::fake()->createWithContent('t.csv', $csv);

        $r = $this->post('/tps/import', ['file' => $file(), 'strict' => 1])->assertRedirect()->baseResponse->getSession()->get('report');
        $this->assertSame(0, $r['created']);
        $this->assertCount(2, $r['errors']);
        $this->assertSame(3, Tps::count());                   // rolled back

        $r = $this->post('/tps/import', ['file' => $file()])->baseResponse->getSession()->get('report');
        $this->assertSame(2, $r['created']);
        $this->assertSame(1, $r['skipped']);
        $this->assertTrue((bool) Tps::where('name', 'Transit A (Transit)')->value('is_transit'));
        $this->assertSame(2, Tps::where('source_id', 0)->count());  // "ID TPS" 0 is reused, so it must not be a unique key
    }

    public function test_depot_import_skips_existing_names_and_reports_bad_rows(): void
    {
        $csv = "Nama,Wilayah Kota,Kecamatan,Latitude,Longitude\n"
            ."Satpel Baru,Kota Adm. Jakarta Pusat,Menteng,-6.196,106.832\n"
            ."Satpel Tanpa Koordinat,Kota Adm. Jakarta Pusat,Senen,,\n"           // coordinates may be filled in later
            ."{$this->depot->name},Kota Adm. Jakarta Pusat,Senen,-6.19,106.84\n"  // already exists
            ."Satpel Luar,Kota Adm. Jakarta Pusat,Senen,-6.2,110.0\n"             // outside OSRM area
            .",Kota Adm. Jakarta Pusat,Senen,-6.2,106.83\n";                      // no name
        $before = Depot::count();

        $r = $this->post('/depots/import', ['file' => UploadedFile::fake()->createWithContent('d.csv', $csv)])
            ->assertRedirect()->baseResponse->getSession()->get('report');
        $this->assertSame(2, $r['created']);
        $this->assertSame(1, $r['skipped']);
        $this->assertCount(2, $r['errors']);
        $this->assertSame($before + 2, Depot::count());
        $this->assertNull(Depot::where('name', 'Satpel Tanpa Koordinat')->value('lat'));
    }

    public function test_profile_overrides_change_the_problem_but_not_the_base_data(): void
    {
        $v = Vehicle::where('code', 'V2')->first();
        $p = $this->duplicateProfile();
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['capacity_ton'], 'codes' => 'V2', 'capacity_value' => '4'])->assertSessionHas('ok');
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['active'], 'f_type' => 'Dump Truck Besar', 'active_value' => '0'])->assertSessionHas('ok');
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'tps', 'attributes' => ['demand_ton'], 'f_kota' => self::PUSAT, 'factor' => '1.5'])->assertSessionHas('ok');
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['allow'], 'codes' => 'V2', 'allow_kind' => 'provinsi'])->assertSessionHas('ok');
        // bulk with no target must be refused rather than touching everything
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['active'], 'active_value' => '0'])->assertSessionHas('warn');

        $problem = app(ProblemBuilder::class)->build($p->fresh('overrides'))['problem'];
        $this->assertSame(['V2'], array_column($problem['vehicles'], 'code'));              // V1 deactivated
        $this->assertSame(4.0, $problem['vehicles'][0]['capacity_ton']);
        $this->assertSame([['level' => 'provinsi', 'value' => '']], $problem['vehicles'][0]['regions']);
        $this->assertEqualsCanonicalizing([3.0, 4.5, 4.0], array_column($problem['tps'], 'demand_ton'));  // Pusat ×1.5, Utara untouched

        $base = app(ProblemBuilder::class)->build($this->profile)['problem'];
        $this->assertCount(2, $base['vehicles']);
        $this->assertSame(1.5, $base['vehicles'][1]['capacity_ton']);
        $this->assertSame(1.5, $v->fresh()->capacity_ton);
    }

    public function test_duplicating_a_profile_copies_its_overrides(): void
    {
        $p = $this->duplicateProfile();
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['capacity_ton'], 'codes' => 'V1', 'capacity_value' => '6']);
        $this->post("/profiles/{$p->id}/duplicate");
        $copy = Profile::where('name', 'like', '% (copy)')->first();
        $this->assertSame(1, $copy->overrides()->count());
        $this->assertSame($p->id, $copy->parent_id);
    }

    public function test_scope_filters_and_missing_depot_coordinates(): void
    {
        $b = app(ProblemBuilder::class);
        $r = $b->build($this->profile, ['kecamatan' => ['Senen']]);
        $this->assertSame(['TPS A'], array_column($r['problem']['tps'], 'name'));

        $one = $b->build($this->profile, ['vehicle_ids' => [Vehicle::where('code', 'V1')->value('id')]])['problem'];
        $this->assertCount(2, $one['tps']);                    // only the Pusat TPS that V1 may serve
        $this->assertCount(1, $one['vehicles']);

        $adhoc = $b->build($this->profile, ['tps_ids' => [Tps::where('name', 'TPS C')->value('id')]]);
        $this->assertSame([], $adhoc['problem']['vehicles']);  // no Pusat vehicle may serve a Utara TPS

        $this->depot->update(['lat' => null, 'lon' => null]);
        $none = $b->build($this->profile);
        $this->assertSame([], $none['problem']['vehicles']);
        $this->assertNotEmpty($none['warnings']);

        $this->depot->update(['lat' => -6.18, 'lon' => 106.84]);
        $s1 = $b->build($this->profile, ['max_tps' => 2, 'seed' => 5])['problem']['tps'];
        $s2 = $b->build($this->profile, ['max_tps' => 2, 'seed' => 5])['problem']['tps'];
        $this->assertSame($s1, $s2);                            // sampling is reproducible
    }

    public function test_run_is_queued_per_method_in_fixed_order(): void
    {
        Bus::fake();
        $this->post('/runs', ['profile_id' => $this->profile->id, 'methods' => ['gurobi', 'greedy'], 'mode' => 'all', 'seed' => 1, 'kota' => [self::PUSAT]])->assertRedirect();
        $this->assertSame(['greedy', 'gurobi'], Run::orderBy('id')->pluck('method')->all());
        Bus::assertDispatchedTimes(RunSolverJob::class, 2);
        $this->post('/runs', ['profile_id' => $this->profile->id, 'methods' => ['greedy'], 'mode' => 'vehicle', 'vehicle_code' => 'NOPE', 'seed' => 1])->assertSessionHasErrors('vehicle_code');
    }

    public function test_solver_job_stores_routes_and_pages_show_them(): void
    {
        $stop = ['tps_id' => 1, 'name' => 'TPS A', 'lat' => -6.19, 'lon' => 106.83, 'demand_ton' => 2.0, 'chunk' => [1, 1]];
        $route = ['vehicle_id' => 1, 'vehicle_code' => 'V1', 'trip_no' => 1, 'depot' => ['id' => 1, 'name' => 'Satpel Senen', 'lat' => -6.18, 'lon' => 106.84],
            'endpoint' => ['id' => 1, 'name' => 'Bantargebang', 'lat' => -6.34, 'lon' => 106.99], 'distance_km' => 71.2, 'duration_min' => 90.0, 'load_ton' => 2.0, 'capacity_ton' => 5, 'stops' => [$stop]];
        Http::fake(['*/solve/*' => Http::response(['method' => 'greedy', 'status' => 'feasible', 'distance_total' => 71.2, 'runtime_seconds' => 0.1, 'routes' => [$route], 'unserved' => [],
            'summary' => ['routes' => 1, 'vehicles_used' => 1, 'served_ton' => 2.0, 'unserved_ton' => 0, 'avg_utilization' => 0.4, 'feasible' => true, 'violations' => [], 'complete' => true],
            'meta' => ['nodes' => 1, 'matrix' => ['source' => 'osrm']], 'trace' => []]),
            '*/geometry' => Http::response(['path' => [[-6.18, 106.84], [-6.19, 106.83]]])]);

        $run = Run::create(['batch' => 'abc', 'profile_id' => $this->profile->id, 'method' => 'greedy', 'scope' => ['kota' => [self::PUSAT]], 'options' => []]);
        RunSolverJob::dispatchSync($run->id);
        $run->refresh();
        $this->assertSame('done', $run->status);
        $this->assertSame(1, $run->routes()->count());

        $this->get("/runs/{$run->id}")->assertOk()->assertSee('71.2');
        $this->get('/runs/batch/abc')->assertOk()->assertSee('Greedy');
        $this->get('/routes?q=TPS+A')->assertOk()->assertSee('V1');
        $this->get('/routes?q=zzz')->assertOk()->assertDontSee('Satpel Senen →');
        $rr = $run->routes()->first();
        $this->getJson("/runs/{$run->id}/routes/{$rr->id}/geometry")->assertOk()->assertJsonPath('path.1.0', -6.19);
    }

    public function test_solver_job_records_failure(): void
    {
        Http::fake(['*/solve/*' => Http::response(['detail' => 'OSRM down'], 503)]);
        $run = Run::create(['batch' => 'f', 'profile_id' => $this->profile->id, 'method' => 'lns_sa', 'scope' => [], 'options' => []]);
        RunSolverJob::dispatchSync($run->id);
        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('OSRM down', $run->error);
    }

    public function test_several_attributes_in_one_override_and_repeat_overwrites(): void
    {
        $p = $this->duplicateProfile();
        $other = Depot::create(['name' => 'Satpel Menteng', 'kota' => self::PUSAT, 'kecamatan' => 'Menteng', 'lat' => -6.19, 'lon' => 106.83]);
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['depot_id', 'allow'], 'codes' => 'V1, V2',
            'depot_id' => $other->id, 'allow_kind' => 'kecamatan', 'allow_kecamatan' => 'Koja'])->assertSessionHas('ok');
        $this->assertSame(4, $p->overrides()->count());          // 2 trucks × 2 attributes
        // applying again overwrites the same (truck, attribute) instead of stacking duplicates
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['allow'], 'codes' => 'V1', 'allow_kind' => 'provinsi']);
        $this->assertSame(4, $p->overrides()->count());

        $problem = app(ProblemBuilder::class)->build($p->fresh('overrides'))['problem'];
        $byCode = collect($problem['vehicles'])->keyBy('code');
        $this->assertSame($other->id, $byCode['V1']['depot_id']);
        $this->assertSame('provinsi', $byCode['V1']['regions'][0]['level']);
        $this->assertSame('Koja', $byCode['V2']['regions'][0]['value']);

        $this->get("/profiles/{$p->id}")->assertOk()->assertSee('Satpel Menteng')->assertSee('All of DKI');
        $o = $p->overrides()->first();
        $this->delete("/profiles/{$p->id}/overrides/{$o->id}")->assertSessionHas('ok');
        $this->assertSame(3, $p->overrides()->count());
        // a value-less attribute is refused, nothing written
        $this->post("/profiles/{$p->id}/overrides", ['entity' => 'vehicle', 'attributes' => ['capacity_ton'], 'codes' => 'V1'])->assertSessionHasErrors('capacity_value');
    }

    public function test_fleet_is_spread_evenly_over_the_satpel_of_its_kota(): void
    {
        $other = Depot::create(['name' => 'Satpel Menteng', 'kota' => self::PUSAT, 'kecamatan' => 'Menteng', 'lat' => -6.19, 'lon' => 106.83]);
        Depot::create(['name' => 'Satpel Gambir', 'kota' => self::PUSAT, 'kecamatan' => 'Gambir']);   // no coordinates: gets none
        foreach (range(1, 4) as $i) {
            Vehicle::create(['code' => "X$i", 'type' => 'Tronton', 'capacity_ton' => 10, 'kota' => self::PUSAT]);
        }
        app(FleetService::class)->spreadEvenly(Vehicle::where('kota', self::PUSAT)->get());
        $counts = Vehicle::where('kota', self::PUSAT)->get()->countBy('depot_id');
        $this->assertSame([$this->depot->id => 3, $other->id => 3], $counts->sortKeys()->all());
        $this->assertSame(0, Vehicle::where('kota', self::PUSAT)->whereNull('depot_id')->count());
    }

    public function test_map_pages_and_data(): void
    {
        $route = ['run_id' => 0, 'vehicle_id' => 1, 'vehicle_code' => 'V1', 'trip_no' => 1, 'depot_name' => 'Satpel Senen', 'endpoint_name' => 'Bantargebang',
            'distance_km' => 70, 'duration_min' => 90, 'load_ton' => 2, 'capacity_ton' => 5, 'stops_count' => 1,
            'stops' => [['tps_id' => 1, 'name' => 'TPS A', 'lat' => -6.19, 'lon' => 106.83, 'demand_ton' => 2, 'chunk' => [1, 1]]],
            'depot' => ['id' => $this->depot->id, 'name' => 'Satpel Senen', 'lat' => -6.18, 'lon' => 106.84], 'endpoint' => ['id' => 1, 'name' => 'Bantargebang', 'lat' => -6.34, 'lon' => 106.99]];
        $run = Run::create(['batch' => 'm1', 'profile_id' => $this->profile->id, 'method' => 'greedy', 'status' => 'done', 'distance_km' => 70, 'scope' => [], 'options' => []]);
        $run->routes()->create(array_diff_key($route, ['run_id' => 0]));
        $this->get("/runs/{$run->id}/map")->assertOk();
        $this->get('/runs/batch/m1/map')->assertOk()->assertSee('Greedy');
        $j = $this->getJson("/runs/{$run->id}/map-data")->assertOk()->json();
        $this->assertSame(self::PUSAT, $j['routes'][0]['k']);
        $this->assertSame([-6.18, 106.84], $j['routes'][0]['g'][0]);                  // starts at the depot …
        $this->assertSame([-6.18, 106.84], end($j['routes'][0]['g']));               // … and returns to it
        $this->assertSame(1, $j['missing_geometry']);
    }

    public function test_runs_have_no_time_limits(): void
    {
        Bus::fake();
        $this->post('/runs', ['profile_id' => $this->profile->id, 'methods' => ['lns_sa', 'gurobi'], 'mode' => 'all', 'seed' => 1,
            'cooling_rate' => 0.999, 'end_temp_ratio' => 0.01, 'gurobi_force' => '1', 'time_limit_s' => 30])->assertRedirect();
        [$lns, $mip] = Run::orderBy('id')->get()->all();
        $this->assertSame(['seed' => 1, 'cooling_rate' => 0.999, 'end_temp_ratio' => 0.01], $lns->options);
        $this->assertEquals(['seed' => 1, 'mip_gap' => 0, 'force' => true], $mip->options);   // a stray time_limit_s is ignored
        $this->assertSame('gap ≤ 0% · forced', $mip->settingsLabel());
        Bus::assertDispatched(RunSolverJob::class, fn ($j) => $j->timeout === 0);
        $this->post('/runs', ['profile_id' => $this->profile->id, 'methods' => ['lns_sa'], 'mode' => 'all', 'seed' => 1,
            'cooling_rate' => 1.5])->assertSessionHasErrors('cooling_rate');
    }

    public function test_cancel_queued_and_running_runs(): void
    {
        Http::fake(['*/cancel/*' => Http::response(['ok' => true])]);
        $queued = Run::create(['batch' => 'c1', 'profile_id' => $this->profile->id, 'method' => 'gurobi', 'scope' => [], 'options' => []]);
        $this->post("/runs/{$queued->id}/cancel")->assertSessionHas('ok');
        $this->assertSame('cancelled', $queued->fresh()->status);
        RunSolverJob::dispatchSync($queued->id);                    // the worker skips it
        $this->assertSame('cancelled', $queued->fresh()->status);
        $this->get('/runs/batch/c1')->assertOk()->assertSee('cancelled');
        $this->get("/runs/{$queued->id}")->assertOk()->assertSee('cancelled before it started');

        $running = Run::create(['batch' => 'c1', 'profile_id' => $this->profile->id, 'method' => 'gurobi', 'status' => 'running', 'started_at' => now(), 'scope' => [], 'options' => []]);
        $this->get('/runs/batch/c1')->assertOk()->assertSee('Stop</button>', false);
        $this->post("/runs/{$running->id}/cancel")->assertSessionHas('ok');
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/cancel/run-'.$running->id));
    }

    public function test_solver_job_sends_its_stop_token_and_stores_a_stopped_incumbent(): void
    {
        $route = ['vehicle_id' => 1, 'vehicle_code' => 'V1', 'trip_no' => 1, 'depot' => ['id' => 1, 'name' => 'Satpel Senen', 'lat' => -6.18, 'lon' => 106.84],
            'endpoint' => ['id' => 1, 'name' => 'Bantargebang', 'lat' => -6.34, 'lon' => 106.99], 'distance_km' => 71.2, 'duration_min' => 90.0, 'load_ton' => 2.0, 'capacity_ton' => 5,
            'stops' => [['tps_id' => 1, 'name' => 'TPS A', 'lat' => -6.19, 'lon' => 106.83, 'demand_ton' => 2.0, 'chunk' => [1, 1]]]];
        Http::fake(['*/solve/*' => Http::response(['method' => 'gurobi', 'status' => 'cancelled', 'distance_total' => 71.2, 'runtime_seconds' => 12.5, 'routes' => [$route], 'unserved' => [],
            'summary' => ['routes' => 1, 'vehicles_used' => 1, 'served_ton' => 2.0, 'unserved_ton' => 0, 'avg_utilization' => 0.4, 'feasible' => true, 'violations' => [], 'complete' => true],
            'meta' => ['mip_gap' => 0.12], 'trace' => []]),
            '*/geometry/batch' => Http::response(['paths' => [null]])]);
        $run = Run::create(['batch' => 's1', 'profile_id' => $this->profile->id, 'method' => 'gurobi', 'scope' => ['kota' => [self::PUSAT]], 'options' => ['force' => true]]);
        RunSolverJob::dispatchSync($run->id);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/solve/gurobi') && $req['options']['run_token'] === 'run-'.$run->id && $req['options']['force'] === true);
        $run->refresh();
        $this->assertTrue($run->hasSolution());
        $this->get("/runs/{$run->id}")->assertOk()->assertSee('stopped · has solution')->assertSee('12.00%');
        $this->getJson("/runs/{$run->id}/status")->assertOk()->assertJson(['finished' => true, 'has_routes' => true, 'runtime_seconds' => 12.5]);
    }

    public function test_batch_map_shows_finished_methods_while_others_still_run(): void
    {
        $done = Run::create(['batch' => 'live', 'profile_id' => $this->profile->id, 'method' => 'greedy', 'status' => 'done', 'solver_status' => 'feasible',
            'runtime_seconds' => 0.4, 'distance_km' => 70, 'summary' => ['routes' => 1, 'complete' => true], 'scope' => [], 'options' => []]);
        $mip = Run::create(['batch' => 'live', 'profile_id' => $this->profile->id, 'method' => 'gurobi', 'status' => 'running', 'started_at' => now()->subSeconds(65), 'scope' => [], 'options' => []]);
        $html = $this->get('/runs/batch/live/map')->assertOk()->assertSee('Greedy')->assertSee('Gurobi')->getContent();
        $this->assertMatchesRegularExpression('/data-run="'.$done->id.'"[^>]*data-state="done"/', $html);
        $this->assertStringContainsString('data-state="pending"', $html);
        $this->assertStringContainsString('0.4 s', $html);           // runtime of the finished method
        $j = $this->getJson("/runs/{$mip->id}/status")->assertOk()->json();
        $this->assertFalse($j['finished']);
        $this->assertGreaterThanOrEqual(65, $j['elapsed_seconds']);
        $this->assertStringContainsString('01:0', $j['label']);
    }

    public function test_scale_presets_prefill_the_optimisation_form(): void
    {
        Tps::create(['name' => 'TPS CP', 'lat' => -6.18, 'lon' => 106.87, 'demand_ton' => 1, 'kota' => self::PUSAT, 'kecamatan' => 'Cempaka Putih']);
        $this->get('/runs/create')->assertOk()->assertSee('Small scale')->assertSee('Full scale')->assertDontSee('</strong> applied.', false);
        $html = $this->get('/runs/create?scale=kecil')->assertOk()->assertSee('</strong> applied.', false)->getContent();
        $this->assertStringContainsString('<option selected>Cempaka Putih</option>', $html);
        $this->assertMatchesRegularExpression('/name="max_tps"[^>]*value="8"/', $html);
        $this->assertMatchesRegularExpression('/value="gurobi" checked/', $html);
        $this->assertMatchesRegularExpression('/name="cooling_rate"[^>]*value="0.9998"/', $html);
        $batas = $this->get('/runs/create?scale=batas')->getContent();
        $this->assertMatchesRegularExpression('/value="Kota Adm. Jakarta Pusat" checked/', $batas);
        $this->get('/runs/create?scale=nope')->assertOk()->assertDontSee('</strong> applied.', false);   // unknown preset = empty form
    }

    private function duplicateProfile(): Profile
    {
        $this->post('/profiles', ['name' => 'Skenario', 'from' => $this->profile->id]);

        return Profile::where('name', 'Skenario')->firstOrFail();
    }
}
