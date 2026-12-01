<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateLeadStatusRequest;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';
        $service = $request->query('service');
        $status = $request->query('status');
        $leads = Lead::query()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $term = "%{$search}%";
                $query->whereRaw('LOWER(name) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(business_name) LIKE LOWER(?)', [$term])
                    ->orWhere('phone', 'like', $term)
                    ->orWhereRaw('LOWER(email) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(resource_name) LIKE LOWER(?)', [$term]);
            }))
            ->when(is_string($service) && array_key_exists($service, Lead::SERVICES),
                fn ($query) => $query->where('interested_service', $service))
            ->when(is_string($status) && array_key_exists($status, Lead::STATUSES),
                fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $context = app(\App\Tenancy\OrganizationContext::class);
        $privacyOrganization = $context->organization;
        $privacyMissing = $privacyOrganization
            && app(\App\Services\SubscriptionStatusService::class)->canUseSolution($privacyOrganization, 'product-sheets')
            && ! app(\App\Services\LegalDocumentService::class)->productPrivacyNotice($privacyOrganization);
        $canConfigurePrivacy = $privacyOrganization && $context->role === 'organization_admin';

        return view('admin.leads.index', compact('leads', 'search', 'privacyOrganization', 'privacyMissing', 'canConfigurePrivacy'));
    }

    public function show(Lead $lead): View
    {
        // wa.me expects an international number; never guess a missing country code.
        $phone = preg_replace('/[\s().-]/', '', $lead->phone ?? '');
        $whatsappNumber = preg_match('/^\+[1-9]\d{7,14}$/', $phone) ? substr($phone, 1) : null;
        $callNumber = preg_match('/^\+?\d{7,15}$/', $phone) ? $phone : null;

        return view('admin.leads.show', compact('lead', 'whatsappNumber', 'callNumber'));
    }

    public function updateStatus(UpdateLeadStatusRequest $request, Lead $lead): RedirectResponse
    {
        $data = $request->validated();
        $lead->update($data);

        return redirect()->route('admin.leads.show', $lead)->with('status', 'Estado actualizado.');
    }
}
