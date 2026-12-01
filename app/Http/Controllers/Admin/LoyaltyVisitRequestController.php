<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RecentLoyaltyVisit;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyVisit;
use App\Models\LoyaltyVisitRequest;
use App\Models\Organization;
use App\Services\LoyaltyRequestDemo;
use App\Services\LoyaltyVisitRequests;
use App\Tenancy\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LoyaltyVisitRequestController extends Controller
{
    private function organization(Request $request, bool $required = true): ?Organization
    {
        $data = $request->validate(['organization_id' => [$required ? 'required' : 'nullable', 'integer', 'min:1']]);
        if (! $request->user()->is_super_admin) {
            $organization = app(OrganizationContext::class)->organization;
            abort_unless($organization && (! isset($data['organization_id']) || (int) $data['organization_id'] === $organization->id), 403);

            return $organization;
        }

        return isset($data['organization_id']) ? Organization::findOrFail($data['organization_id']) : null;
    }

    private function context(Request $request): array
    {
        return $request->validate([
            'history_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'pending_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
    }

    public function index(Request $request, LoyaltyVisitRequests $operations, LoyaltyRequestDemo $demo)
    {
        $poll = $request->boolean('_poll');
        $request->query->remove('_poll');
        $organization = $this->organization($request, false);
        $this->context($request);
        Gate::authorize('viewAny', LoyaltyCustomer::class);
        if ($request->has('_detail')) {
            $data = $request->validate(['_detail' => ['required', 'integer', 'min:1']]);
            abort_unless($organization, 422);
            Gate::authorize('create', LoyaltyVisit::class);
            $item = LoyaltyVisitRequest::where('organization_id', $organization->id)->where('status', 'pending')
                ->where('expires_at', '>', now())->with('customer')->findOrFail($data['_detail']);
            return response()->json(['html' => view('admin.loyalty.request-card', [
                'organization' => $organization, 'item' => $item, 'context' => ['organization_id' => $organization->id], 'zone' => config('acerca.timezone'),
            ])->render()])->withHeaders(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
        }
        $pending = $history = null;
        $demoCustomers = collect();
        if ($organization) {
            $now = now(); // Read-only expiration projection; POST services enforce deadlines.
            $query = LoyaltyVisitRequest::where('organization_id', $organization->id)->with(['customer', 'resolvedBy', 'visit']);
            $pending = (clone $query)->where('status', 'pending')->where('expires_at', '>', $now)->orderBy('expires_at')->orderBy('id')
                ->paginate(10, ['*'], 'pending_page')->withQueryString();
            $history = (clone $query)->where(fn ($q) => $q->where('status', '!=', 'pending')->orWhere('expires_at', '<=', $now))->orderByDesc('resolved_at')->orderByDesc('id')
                ->paginate(10, ['*'], 'history_page')->withQueryString();
            foreach ($history as $item) {
                if ($item->status === 'pending') {
                    $item->status = 'expired';
                    $item->resolved_at = $item->expires_at;
                }
            }
            $demoCustomers = $demo->customers($request->user(), $organization->id);
        }

        $viewData = [
            'organization' => $organization, 'pending' => $pending, 'history' => $history,
            'demoCustomers' => $demoCustomers,
            'organizations' => $request->user()->is_super_admin ? Organization::orderBy('name')->get(['id', 'name']) : collect(),
        ];
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($poll) {
            abort_unless($organization, 422);
            return response()->json(['html' => view('admin.loyalty.requests-list', $viewData)->render(), 'count' => $pending->total(), 'pending_ids' => app(\App\Services\LoyaltyPendingRequests::class)->ids($organization->id)])->withHeaders($headers);
        }
        return response()->view('admin.loyalty.requests', $viewData)->withHeaders($headers);
    }

    public function approve(Request $request, int $id, LoyaltyVisitRequests $operations)
    {
        $organization = $this->organization($request);
        $context = $this->context($request);
        Gate::authorize('create', LoyaltyVisit::class);
        $data = $request->validate([
            'confirmed_visit_id' => ['nullable', 'integer', 'min:1'],
            'confirm_recent' => $request->filled('confirmed_visit_id') ? ['required', 'accepted'] : ['nullable'],
        ]);
        $redirect = redirect()->route('admin.loyalty.requests.index', ['organization_id' => $organization->id] + $context);
        try {
            $result = $operations->approve($organization->id, $id, $request->user(), $data['confirmed_visit_id'] ?? null);
        } catch (RecentLoyaltyVisit $error) {
            return $redirect->with('loyalty_request_recent', [
                'organization_id' => $organization->id, 'request_id' => $id, 'visit_id' => $error->visitId,
            ]);
        } catch (ValidationException $error) {
            return $redirect->withErrors($error->errors());
        }

        return $result->status === 'expired'
            ? $redirect->with('warning', 'La solicitud venció. No se acreditó ninguna visita.')
            : $redirect->with('status', 'Solicitud aprobada. Visita #'.$result->loyalty_visit_id.' registrada; los reintentos no generan otra visita.');
    }

    public function reject(Request $request, int $id, LoyaltyVisitRequests $operations)
    {
        $organization = $this->organization($request);
        $context = $this->context($request);
        Gate::authorize('create', LoyaltyVisit::class);
        $request->validate(['confirm_reject' => ['required', 'accepted']]);
        $redirect = redirect()->route('admin.loyalty.requests.index', ['organization_id' => $organization->id] + $context);
        try {
            $result = $operations->reject($organization->id, $id, $request->user());
        } catch (ValidationException $error) {
            return $redirect->withErrors($error->errors());
        }

        return $result->status === 'expired'
            ? $redirect->with('warning', 'La solicitud ya había vencido. No se acreditó ninguna visita.')
            : $redirect->with('status', 'Solicitud rechazada. No se acreditó ninguna visita.');
    }

    public function demo(Request $request, LoyaltyVisitRequests $operations, LoyaltyRequestDemo $demo)
    {
        $organization = $this->organization($request);
        $context = $this->context($request);
        $customer = $demo->customers($request->user(), $organization->id)->firstWhere('id', $request->integer('customer_id'));
        abort_unless($customer, 404);
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $redirect = redirect()->route('admin.loyalty.requests.index', ['organization_id' => $organization->id] + $context);
        try {
            $result = $operations->createForVerifiedCustomer($organization->id, $customer, $data['idempotency_key']);
        } catch (ValidationException $error) {
            return $redirect->withErrors($error->errors());
        }

        return $redirect->with('status', 'Solicitud demo #'.$result->id.' · '.match ($result->status) {
            'pending' => 'pendiente, sin acreditar visita.',
            'approved' => 'ya aprobada; no se creó otra solicitud.',
            'rejected' => 'ya rechazada; no se creó otra solicitud.',
            default => 'vencida; no se creó otra solicitud.',
        });
    }
}
