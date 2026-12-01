<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ClientBillingPortal;
use App\Services\OnboardingProgressService;
use App\Services\OperationsMetricsService;
use App\Tenancy\OrganizationContext;
use App\Models\SupportRequest;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __invoke(OrganizationContext $context, OnboardingProgressService $progress, ClientBillingPortal $billing)
    {
        if ($context->user->isCommercialExecutive()) {
            return redirect()->route('admin.clients.index');
        }
        $internal = $context->user->is_super_admin;
        if ($internal) {
            $operations = app(OperationsMetricsService::class)->dashboard();

            return view('admin.operations.dashboard', ['operations' => $operations, 'counts' => $operations['counts']]);
        }
        $organization = $context->organization?->load('currentSubscription.plan');

        abort_unless($organization, 403);
        $filters = request()->validate(['month'=>['nullable','date_format:Y-m'], 'day'=>['nullable','date_format:Y-m-d']]);
        $agenda = \Illuminate\Support\Facades\Gate::allows('contracted-module', 'appointments');
        $agendaData = $agenda ? app(\App\Services\ClientDashboardAgenda::class)->forOrganization($organization, $filters) : null;
        $loyaltyQuickAccess = null;
        if (\Illuminate\Support\Facades\Gate::allows('contracted-module', 'loyalty')
            && \Illuminate\Support\Facades\Gate::allows('viewAny', \App\Models\LoyaltyCustomer::class)) {
            $pending = app(\App\Services\LoyaltyPendingRequests::class)->ids($organization->id);
            $loyaltyQuickAccess = count($pending['visits']) + count($pending['bindings']);
        }
        $setupProgress = $progress->forOrganization($organization, $agendaData ? ['agenda'=>$agendaData['setup']] : null);

        return view('admin.dashboard', [
            'loyaltyQuickAccess' => $loyaltyQuickAccess,
            'organization'=>$organization,
            'financial'=>$billing->dashboard($organization),
            'progress'=>$setupProgress,
            'readiness'=>$progress->clientReadiness($organization, $setupProgress,
                Gate::allows('operate'), Gate::allows('viewAny', SupportRequest::class),
                app(\App\Services\PrivacyAccess::class)->canManage($organization)),
            'agenda'=>$agendaData,
            'loyaltyCustomerCount'=>\Illuminate\Support\Facades\Gate::allows('contracted-module','loyalty') ? $organization->loyaltyCustomers()->where('is_active',true)->count() : null,
            'recentLeads'=>\Illuminate\Support\Facades\Gate::allows('contracted-module','leads') ? $organization->leads()->where('status','new')->latest()->limit(3)->get() : collect(),
            'smartLinkCount'=>\Illuminate\Support\Facades\Gate::allows('contracted-module','smart-links') ? $organization->smartLinks()->where('is_active',true)->count() : null,
        ]);
    }
}
