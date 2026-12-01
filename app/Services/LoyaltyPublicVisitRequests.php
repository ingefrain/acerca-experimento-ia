<?php

namespace App\Services;

use App\Models\LoyaltyConsumerDevice;
use App\Models\LoyaltySelfServicePortal;
use App\Models\LoyaltyVisitRequest;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class LoyaltyPublicVisitRequests
{
    public function identity(string $code, string $token): LoyaltyConsumerDevice
    {
        $device = app(LoyaltyConsumerDevices::class)->recognize($code, $token);
        abort_unless($device, 403);
        $notice = app(LoyaltyBindings::class)->notice(Organization::findOrFail($device->organization_id));
        abort_unless(app(LoyaltyBindings::class)->sameEvidence($device->binding->privacy_evidence, $notice), 403);

        return $device;
    }

    public function create(string $code, string $token, string $key): LoyaltyVisitRequest
    {
        return DB::transaction(function () use ($code, $token, $key) {
            $portal = LoyaltySelfServicePortal::where('code', $code)->firstOrFail();
            // Same lock order as device revocation and the existing visit service.
            Organization::whereKey($portal->organization_id)->lockForUpdate()->firstOrFail();
            $device = $this->identity($code, $token); // Revalidate AFTER acquiring the lock.

            return app(LoyaltyVisitRequests::class)->createForVerifiedCustomer($device->organization_id, $device->customer, $key);
        }, 3);
    }

    public function current(LoyaltyConsumerDevice $device, ?int $id = null): ?array
    {
        $query = LoyaltyVisitRequest::where('organization_id', $device->organization_id)->where('loyalty_customer_id', $device->loyalty_customer_id);
        $request = $id === null ? $query->latest('id')->first() : $query->findOrFail($id);
        if (! $request) {
            return null;
        }
        // Read-only projection. Approval independently enforces the server deadline.
        $status = $request->status === 'pending' && $request->expires_at->lte(now()) ? 'expired' : $request->status;

        return ['id' => $request->id, 'status' => $status, 'expires_at' => $request->expires_at];
    }
}
