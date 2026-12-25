<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

/**
 * TASK-183: machine-readable health probe for monitoring.
 * Returns 200 when every dependency is reachable, 503 otherwise.
 * Never leaks credentials, paths or stack traces — only boolean status.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->guard(function () {
                return DB::selectOne('select 1 as ok')?->ok === 1;
            }),
            'redis' => $this->guard(function () {
                return Redis::connection()->ping() !== false;
            }),
            'storage' => $this->guard(function () {
                $probe = 'framework/health-probe.tmp';
                if (! Storage::disk('local')->put($probe, 'ping')) {
                    return false;
                }
                $read = Storage::disk('local')->get($probe);
                Storage::disk('local')->delete($probe);

                return $read === 'ping';
            }),
            'queue' => $this->guard(function () {
                // Reaching the broker is enough for the probe; depth is
                // reported as a plain count, never as an error object.
                return is_int(Queue::size('default'));
            }),
        ];

        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }

    private function guard(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (\Throwable) {
            return false;
        }
    }
}
