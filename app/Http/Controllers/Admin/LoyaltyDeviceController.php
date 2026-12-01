<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyCustomer;
use App\Services\LoyaltyConsumerDevices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LoyaltyDeviceController extends Controller
{
    public function revoke(Request $r, int $customer, int $device, LoyaltyConsumerDevices $devices)
    {
        $owner = LoyaltyCustomer::findOrFail($customer);
        Gate::authorize('manageState', $owner);
        $r->validate(['confirmed' => ['required', 'accepted']]);
        $devices->revoke($owner->organization_id, $customer, $device, $r->user());

        return back()->with('success', 'Acceso del dispositivo revocado. La tarjeta se conserva.');
    }
}
