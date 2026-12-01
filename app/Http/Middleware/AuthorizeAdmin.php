<?php

namespace App\Http\Middleware;

use App\Models\Appointment;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\Service;
use App\Models\SmartLink;
use App\Models\StaffMember;
use App\Services\ContractedModules;
use App\Services\PrivacyAccess;
use App\Services\SubscriptionStatusService;
use App\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuthorizeAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $context = app(OrganizationContext::class);
        \Illuminate\Support\Facades\View::share('historicalReadOnly', false);
        $name = $request->route()->getName();
        if ($request->routeIs('admin.labor.*')) {
            abort_unless(\App\Attendance\LaborPolicy::enabled(), 404);
            abort_unless(app(\App\Attendance\LaborPolicy::class)->enter($request->user(), $context->organization), 403);
            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            return $response;
        }
        if ($request->routeIs('admin.employee-access.*')) {
            abort_unless(\App\Attendance\EmployeeAccessFeature::enabled(), 404);
            abort_unless(app(\App\Attendance\EmployeeAccess::class)->canManage($request->user(), $context->organization), 403);
            $response = $next($request);
            $response->headers->set('Referrer-Policy', 'no-referrer');
            return $response;
        }
        if ($request->user()->isCommercialExecutive()) {
            Gate::authorize('commercial-action', $name);
            return $next($request);
        }
        if ($request->routeIs('admin.support.*')) {
            Gate::authorize('viewAny', \App\Models\SupportRequest::class);
            return $next($request);
        }
        if ($request->routeIs('admin.cards.*')) { Gate::authorize('internal'); return $next($request); }
        if ($name === 'admin.account.commercial-invitations') {
            Gate::authorize('internal');
            return $next($request);
        }
        if ($name === 'admin.organizations.acquisition') {
            Gate::authorize('internal');
            return $next($request);
        }
        if ($request->routeIs('admin.privacy.*', 'admin.subscription-cancellation')) {
            return $next($request);
        }
        if ($request->routeIs('admin.activity.*', 'admin.settings', 'admin.legal.*', 'admin.privacy-management.index', 'admin.commercial-solutions.*')) {
            Gate::authorize('internal');

            return $next($request);
        }
        if ($request->routeIs('admin.organization-privacy.*')) {
            app(PrivacyAccess::class)->authorize($request->route('organization'));

            return $next($request);
        }
        if ($request->routeIs('admin.privacy-management.update')) {
            abort_unless($context->user->is_super_admin || $context->role === 'organization_admin', 403);

            return $next($request);
        }

        if (in_array($name, ['admin.context', 'admin.account', 'admin.subscription', 'admin.client-checkout.store',
            'admin.client-checkout.return', 'admin.trial.select', 'admin.trial.offer', 'admin.trial.order.review', 'admin.trial.order.store', 'admin.welcome.show', 'admin.welcome.complete'], true)) {
            return $next($request);
        }
        if (! $context->user->is_super_admin) {
            if (app(SubscriptionStatusService::class)->status($context->organization) === 'suspended'
                && ! ($request->isMethodSafe() && $request->routeIs('*.index', '*.show', '*.calendar', 'admin.loyalty.customers.show'))) {
                return response()->view('admin.saas.blocked', ['message' => app(SubscriptionStatusService::class)->message($context->organization)], 403);
            }
            if ($request->has('organization_id') && (! $request->isMethodSafe() || $request->filled('organization_id'))) {
                abort_unless(is_scalar($request->input('organization_id')) && (string) $request->input('organization_id') === (string) $context->id(), 403, 'Organización no autorizada.');
            }
        }
        if (in_array($name, ['admin.dashboard', 'admin.home'], true)) {
            return $next($request);
        }
        if ($request->routeIs('admin.my-business.*')) {
            if ($context->user->is_super_admin) {
                return redirect()->route('admin.clients.index');
            }
            Gate::authorize($request->isMethodSafe() ? 'view' : 'update', $context->organization);

            return $next($request);
        }
        if ($request->routeIs('admin.mercadopago.*', 'admin.billing.*', 'admin.plans.*', 'admin.subscriptions.*', 'admin.charges.*', 'admin.payments.*', 'admin.clients.*', 'admin.operations.*')) {
            Gate::authorize('internal');

            return $next($request);
        }
        if ($request->routeIs('admin.members.*')) {
            Gate::authorize('manageUsers', $request->route('organization'));

            return $next($request);
        }
        $resources = [
            'loyalty' => [\App\Models\LoyaltyProgram::class, 'loyaltyProgram'],
            'organizations' => [Organization::class, 'organization'], 'smart-links' => [SmartLink::class, 'smartLink'],
            'microsites' => [Microsite::class, 'microsite'], 'menus' => [Menu::class, 'menu'], 'leads' => [Lead::class, 'lead'],
            'services' => [Service::class, 'service'], 'staff' => [StaffMember::class, 'staff'], 'appointments' => [Appointment::class, 'appointment'],
        ];
        foreach ($resources as $prefix => [$class, $parameter]) {
            if (! $request->routeIs('admin.'.$prefix.'.*')) {
                continue;
            }
            if (isset(ContractedModules::SOLUTIONS[$prefix])) {
                $historyRead = $request->isMethodSafe() && $request->routeIs('*.index', '*.show', '*.calendar', 'admin.loyalty.customers.show');
                abort_unless(Gate::allows('contracted-module', $prefix)
                    || ($historyRead && app(ContractedModules::class)->canReadHistory($request->user(), $prefix)), 403);
                if (! Gate::allows('contracted-module', $prefix)) {
                    \Illuminate\Support\Facades\View::share('historicalReadOnly', true);
                }
            }
            if ($request->routeIs('admin.loyalty.configuration', 'admin.loyalty.configuration.save', 'admin.loyalty.configuration.logo') && ! $context->user->is_super_admin) {
                Gate::authorize('update', $context->organization);
            }
            $resource = $request->route($parameter);
            if ($resource !== null && ! $resource instanceof $class) {
                $resource = $class::findOrFail($resource);
            }
            if ($prefix === 'microsites' && $resource?->kind !== 'product' && $resource && ! $context->user->is_super_admin) {
                $solutions = app(\App\Services\OnboardingProgressService::class)->contractedSolutions($context->organization);
                $historicalMicrosite = $request->routeIs('*.show') && app(ContractedModules::class)->canReadHistory($request->user(), 'microsite');
                abort_unless(array_key_exists('microsite', $solutions) || $historicalMicrosite, 403);
            }
            $writing = ! $request->isMethodSafe() || $request->routeIs('*.create', '*.edit', '*.next-code');
            Gate::authorize($writing ? ($resource ? 'update' : 'create') : ($resource ? 'view' : 'viewAny'), $resource ?? $class);

            return $next($request);
        }
        abort(403, 'Ruta administrativa sin autorización definida.');
    }
}
