<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyBinding;
use App\Models\LoyaltyCustomer;
use App\Models\Organization;
use App\Services\LoyaltyBindings;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LoyaltyBindingController extends Controller
{
    private function organization(Request $request): ?Organization
    {
        $data = $request->validate(['organization_id' => ['nullable', 'integer', 'min:1']]);
        if ($request->user()->is_super_admin) {
            return isset($data['organization_id']) ? Organization::findOrFail($data['organization_id']) : null;
        }
        $org = app(OrganizationContext::class)->organization;
        abort_unless($org && (! isset($data['organization_id']) || $org->id === (int) $data['organization_id']), 403);

        return $org;
    }

    public function index(Request $request, LoyaltyBindings $bindings)
    {
        $poll = $request->boolean('_poll');
        $request->query->remove('_poll');
        Gate::authorize('create', LoyaltyCustomer::class);
        $organization = $this->organization($request);
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        if ($request->has('_detail')) {
            $data = $request->validate(['_detail' => ['required', 'integer', 'min:1']]);
            abort_unless($organization, 422);
            $item = LoyaltyBinding::where('organization_id', $organization->id)->where('status', 'pending')
                ->where('expires_at', '>', now())->findOrFail($data['_detail']);
            $item->setRelation('matchedCustomer', LoyaltyCustomer::where('organization_id', $organization->id)->where('phone_normalized', $item->proposed_phone)->first());
            return response()->json(['html' => view('admin.loyalty.binding-card', compact('organization', 'item'))->render()])
                ->withHeaders(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
        }
        $pending = $history = null;
        if ($organization) {
            $now = now();
            $pending = LoyaltyBinding::where('organization_id', $organization->id)->whereIn('status', ['pending', 'authorized'])->where('expires_at', '>', $now)->oldest('id')->paginate(10)->withQueryString();
            foreach ($pending as $item) {
                $item->setRelation('matchedCustomer', LoyaltyCustomer::where('organization_id', $organization->id)->where('phone_normalized', $item->proposed_phone)->first());
            }
            $history = LoyaltyBinding::where('organization_id', $organization->id)->where(fn ($q) => $q->whereNotIn('status', ['pending', 'authorized'])->orWhere('expires_at', '<=', $now))->with('resolver')->latest('id')->limit(10)->get();
        }

        foreach ($history ?? [] as $item) {
            if (in_array($item->status, ['pending', 'authorized'], true)) {
                $item->status = 'expired';
            }
        }
        $viewData = compact('organization', 'pending', 'history') + [
            'organizations' => $request->user()->is_super_admin ? Organization::orderBy('name')->get(['id', 'name']) : collect(),
        ];
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($poll) {
            abort_unless($organization, 422);
            return response()->json(['html' => view('admin.loyalty.bindings-list', $viewData)->render(), 'count' => $pending->total(), 'pending_ids' => app(\App\Services\LoyaltyPendingRequests::class)->ids($organization->id)])->withHeaders($headers);
        }
        return response()->view('admin.loyalty.bindings', $viewData)->withHeaders($headers);
    }

    public function resolve(Request $request, int $id, LoyaltyBindings $bindings)
    {
        $organization = $this->organization($request);
        abort_unless($organization, 422);
        Gate::authorize('create', LoyaltyCustomer::class);
        $data = $request->validate(['decision' => ['required', 'in:authorized,rejected'], 'confirmed' => ['exclude_unless:decision,authorized', 'required', 'accepted'],
            'recovery' => ['nullable', 'boolean']]);
        try {
            $result = $bindings->resolve($organization->id, $id, $request->user(), $data['decision'], null, (bool) ($data['recovery'] ?? false));
        } catch (ValidationException $error) {
            return redirect()->route('admin.loyalty.bindings.index', ['organization_id' => $organization->id])->withErrors($error->errors());
        }

        return redirect()->route('admin.loyalty.bindings.index', ['organization_id' => $organization->id])
            ->with('status', $result->status === 'expired' ? 'La solicitud venció. No se concedió acceso.' : 'Solicitud resuelta. No se acreditaron visitas ni recompensas.');
    }
}
