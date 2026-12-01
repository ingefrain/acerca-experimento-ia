<?php

namespace App\Services;

use App\Models\Organization;
use Closure;
use Illuminate\Support\Facades\DB;

class AgendaTransaction
{
    public function run(int $organizationId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($organizationId, $callback) {
            // One existing row serializes ALL agenda writes for this organization,
            // including the first booking, configuration changes and reactivation.
            $organization = Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();

            return $callback($organization);
        }, 3);
    }
}
