<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\ClientOperationsQuery;
use App\Services\OnboardingProgressService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $request, ClientOperationsQuery $clients)
    {
        $filters = $request->validate([
            'acquired_by' => ['nullable', 'integer', 'exists:users,id'],
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['active', 'trial', 'past_due', 'expired', 'suspended', 'cancelled', 'missing', 'scheduled'])],
            'billing' => ['nullable', Rule::in(['overdue', 'outstanding'])], 'activity' => ['nullable', Rule::in(['inactive', 'recent'])],
            'due' => ['nullable', Rule::in(['7', '15', '30'])], 'followup' => ['nullable', Rule::in(['due'])],
            'sort' => ['nullable', Rule::in(['name', 'due', 'balance', 'followup', 'activity', 'status'])],
        ]);
        $query = $clients->query()->with('currentSubscription.plan');
        $organizations = $clients->filter($query, $filters)->paginate(20)->withQueryString();
        $organizations->each(fn ($organization) => $organization->setAttribute('operations', $clients->describe($organization)));
        $progress = app(OnboardingProgressService::class)->forOrganizations($organizations->getCollection());

        $sellers = \App\Models\User::whereIn('id', Organization::whereNotNull('acquired_by')->select('acquired_by'))->orderBy('name')->get();
        return view('admin.saas.clients', compact('organizations', 'progress', 'sellers'));
    }
}
