<?php

namespace App\Services;

use App\Models\SmartLink;
use Illuminate\Support\Facades\DB;

class SmartLinkCodeService
{
    public function next(): string
    {
        $maximum = 0;

        foreach (SmartLink::withoutGlobalScope('tenant')->where('code', 'like', 'A%')->pluck('code') as $code) {
            if (preg_match('/^A(\d+)$/', $code, $matches)) {
                $maximum = max($maximum, (int) $matches[1]);
            }
        }

        return 'A'.str_pad((string) ($maximum + 1), 4, '0', STR_PAD_LEFT);
    }

    public function locked(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(8373041)');
            }

            return $callback();
        });
    }
}
