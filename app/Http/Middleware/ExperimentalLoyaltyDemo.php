<?php

namespace App\Http\Middleware;

use App\Services\LoyaltyRequestDemo;
use Closure;
use Illuminate\Http\Request;

class ExperimentalLoyaltyDemo
{
    public function handle(Request $request, Closure $next)
    {
        $organization = filter_var($request->input('organization_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customer = filter_var($request->input('customer_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actor = $request->user()?->fresh();
        if ($actor && ! $actor->is_super_admin) {
            // Match the session selection and fallback used by SetOrganizationContext.
            $memberships = $actor->organizations()->wherePivot('is_active', true)->orderBy('organizations.id')->get();
            $selected = $memberships->firstWhere('id', $request->session()->get('organization_id')) ?? $memberships->first();
            abort_unless($selected && $selected->id === $organization, 404);
        }
        abort_unless($actor && $organization && $customer
            && app(LoyaltyRequestDemo::class)->customers($actor, $organization)->contains('id', $customer), 404);

        return $next($request);
    }
}
