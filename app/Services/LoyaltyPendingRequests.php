<?php

namespace App\Services;

use App\Models\LoyaltyBinding;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyVisitRequest;
use Illuminate\Support\Facades\Gate;

class LoyaltyPendingRequests
{
    public function ids(int $organization): array
    {
        // The caller has already resolved and authorized the organization.
        return [
            'visits' => LoyaltyVisitRequest::where('organization_id', $organization)->where('status', 'pending')->where('expires_at', '>', now())->orderBy('id')->pluck('id')->all(),
            'bindings' => Gate::allows('create', LoyaltyCustomer::class)
                ? LoyaltyBinding::where('organization_id', $organization)->where('status', 'pending')->where('expires_at', '>', now())->orderBy('id')->pluck('id')->all() : [],
        ];
    }
}
