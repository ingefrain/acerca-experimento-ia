<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveOrganizationRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PrivacyRequest;
use App\Services\ChargeSummaryQuery;
use App\Services\ClientOperationsQuery;
use App\Services\ClientTimelineService;
use App\Services\OnboardingProgressService;
use App\Services\OperationsMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function index(): View
    {
        return view('admin.organizations.index', [
            'organizations' => Organization::orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.organizations.form', ['organization' => new Organization, 'sellers' => app(\App\Services\CommercialAcquisition::class)->sellers()]);
    }

    public function store(SaveOrganizationRequest $request): RedirectResponse
    {
        $organization = new Organization($request->safe()->except(['intent', 'slug_change_confirmed', 'acquired_by', 'acquisition_type']));
        $organization->forceFill(['created_by' => $request->user()->id] + app(\App\Services\CommercialAcquisition::class)->resolve($request->user(), $request->validated()))->save();

        return redirect()->route('admin.organizations.show', $organization)->with('status', 'Organización creada.');
    }

    public function show(Organization $organization): View
    {
        $section = request()->query('section', 'summary');
        $commercial = auth()->user()->can('commercial-action', 'admin.organizations.show');
        abort_unless(is_string($section) && in_array($section, ['summary', 'access', 'subscription', 'billing', 'followup', 'history', 'privacy'], true), 404);
        abort_if(! $commercial && $section !== 'summary', 403);
        abort_if(auth()->user()->isCommercialExecutive() && $section === 'privacy', 403);
        $operations = [];
        if ($commercial) {
            $clients = app(ClientOperationsQuery::class);
            $organization = $clients->query()->where('organizations.id', $organization->id)->with(['currentSubscription.plan', 'users.latestActivation'])->withCount(['smartLinks', 'microsites', 'menus', 'services', 'staffMembers'])->firstOrFail();
            $operations = [
                'privacyRequests' => auth()->user()->is_super_admin ? PrivacyRequest::where('organization_id', $organization->id)->latest('requested_at')->paginate(10, ['*'], 'privacy_page')->withQueryString() : null,
                'health' => $clients->describe($organization), 'usage' => app(OperationsMetricsService::class)->client($organization),
                'timeline' => app(ClientTimelineService::class)->forOrganization($organization),
                'notes' => $organization->internalNotes()->with('author')->latest('id')->paginate(10, ['*'], 'notes_page')->withQueryString()->fragment('client-notes'),
                'followups' => $organization->followups()->with(['author', 'completedBy'])->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')->orderBy('due_date')->paginate(10, ['*'], 'followups_page')->withQueryString()->fragment('client-followups'),
                'clientCharges' => app(ChargeSummaryQuery::class)->query()->with(['adjustments.creator'])->where('charges.organization_id', $organization->id)->latest('charges.id')->paginate(10, ['*'], 'charges_page')->withQueryString()->fragment('client-charges'),
                'clientPayments' => $organization->payments()->with('creator')->latest('paid_at')->paginate(10, ['*'], 'payments_page')->withQueryString()->fragment('client-payments'),
                'clientSubscriptions' => $organization->subscriptions()->with('plan')->latest('id')->paginate(10, ['*'], 'subscriptions_page')->withQueryString()->fragment('client-commercial'),
                'reactivation' => auth()->user()->is_super_admin ? app(\App\Services\ManualSubscriptionReactivationService::class)->eligibility($organization) : ['eligible' => false, 'reason' => null, 'paid_through' => null],
                'plans' => Plan::where('is_active', true)->with('solutions.commercialSolution')->commercialOrder()->get(),
                'sellers' => auth()->user()->is_super_admin ? app(\App\Services\CommercialAcquisition::class)->sellers() : collect(),
            ];
        }
        $progress = app(OnboardingProgressService::class)->forOrganization($organization);

        return view('admin.organizations.show', compact('organization', 'progress', 'section') + $operations);
    }

    public function edit(Organization $organization): View
    {
        return view('admin.organizations.form', compact('organization'));
    }

    public function correctAcquisition(\App\Http\Requests\CorrectCommercialAcquisitionRequest $request, Organization $organization)
    {
        app(\App\Services\CommercialAcquisition::class)->correct($organization, $request->user(), $request->validated());
        return back()->with('status', 'Atribución comercial corregida y registrada en el historial.');
    }

    public function update(SaveOrganizationRequest $request, Organization $organization): RedirectResponse
    {
        if ($request->input('intent', 'details') === 'slug') {
            $organization->update(['slug' => $request->validated('slug')]);

            return redirect()->route('admin.organizations.edit', $organization)->with('status', 'Dirección pública actualizada.');
        }

        $data = $request->safe()->except(['intent', 'slug_change_confirmed']);
        if (! $request->user()->is_super_admin) {
            unset($data['is_active'], $data['notes']);
        }
        $organization->update($data);

        return redirect()->route('admin.organizations.show', $organization)->with('status', 'Organización actualizada.');
    }
}
