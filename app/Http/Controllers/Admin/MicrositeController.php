<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveMicrositeRequest;
use App\Models\Branch;
use App\Models\Microsite;
use App\Models\Organization;
use App\Services\MicrositeImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MicrositeController extends Controller
{
    public function index(): View
    {
        $organization = app(\App\Tenancy\OrganizationContext::class)->organization;
        return view('admin.microsites.index', [
            'productCapacity' => $organization ? app(\App\Services\ProductSheetCapacity::class)->summary($organization) : null,
            'canCreateMicrosite' => ! $organization || app(\App\Services\SubscriptionStatusService::class)->canUseSolution($organization, 'microsite'),
            'microsites' => Microsite::with(['organization', 'branch'])->orderBy('title')->paginate(20),
        ] + $this->privacyPresentation($organization));
    }

    public function create(): View
    {
        $organization = app(\App\Tenancy\OrganizationContext::class)->organization;
        $solutions = $organization ? app(\App\Services\OnboardingProgressService::class)->contractedSolutions($organization) : [];
        $default = $organization && ! array_key_exists('microsite', $solutions) ? 'product' : 'standard';

        return $this->form(new Microsite(['kind' => request('kind', $default)]));
    }

    public function store(SaveMicrositeRequest $request, MicrositeImageService $images): RedirectResponse
    {
        $data = $request->validated();
        $microsite = new Microsite(\Illuminate\Support\Arr::except($data, ['photos', 'remove_photos', 'logo', 'cover']));
        $images->update($microsite, $data, $request);

        return redirect()->route('admin.microsites.show', $microsite)->with('status', 'Micrositio creado.');
    }

    public function show(Microsite $microsite): View
    {
        $microsite->load(['organization', 'branch', 'links' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')]);

        $agendaUrl = auth()->user()->can('operate')
            && app(\App\Services\SubscriptionStatusService::class)->canUseSolution($microsite->organization, 'appointments')
            ? route('booking.show', ['organizationSlug' => $microsite->organization->slug]) : null;

        return view('admin.microsites.show', compact('microsite', 'agendaUrl')
            + $this->privacyPresentation($microsite->kind === 'product' ? $microsite->organization : null));
    }

    public function edit(Microsite $microsite): View
    {
        return $this->form($microsite);
    }

    public function update(SaveMicrositeRequest $request, Microsite $microsite, MicrositeImageService $images): RedirectResponse
    {
        $images->update($microsite, $request->validated(), $request);

        return redirect()->route('admin.microsites.show', $microsite)->with('status', 'Micrositio actualizado.');
    }

    private function form(Microsite $microsite): View
    {
        return view('admin.microsites.form', [
            'microsite' => $microsite,
            'organizations' => Organization::orderBy('name')->get(),
            'branches' => Branch::with('organization')->orderBy('name')->get(),
        ]);
    }

    private function privacyPresentation(?Organization $organization): array
    {
        $context = app(\App\Tenancy\OrganizationContext::class);

        return [
            'privacyOrganization' => $organization,
            'productPrivacyMissing' => $organization
                && app(\App\Services\SubscriptionStatusService::class)->canUseSolution($organization, 'product-sheets')
                && ! app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($organization),
            'canConfigurePrivacy' => $organization && (auth()->user()->is_super_admin
                || ($context->organization?->id === $organization->id && $context->role === 'organization_admin')),
        ];
    }
}
