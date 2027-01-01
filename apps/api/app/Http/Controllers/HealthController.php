<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'postgres' => fn () => DB::connection()->getDriverName() === 'pgsql'
                && DB::selectOne('select 1 as ok')->ok === 1,
            'redis' => fn () => (bool) Redis::ping(),
        ];

        $results = [];
        foreach ($checks as $name => $check) {
            try {
                $results[$name] = $check();
            } catch (Throwable) {
                $results[$name] = false;
            }
        }

        $ok = ! in_array(false, $results, true);

        return response()->json(['data' => [
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => $results,
        ]], $ok ? 200 : 503);
    }
}
