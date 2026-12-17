<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Thin client for the FastAPI solver service. */
class PythonApi
{
    private function http(int $timeout = 30): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.python_api.url'), '/'))->acceptJson()->timeout($timeout);
    }

    public function health(): ?array
    {
        try {
            $r = $this->http(3)->get('/health');

            return $r->successful() ? $r->json() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function solve(string $method, array $problem, array $options): array
    {
        // Solvers have no time limit (Gurobi until optimal, LNS-SA until T_end), so wait indefinitely.
        $r = $this->http(0)->post("/solve/$method", ['problem' => $problem, 'options' => $options]);
        if (! $r->successful()) {
            throw new RuntimeException($this->errorMessage($r));
        }

        return $r->json();
    }

    /** Ask the solver API to stop the run with this token (it reports its best solution so far). */
    public function cancel(string $token): void
    {
        $r = $this->http(5)->post('/cancel/'.rawurlencode($token));
        if (! $r->successful()) {
            throw new RuntimeException($this->errorMessage($r));
        }
    }

    public function feasibility(array $problem): array
    {
        $r = $this->http(60)->post('/feasibility', $problem);
        if (! $r->successful()) {
            throw new RuntimeException($this->errorMessage($r));
        }

        return $r->json();
    }

    /** @param  array<int, array{0: float, 1: float}>  $points  [lat, lon] in visiting order */
    public function geometry(array $points): array
    {
        $r = $this->http(60)->post('/geometry', ['points' => $points]);
        if (! $r->successful()) {
            throw new RuntimeException($this->errorMessage($r));
        }

        return $r->json('path');
    }

    /**
     * @param  array<int, array<int, array{0: float, 1: float}>>  $routes
     * @return array<int, array|null>
     */
    public function geometryBatch(array $routes): array
    {
        $r = $this->http(300)->post('/geometry/batch', ['routes' => $routes, 'overview' => 'simplified']);
        if (! $r->successful()) {
            throw new RuntimeException($this->errorMessage($r));
        }

        return $r->json('paths');
    }

    private function errorMessage($r): string
    {
        $detail = $r->json('detail');

        return 'Solver API '.$r->status().': '.(is_string($detail) ? $detail : substr($r->body(), 0, 500));
    }
}
