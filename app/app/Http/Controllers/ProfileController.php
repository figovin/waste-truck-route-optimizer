<?php

namespace App\Http\Controllers;

use App\Models\Depot;
use App\Models\EndPoint;
use App\Models\Profile;
use App\Models\ProfileOverride;
use App\Models\Tps;
use App\Models\Vehicle;
use App\Services\ProblemBuilder;
use App\Services\PythonApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    private const MAX_OVERRIDES = 5000;

    public function index()
    {
        return view('profiles.index', [
            'profiles' => Profile::withCount(['overrides', 'runs'])->with('parent')->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'name' => ['required', 'string', 'max:120', 'unique:profiles,name'], 'description' => ['nullable', 'string', 'max:2000'],
            'from' => ['nullable', 'exists:profiles,id'],
        ]);
        $parent = Profile::find($data['from'] ?? null) ?? Profile::where('is_default', true)->first();

        return redirect()->route('profiles.show', $this->copy($parent, $data['name'], $data['description'] ?? null))
            ->with('ok', 'Preset created. Change its settings or add overrides below.');
    }

    public function duplicate(Profile $profile)
    {
        $name = $profile->name.' (copy)';
        for ($i = 2; Profile::where('name', $name)->exists(); $i++) {
            $name = "{$profile->name} (copy $i)";
        }

        return redirect()->route('profiles.show', $this->copy($profile, $name, $profile->description))->with('ok', 'Preset duplicated.');
    }

    public function show(Profile $profile, ProblemBuilder $builder, PythonApi $api)
    {
        $profile->load('parent');
        $groups = $profile->overrides()->selectRaw('entity, attribute, count(*) as n')->groupBy('entity', 'attribute')->get();
        $sample = $profile->overrides()
            ->when(request('ov_q'), function ($q, $term) {
                $vIds = Vehicle::where('code', 'like', "%$term%")->pluck('id');
                $tIds = Tps::where('name', 'like', "%$term%")->pluck('id');
                $q->where(fn ($w) => $w->where(fn ($x) => $x->where('entity', 'vehicle')->whereIn('entity_id', $vIds))
                    ->orWhere(fn ($x) => $x->where('entity', 'tps')->whereIn('entity_id', $tIds)));
            })
            ->orderBy('entity')->orderBy('entity_id')->orderBy('attribute')->paginate(15, ['*'], 'ov_page')->withQueryString();
        $names = [
            'vehicle' => Vehicle::whereIn('id', $sample->getCollection()->where('entity', 'vehicle')->pluck('entity_id'))->pluck('code', 'id'),
            'tps' => Tps::whereIn('id', $sample->getCollection()->where('entity', 'tps')->pluck('entity_id'))->pluck('name', 'id'),
            'depot' => Depot::pluck('name', 'id'), 'endpoint' => EndPoint::pluck('name', 'id'),
        ];

        $feasibility = $feasError = null;
        try {
            $feasibility = $api->feasibility($builder->build($profile)['problem']);
        } catch (\Throwable $e) {
            $feasError = $e->getMessage();
        }

        return view('profiles.show', [
            'profile' => $profile, 'groups' => $groups, 'sample' => $sample, 'names' => $names,
            'feasibility' => $feasibility, 'feasError' => $feasError,
            'types' => array_keys(config('fleet.types')), 'kotas' => array_keys(config('fleet.satpel')),
            'depots' => Depot::orderBy('name')->get(['id', 'name']), 'endpoints' => EndPoint::all(),
            'kecList' => Tps::distinct()->orderBy('kecamatan')->pluck('kecamatan'),
            'runs' => $profile->runs()->latest()->limit(5)->get(),
        ]);
    }

    public function update(Request $r, Profile $profile)
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:120', 'unique:profiles,name,'.$profile->id], 'description' => ['nullable', 'string', 'max:2000'],
            'trips_per_vehicle' => ['required', 'integer', 'between:1,10'],
            'split_chunk_ton' => ['required', 'numeric', 'gt:0', 'max:50'],
        ]);
        $profile->update([
            'name' => $d['name'], 'description' => $d['description'] ?? null,
            'settings' => [
                'trips_per_vehicle' => (int) $d['trips_per_vehicle'], 'split_demand' => $r->boolean('split_demand'),
                'split_chunk_ton' => (float) $d['split_chunk_ton'], 'split_auto' => $r->boolean('split_auto'),
            ],
        ]);

        return back()->with('ok', 'Preset settings saved.');
    }

    public function destroy(Profile $profile)
    {
        if ($profile->is_default) {
            return back()->with('warn', 'The Default preset cannot be deleted.');
        }
        $profile->delete();

        return redirect()->route('profiles.index')->with('ok', 'Preset deleted.');
    }

    /** Add overrides. Targets are chosen either explicitly (codes / ids) or by a filter (bulk). */
    /**
     * Add overrides. Several attributes can be set in one go on the same targets (e.g. depot +
     * wilayah layanan for a group of trucks). Repeating a submit just overwrites the same
     * (entity, attribute) pair; different attributes stack.
     */
    public function addOverride(Request $r, Profile $profile)
    {
        $r->validate(['entity' => ['required', 'in:vehicle,tps'], 'attributes' => ['required', 'array', 'min:1'], 'attributes.*' => ['string']]);
        $ids = $r->entity === 'vehicle' ? $this->vehicleTargets($r) : $this->tpsTargets($r);
        if (! $ids) {
            return back()->withInput()->with('warn', 'Nothing matches the chosen target (enter codes/IDs or at least one filter).');
        }

        $rows = [];
        foreach (array_unique($r->input('attributes')) as $attr) {
            $value = $r->entity === 'vehicle' ? $this->vehicleValue($r, $attr) : null;
            foreach ($ids as $id => $current) {
                $v = $r->entity === 'vehicle' ? $value : $this->tpsValue($r, $attr, $current);
                if ($v === null) {
                    return back()->withInput()->with('warn', "No value given for '{$this->label($attr)}'.");
                }
                $rows[] = ['profile_id' => $profile->id, 'entity' => $r->entity, 'entity_id' => $id, 'attribute' => $attr, 'value' => json_encode($v)];
            }
        }
        if ($profile->overrides()->count() + count($rows) > self::MAX_OVERRIDES * 2) {
            return back()->with('warn', 'Too many overrides.');
        }
        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 300) as $chunk) {
                DB::table('profile_overrides')->upsert($chunk, ['profile_id', 'entity', 'entity_id', 'attribute'], ['value']);
            }
        });
        $labels = collect($r->input('attributes'))->unique()->map(fn ($a) => $this->label($a))->implode(', ');

        return back()->with('ok', count($ids).' '.($r->entity === 'vehicle' ? 'vehicles' : 'TPS')." overridden ($labels).");
    }

    public function clearOverrides(Request $r, Profile $profile)
    {
        $profile->overrides()->when($r->entity, fn ($q, $v) => $q->where('entity', $v))
            ->when($r->attribute, fn ($q, $v) => $q->where('attribute', $v))->delete();

        return back()->with('ok', 'Overrides deleted.');
    }

    public function deleteOverride(Profile $profile, ProfileOverride $override)
    {
        abort_unless($override->profile_id === $profile->id, 404);
        $override->delete();

        return back()->with('ok', 'Override deleted.');
    }

    public static function attributeLabels(): array
    {
        return ['capacity_ton' => 'Capacity', 'active' => 'Active/inactive', 'depot_id' => 'Depot', 'allow' => 'Service area',
            'endpoint_ids' => 'End points', 'demand_ton' => 'Waste'];
    }

    private function label(string $attr): string
    {
        return self::attributeLabels()[$attr] ?? $attr;
    }

    /** @return array<int, null> vehicle ids as keys */
    private function vehicleTargets(Request $r): array
    {
        $q = Vehicle::query();
        if ($r->filled('codes')) {
            $q->whereIn('code', preg_split('/[\s,;]+/', $r->codes, -1, PREG_SPLIT_NO_EMPTY));
        } elseif ($r->f_type || $r->f_kota || $r->f_depot) {
            $q->when($r->f_type, fn ($x, $v) => $x->where('type', $v))->when($r->f_kota, fn ($x, $v) => $x->where('kota', $v))
                ->when($r->f_depot, fn ($x, $v) => $x->where('depot_id', $v));
        } else {
            return []; // refuse "everything" by accident
        }

        return array_fill_keys($q->pluck('id')->all(), null);
    }

    private function vehicleValue(Request $r, string $attr): mixed
    {
        switch ($attr) {
            case 'capacity_ton':
                return (float) $r->validate(['capacity_value' => ['required', 'numeric', 'gt:0', 'max:100']])['capacity_value'];
            case 'active':
                return $r->input('active_value') === '1';
            case 'depot_id':
                return (int) $r->validate(['depot_id' => ['required', 'exists:depots,id']])['depot_id'];
            case 'endpoint_ids':
                $v = array_map('intval', (array) $r->input('endpoint_allow', []));

                return $v ?: null;
            case 'allow':
                $regions = match ($r->input('allow_kind')) {
                    'provinsi' => [['level' => 'provinsi', 'value' => '']],
                    'kota' => array_map(fn ($k) => ['level' => 'kota', 'value' => $k], (array) $r->input('allow_kota', [])),
                    'kecamatan' => array_map(fn ($k) => ['level' => 'kecamatan', 'value' => trim($k)],
                        preg_split('/[\n,;]+/', (string) $r->input('allow_kecamatan'), -1, PREG_SPLIT_NO_EMPTY)),
                    default => [],
                };

                return $regions ? ['regions' => $regions, 'tps_ids' => []] : null;
            default:
                abort(422, 'Unknown attribute');
        }
    }

    /** @return array<int, float> tps id => current demand */
    private function tpsTargets(Request $r): array
    {
        $q = Tps::query();
        if ($r->filled('ids')) {
            $q->whereIn('id', preg_split('/[\s,;]+/', $r->ids, -1, PREG_SPLIT_NO_EMPTY));
        } elseif ($r->f_kota || $r->f_kecamatan) {
            $q->when($r->f_kota, fn ($x, $v) => $x->where('kota', $v))->when($r->f_kecamatan, fn ($x, $v) => $x->where('kecamatan', $v));
        } else {
            return [];
        }

        return $q->pluck('demand_ton', 'id')->map(fn ($d) => (float) $d)->all();
    }

    private function tpsValue(Request $r, string $attr, float $demand): mixed
    {
        if ($attr === 'active') {
            return $r->input('active_value') === '1';
        }
        if ($attr === 'demand_ton') {
            if (is_numeric($r->input('factor')) && (float) $r->input('factor') > 0) {
                return round($demand * (float) $r->input('factor'), 3);
            }
            if (is_numeric($r->input('demand_value')) && (float) $r->input('demand_value') >= 0) {
                return (float) $r->input('demand_value');
            }

            return null;
        }
        abort(422, 'Unknown attribute');
    }

    private function copy(Profile $from, string $name, ?string $desc): Profile
    {
        return DB::transaction(function () use ($from, $name, $desc) {
            $p = Profile::create(['name' => $name, 'description' => $desc, 'parent_id' => $from->id, 'settings' => $from->settings]);
            $from->overrides()->get()->chunk(500)->each(fn ($c) => DB::table('profile_overrides')->insert(
                $c->map(fn ($o) => ['profile_id' => $p->id, 'entity' => $o->entity, 'entity_id' => $o->entity_id,
                    'attribute' => $o->attribute, 'value' => json_encode($o->value)])->all()));

            return $p;
        });
    }
}
