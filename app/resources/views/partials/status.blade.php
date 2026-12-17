@php
    $solver = [
        'optimal' => ['optimal ✓', 'badge-green'],
        'time_limit' => ['time limit · has solution', 'badge-orange'],
        'time_limit_no_solution' => ['time limit · no solution', 'badge-red'],
        'too_large' => ['too large for MILP', 'badge-red'],
        'infeasible' => ['infeasible', 'badge-red'],
        'cancelled' => ($run->summary['routes'] ?? 0) > 0 ? ['stopped · has solution', 'badge-orange'] : ['stopped · no solution', 'badge-red'],
        'memory_limit' => ($run->summary['routes'] ?? 0) > 0 ? ['memory limit · has solution', 'badge-orange'] : ['memory limit · no solution', 'badge-red'],
    ][$run->solver_status] ?? null;
    $noSolution = ! $run->hasSolution();
@endphp
@switch($run->status)
    @case('done')
        @if ($solver)<span class="badge {{ $solver[1] }}">{{ $solver[0] }}</span>@else<span class="badge badge-green">done</span>@endif
        @if (! $noSolution && ($run->summary['complete'] ?? true) === false) <span class="badge badge-orange">not all served</span> @endif @break
    @case('running') <span class="badge badge-blue">running</span> @break
    @case('failed') <span class="badge badge-red">failed</span> @break
    @case('cancelled') <span class="badge badge-gray">cancelled</span> @break
    @default <span class="badge badge-gray">queued</span>
@endswitch
