<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RecentLoyaltyVisit;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoyaltyCustomerStateRequest;
use App\Http\Requests\LoyaltyOperationRequest;
use App\Http\Requests\LoyaltyTierRequest;
use App\Http\Requests\SaveLoyaltyProgramRequest;
use App\Http\Requests\StoreLoyaltyCustomerRequest;
use App\Http\Requests\VoidLoyaltyVisitRequest;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyVisit;
use App\Models\Organization;
use App\Services\LoyaltyCommercial;
use App\Services\LoyaltyOperations;
use App\Services\LoyaltyProgramConfiguration;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoyaltyController extends Controller
{
    private function organization(Request $request, bool $required = false): ?Organization
    {
        if (! $request->user()->is_super_admin) {
            return app(OrganizationContext::class)->organization;
        }
        $data = $request->validate(['organization_id' => [$required ? 'required' : 'nullable', 'integer', 'exists:organizations,id']]);

        return isset($data['organization_id']) ? Organization::findOrFail($data['organization_id']) : null;
    }

    public function index(Request $request)
    {
        $organization = $this->organization($request);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $search = trim($data['q'] ?? '');
        $customers = null;
        $program = null;
        if ($organization) {
            Gate::authorize('viewAny', LoyaltyCustomer::class);
            $phone = LoyaltyCustomer::normalizePhone($search);
            $query = LoyaltyCustomer::where('organization_id', $organization->id);
            if ($search !== '') {
                $query->where(function ($query) use ($search, $phone) {
                    // LIKE metacharacters are literal search input.
                    $name = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search));
                    $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", ['%'.$name.'%']);
                    if (preg_match('/\\A[0-9]{1,10}\\z/', $phone)) {
                        $query->orWhere('phone_normalized', 'like', '%'.$phone.'%');
                    }
                });
            }
            $customers = $query->withExists(['cards as has_pending_rewards' => fn ($cards) => $cards->whereHas('rewards', fn ($rewards) => $rewards->whereNull('redeemed_at')->whereNull('invalidated_at'))])
                ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
            $program = LoyaltyProgram::where('organization_id', $organization->id)->first();
        }

        $portal = null;
        $portalIssue = null;
        $canManagePrivacy = false;
        if ($organization && Gate::allows('create', LoyaltyVisit::class)) {
            $candidate = \App\Models\LoyaltySelfServicePortal::where('organization_id', $organization->id)->first();
            $access = app(\App\Services\LoyaltySelfServiceAccess::class);
            $portal = $candidate && $access->available($candidate->code) ? $candidate : null;
            $portalIssue = $portal ? null : $access->unavailability($organization, $candidate);
            $canManagePrivacy = app(\App\Services\PrivacyAccess::class)->canManage($organization);
        }

        return response()->view('admin.loyalty.index', [
            'portal' => $portal,
            'portalIssue' => $portalIssue,
            'canManagePrivacy' => $canManagePrivacy,
            'organization' => $organization, 'program' => $program, 'customers' => $customers, 'search' => $search,
            'capacity' => $organization ? app(LoyaltyCommercial::class)->profile($organization) : null,
            'canRegisterPhone' => $organization && preg_match('/\A[0-9]{10}\z/', LoyaltyCustomer::normalizePhone($search)) && !LoyaltyCustomer::where('organization_id', $organization->id)->where('phone_normalized', LoyaltyCustomer::normalizePhone($search))->exists(),
            'organizations' => $request->user()->is_super_admin ? Organization::orderBy('name')->get(['id', 'name']) : collect(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function configuration(Request $request)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);
        $program = LoyaltyProgram::where('organization_id', $organization->id)->with('milestones')->first()
            ?? new LoyaltyProgram(['organization_id' => $organization->id, 'name' => 'Clientes frecuentes', 'primary_color' => '#7A3CFF', 'visits_required' => 10]);

        $selfServicePortal = app(\App\Services\LoyaltySelfServiceAccess::class)->enable($organization);

        return view('admin.loyalty.configuration', [
            'organization' => $organization, 'program' => $program,
            'portalRequirements' => app(\App\Services\LoyaltySelfServiceAccess::class)->requirements($organization),
            'selfServicePortal' => $selfServicePortal,
            'locked' => $program->exists && $program->cards()->exists(),
        ]);
    }

    public function saveConfiguration(SaveLoyaltyProgramRequest $request, LoyaltyProgramConfiguration $configuration)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);
        $configuration->save($organization, $request->validated());

        return redirect()->route('admin.loyalty.configuration', ['organization_id' => $organization->id])->with('status', 'Programa guardado.');
    }

    public function saveLogo(Request $request, \App\Services\ImageUploadService $images)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);
        $program = LoyaltyProgram::where('organization_id', $organization->id)->firstOrFail();
        $request->validate(['logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'], 'remove_logo' => ['nullable', 'boolean']]);
        $images->update($program, [], $request, fn () => ['logo' => ['logo_path', 'loyalty/'.$organization->id.'/logo']]);

        return redirect()->route('admin.loyalty.configuration', ['organization_id' => $organization->id])->with('status', 'Logo guardado.');
    }

    public function storeCustomer(StoreLoyaltyCustomerRequest $request)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('create', LoyaltyCustomer::class);
        $phone = LoyaltyCustomer::normalizePhone($request->validated('phone'));
        $existing = LoyaltyCustomer::where('organization_id', $organization->id)->where('phone_normalized', $phone)->first();
        if (! $existing) {
            try {
                $existing = app(LoyaltyCommercial::class)->register($organization, $request->validated('name'), $phone);

                if ($existing->wasRecentlyCreated) {
                    return redirect()->route('admin.loyalty.customers.show', [$existing, 'organization_id' => $organization->id])->with('status', 'Cliente registrado y seleccionado.');
                }
            } catch (UniqueConstraintViolationException $error) {
                // A simultaneous registration may have won the same tenant/phone pair.
                $existing = LoyaltyCustomer::where('organization_id', $organization->id)->where('phone_normalized', $phone)->first();
                if (! $existing) {
                    throw $error;
                }
            }
        }

        return redirect()->route('admin.loyalty.customers.show', [$existing, 'organization_id' => $organization->id])
            ->with('warning', 'Este teléfono ya está registrado en tu negocio. Abrimos su tarjeta existente.');
    }

    public function suggestions(Request $request)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('viewAny', LoyaltyCustomer::class);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:40']]);
        $phone = LoyaltyCustomer::normalizePhone($data['q'] ?? '');
        $customers = collect();
        $exists = false;
        if (preg_match('/\A[0-9]{1,10}\z/', $phone)) {
            $query = LoyaltyCustomer::where('organization_id', $organization->id);
            $exists = (clone $query)->where('phone_normalized', $phone)->exists();
            $customers = $query->where('phone_normalized', 'like', '%'.$phone.'%')->orderBy('name')->limit(8)->get()
                ->map(fn ($customer) => ['name' => $customer->name, 'phone' => $customer->phone_normalized, 'is_active' => $customer->is_active,
                    'url' => route('admin.loyalty.customers.show', [$customer, 'organization_id' => $organization->id])]);
        }

        return response()->json(['customers' => $customers, 'normalized_phone' => $phone,
            'can_create' => ! $exists && preg_match('/\A[0-9]{10}\z/', $phone) && Gate::allows('create', LoyaltyCustomer::class)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function publicLink(Request $request, int $loyaltyCustomer)
    {
        $organization = $this->organization($request, true);
        $data = $request->validate(['action' => ['required', Rule::in(['enable', 'regenerate', 'disable'])]]);
        DB::transaction(function () use ($organization, $loyaltyCustomer, $data) {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $customer = LoyaltyCustomer::where('organization_id', $organization->id)->lockForUpdate()->findOrFail($loyaltyCustomer);
            Gate::authorize('manageState', $customer);
            $token = match ($data['action']) {
                'disable' => null,
                'enable' => $customer->public_token ?? bin2hex(random_bytes(32)),
                'regenerate' => bin2hex(random_bytes(32)),
            };
            $customer->forceFill(['public_token' => $token])->save();
        }, 3);

        return redirect()->route('admin.loyalty.customers.show', [$loyaltyCustomer, 'organization_id' => $organization->id])
            ->with('loyalty_share_open', true)->with('success', $data['action'] === 'disable' ? 'Enlace desactivado.' : 'Enlace público disponible.');
    }

    public function publicQr(Request $request, int $loyaltyCustomer, \App\Services\SmartLinkQrService $qr)
    {
        $organization = $this->organization($request, true);
        $customer = LoyaltyCustomer::where('organization_id', $organization->id)->findOrFail($loyaltyCustomer);
        Gate::authorize('view', $customer);
        abort_unless($customer->public_token, 404);

        return response($qr->png(route('loyalty.public', ['token' => $customer->public_token])), 200, [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function showCustomer(Request $request, int $loyaltyCustomer)
    {
        $organization = $this->organization($request, true);
        $customer = LoyaltyCustomer::where('organization_id', $organization->id)->findOrFail($loyaltyCustomer);
        Gate::authorize('view', $customer);

        $program = LoyaltyProgram::where('organization_id', $organization->id)->with('milestones')->first();
        $card = LoyaltyCard::where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id)->orderByDesc('cycle')->first();
        $pendingRewards = LoyaltyReward::where('organization_id', $organization->id)
            ->whereHas('card', fn ($query) => $query->where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id))
            ->whereNull('redeemed_at')->whereNull('invalidated_at')->with('card')->orderBy('earned_at')->paginate(10, ['*'], 'rewards_page')->withQueryString();
        $history = LoyaltyVisit::where('organization_id', $organization->id)
            ->whereHas('card', fn ($query) => $query->where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id))
            ->with(['card', 'recordedBy', 'voidedBy', 'reward.redeemedBy'])->orderByDesc('id')->paginate(15, ['*'], 'history_page')->withQueryString();
        $voidableVisit = $card ? LoyaltyVisit::where('organization_id', $organization->id)->where('loyalty_card_id', $card->id)
            ->whereNull('voided_at')->where('position', $card->visits_count)->with('reward')->first() : null;
        if ($voidableVisit?->reward?->redeemed_at || ($voidableVisit && Gate::denies('void', $voidableVisit))) {
            $voidableVisit = null;
        }

        return view('admin.loyalty.customer', compact('organization', 'customer', 'program', 'card', 'pendingRewards', 'history', 'voidableVisit'));
    }

    public function storeVisit(LoyaltyOperationRequest $request, int $loyaltyCustomer, LoyaltyOperations $operations)
    {
        $organization = $this->organization($request, true);
        $customer = LoyaltyCustomer::where('organization_id', $organization->id)->findOrFail($loyaltyCustomer);
        Gate::authorize('view', $customer);
        Gate::authorize('create', LoyaltyVisit::class);
        $key = strtolower($request->validated('idempotency_key'));
        $redirect = redirect()->route('admin.loyalty.customers.show', [$customer->id, 'organization_id' => $organization->id]);
        try {
            $visit = $operations->visit($organization->id, $customer->id, $request->user()->id, $key, $request->integer('confirmed_visit_id') ?: null);
        } catch (RecentLoyaltyVisit $error) {
            return $redirect->with('loyalty_recent_visit', [
                'customer_id' => $customer->id, 'organization_id' => $organization->id,
                'idempotency_key' => $key, 'confirmed_visit_id' => $error->visitId,
            ]);
        }
        if ($visit->voided_at) {
            return $redirect->with('warning', 'Esta visita fue anulada. Usa Registrar nueva visita para registrar otra.');
        }
        $message = 'Visita registrada.';
        if ($visit->reward) {
            $message .= ($visit->reward->redeemed_at ? ' Recompensa aplicada: ' : ' Recompensa pendiente: ').$visit->reward->description_snapshot;
        }

        $redirect = redirect()->route('admin.loyalty.customers.show', [$customer->id, 'organization_id' => $organization->id])->with('status', $message);
        if ($visit->wasRecentlyCreated) {
            $visit->load('card');
            $redirect->with('loyalty_visit', [
                'customer_id' => $customer->id, 'card_id' => $visit->loyalty_card_id,
                'visit_id' => $visit->id,
                'position' => $visit->position, 'completed' => $visit->position === $visit->card->visits_required,
                'reward' => $visit->reward?->description_snapshot,
            ]);
        }

        return $redirect;
    }

    public function voidVisit(VoidLoyaltyVisitRequest $request, int $loyaltyCustomer, int $loyaltyVisit, LoyaltyOperations $operations)
    {
        $organization = $this->organization($request, true);
        $visit = LoyaltyVisit::where('organization_id', $organization->id)
            ->whereHas('card', fn ($query) => $query->where('organization_id', $organization->id)->where('loyalty_customer_id', $loyaltyCustomer))
            ->findOrFail($loyaltyVisit);
        Gate::authorize('void', $visit);
        $operations->void($organization->id, $loyaltyCustomer, $visit->id, $request->user()->id, $request->validated('void_reason'));

        return redirect()->route('admin.loyalty.customers.show', [$loyaltyCustomer, 'organization_id' => $organization->id])
            ->with('status', 'Visita anulada. El progreso de la tarjeta fue corregido.');
    }

    public function redeemReward(LoyaltyOperationRequest $request, int $loyaltyCustomer, int $loyaltyReward, LoyaltyOperations $operations)
    {
        $organization = $this->organization($request, true);
        $customer = LoyaltyCustomer::where('organization_id', $organization->id)->findOrFail($loyaltyCustomer);
        $reward = LoyaltyReward::where('organization_id', $organization->id)
            ->whereHas('card', fn ($query) => $query->where('organization_id', $organization->id)->where('loyalty_customer_id', $customer->id))
            ->findOrFail($loyaltyReward);
        Gate::authorize('update', $reward);
        $operations->redeem($organization->id, $customer->id, $reward->id, $request->user()->id, strtolower($request->validated('idempotency_key')));

        return redirect()->route('admin.loyalty.customers.show', [$customer->id, 'organization_id' => $organization->id])->with('status', 'Recompensa canjeada.');
    }

    public function capacity(Request $request, LoyaltyCommercial $commercial)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);

        return view('admin.loyalty.capacity', ['organization' => $organization, 'capacity' => $commercial->profile($organization)]);
    }

    public function changeTier(LoyaltyTierRequest $request, LoyaltyCommercial $commercial)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);
        $commercial->changeTier($organization, $request->validated('tier'));

        return redirect()->route('admin.loyalty.capacity', ['organization_id' => $organization->id])
            ->with('status', 'Capacidad actualizada. El nuevo importe se aplicará a los siguientes cargos mensuales; las órdenes existentes se conservan.');
    }

    public function initializeCapacity(LoyaltyTierRequest $request, LoyaltyCommercial $commercial)
    {
        Gate::authorize('internal');
        $organization = $this->organization($request, true);
        $commercial->initialize($organization, $request->validated('tier'), $request->user()->id);

        return redirect()->route('admin.loyalty.capacity', ['organization_id' => $organization->id])->with('status', 'Capacidad incluida asignada explícitamente. El precio base y los cargos existentes se conservan.');
    }

    public function customerState(LoyaltyCustomerStateRequest $request, LoyaltyCommercial $commercial)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);
        $commercial->setActive($organization, $request->validated('customer_ids'), $request->boolean('is_active'));

        return redirect()->route('admin.loyalty.index', ['organization_id' => $organization->id])->with('status', $request->boolean('is_active') ? 'Consumidor reactivado.' : 'Consumidores desactivados. Historial y recompensas conservados.');
    }

    public function cleanup(Request $request)
    {
        $organization = $this->organization($request, true);
        Gate::authorize('update', $organization);
        $data = $request->validate(['activity' => ['nullable', Rule::in(['none', '90', '180', '365'])]]);
        $filter = $data['activity'] ?? '90';
        $query = LoyaltyCustomer::where('organization_id', $organization->id)->where('is_active', true);
        $valid = fn ($visits) => $visits->where('organization_id', $organization->id)->whereNull('voided_at');
        if ($filter === 'none') {
            $query->whereDoesntHave('cards.visits', $valid);
        } else {
            $cutoff = now()->subDays((int) $filter);
            $query->where(function ($customers) use ($valid, $cutoff, $organization) {
                $customers->where(function ($rows) use ($valid, $cutoff, $organization) {
                    $rows->whereHas('cards.visits', $valid)->whereDoesntHave('cards.visits', fn ($visits) => $visits
                        ->where('organization_id', $organization->id)->whereNull('voided_at')->where('visited_at', '>', $cutoff));
                })->orWhere(fn ($rows) => $rows->whereDoesntHave('cards.visits', $valid)->where('created_at', '<=', $cutoff));
            });
        }
        $lastVisit = LoyaltyVisit::selectRaw('MAX(visited_at)')->join('loyalty_cards', 'loyalty_cards.id', '=', 'loyalty_visits.loyalty_card_id')
            ->where('loyalty_visits.organization_id', $organization->id)->where('loyalty_cards.organization_id', $organization->id)
            ->whereColumn('loyalty_cards.loyalty_customer_id', 'loyalty_customers.id')->whereNull('voided_at')->toBase();
        $pending = LoyaltyReward::selectRaw('COUNT(*)')->join('loyalty_cards', 'loyalty_cards.id', '=', 'loyalty_rewards.loyalty_card_id')
            ->where('loyalty_rewards.organization_id', $organization->id)->where('loyalty_cards.organization_id', $organization->id)
            ->whereColumn('loyalty_cards.loyalty_customer_id', 'loyalty_customers.id')->whereNull('redeemed_at')->whereNull('invalidated_at');
        $customers = $query->select('loyalty_customers.*')->selectSub($lastVisit, 'last_visit_at')->selectSub($pending, 'pending_rewards_count')
            ->orderByRaw('COALESCE(('.$lastVisit->toSql().'), loyalty_customers.created_at) ASC', $lastVisit->getBindings())
            ->orderBy('loyalty_customers.id')->paginate(20)->withQueryString();

        return view('admin.loyalty.cleanup', compact('organization', 'customers', 'filter'));
    }
}
