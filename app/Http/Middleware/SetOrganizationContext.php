<?php

namespace App\Http\Middleware;

use App\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetOrganizationContext
{
    public function handle(Request $request, Closure $next)
    {
        $context = app(OrganizationContext::class);
        $context->clear();
        $user = $request->user();
        $user?->refresh();
        if (! $user?->is_active || $user->activation_pending) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }
        $context->user = $user;
        if ($user->isCommercialExecutive()) {
            if ($request->routeIs('admin.home')) {
                $context->clear();
                return redirect()->route('admin.clients.index')->header('Cache-Control', 'no-store, private');
            }
            abort_unless(\App\Services\CommercialAccess::allows($user, $request->route()->getName()), 403);
            $context->commercialAccess = true;
        } elseif (! $user->is_super_admin) {
            // Resolve memberships before enabling the tenant scope, every request.
            $organizations = $user->organizations()->wherePivot('is_active', true)->orderBy('organizations.id')->get();
            $context->organization = $organizations->firstWhere('id', $request->session()->get('organization_id')) ?? $organizations->first();
            abort_unless($context->organization || $request->routeIs('admin.privacy.*'), 403, 'No tienes acceso activo a una organización. Contacta a ACERCA.');
            $context->role = $context->organization?->pivot->role;
            $request->session()->put('organization_id', $context->id());
        }
        $context->enabled = true;
        try {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        } finally {
            $context->clear();
        }
    }
}
