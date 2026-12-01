<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Services\PublicServiceUnavailable;
use App\Services\SubscriptionStatusService;
use Closure;
use Illuminate\Http\Request;

class EnsurePublicBookingAccess
{
    public function handle(Request $request, Closure $next)
    {
        $organization = Organization::with('currentSubscription')->where('slug', $request->route('organizationSlug'))->first();
        if ($organization && ! $organization->is_active) {
            abort(404);
        }
        if ($organization && ! app(SubscriptionStatusService::class)->canAcceptBookings($organization)) {
            return app(PublicServiceUnavailable::class)->response('Las reservas no están disponibles temporalmente.');
        }

        return $next($request);
    }
}
