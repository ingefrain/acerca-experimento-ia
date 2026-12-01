<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class HideExperimentalLoyaltyDemo
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('admin.loyalty.requests.demo')) {
            $connection = config('database.connections.'.config('database.default'), []);
            abort_unless(app()->environment('local') && config('loyalty.demo_requests.enabled')
                && ($connection['driver'] ?? null) === 'pgsql'
                && ($connection['database'] ?? null) === 'acerca_loyalty_dev'
                && ($connection['host'] ?? null) === '127.0.0.1'
                && (string) ($connection['port'] ?? '') === '5432'
                && ($connection['username'] ?? null) === 'acerca_loyalty_dev'
                && empty($connection['url']) && empty($connection['read']) && empty($connection['write']), 404);
        }

        return $next($request);
    }
}
