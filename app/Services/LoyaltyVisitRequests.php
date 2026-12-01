<?php

namespace App\Services;

use App\Models\LoyaltyCustomer;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyVisit;
use App\Models\LoyaltyVisitRequest;
use App\Models\Organization;
use App\Models\User;
use App\Tenancy\OrganizationContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoyaltyVisitRequests
{
    /**
     * Trusted internal boundary: the caller MUST authenticate the consumer before
     * supplying this model. Neither an ID nor a public card token proves identity.
     * Public callers must authenticate first. Re-read the model under the tenant lock.
     */
    public function createForVerifiedCustomer(int $organizationId, LoyaltyCustomer $verifiedCustomer, string $key): LoyaltyVisitRequest
    {
        if (! Str::isUuid($key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Utiliza una clave UUID válida.']);
        }

        return DB::transaction(function () use ($organizationId, $verifiedCustomer, $key) {
            $organization = Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $customer = LoyaltyCustomer::where('organization_id', $organizationId)->findOrFail($verifiedCustomer->id);
            $this->assertCoverage($organization);
            $this->assertActive($customer);
            $now = now()->startOfSecond(); // Same precision as the persisted PostgreSQL timestamps.
            $this->expireLocked($organizationId, $now);
            $existing = LoyaltyVisitRequest::where('organization_id', $organizationId)->where('idempotency_key', strtolower($key))->first();
            if ($existing) {
                if ($existing->loyalty_customer_id !== $customer->id) {
                    throw ValidationException::withMessages(['idempotency_key' => 'La clave pertenece a otra solicitud.']);
                }

                return $existing; // Never extend expiration or resurrect a terminal request.
            }
            $requests = LoyaltyVisitRequest::where('organization_id', $organizationId)->where('loyalty_customer_id', $customer->id);
            if ((clone $requests)->where('status', LoyaltyVisitRequest::PENDING)->exists()) {
                throw ValidationException::withMessages(['request' => 'Ya existe una solicitud pendiente.']);
            }
            // Database-backed quota, serialized with creation; independent of web/cache infrastructure.
            if ((clone $requests)->where('created_at', '>', $now->copy()->subMinutes(10))->count() >= 3) {
                throw ValidationException::withMessages(['frequency' => 'Espera antes de solicitar otra visita.']);
            }
            $request = new LoyaltyVisitRequest;
            $request->forceFill([
                'organization_id' => $organizationId, 'loyalty_customer_id' => $customer->id,
                'idempotency_key' => strtolower($key), 'visit_key' => (string) Str::uuid(),
                'status' => LoyaltyVisitRequest::PENDING, 'created_at' => $now, 'updated_at' => $now,
                'expires_at' => $now->copy()->addMinutes(10),
            ])->save();

            return $request;
        }, 3);
    }

    public function approve(int $organizationId, int $requestId, User $actor, ?int $confirmedVisitId = null): LoyaltyVisitRequest
    {
        return $this->resolve($organizationId, $requestId, $actor, LoyaltyVisitRequest::APPROVED, $confirmedVisitId);
    }

    public function reject(int $organizationId, int $requestId, User $actor): LoyaltyVisitRequest
    {
        return $this->resolve($organizationId, $requestId, $actor, LoyaltyVisitRequest::REJECTED);
    }

    /** Optional maintenance/read-side sweep. Correctness never depends on a scheduler. */
    public function expireForOrganization(int $organizationId): int
    {
        return DB::transaction(function () use ($organizationId) {
            Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();

            return $this->expireLocked($organizationId, now()->startOfSecond());
        }, 3);
    }

    private function resolve(int $organizationId, int $requestId, User $actor, string $decision, ?int $confirmedVisitId = null): LoyaltyVisitRequest
    {
        return DB::transaction(function () use ($organizationId, $requestId, $actor, $decision, $confirmedVisitId) {
            // Match LoyaltyOperations: organization first, then request. All paths use this order.
            $organization = Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $request = LoyaltyVisitRequest::where('organization_id', $organizationId)->lockForUpdate()->findOrFail($requestId);
            $actor = User::findOrFail($actor->id);
            $this->authorizeOperator($organization, $actor);
            $this->assertCoverage($organization);
            $now = now()->startOfSecond(); // Evaluate AFTER waiting for the locks.
            if ($request->status === LoyaltyVisitRequest::PENDING && $request->expires_at->lte($now)) {
                $request->forceFill(['status' => LoyaltyVisitRequest::EXPIRED, 'resolved_at' => $now])->save();
            }
            // Expiration is a committed result, not an exception that rolls back the transition.
            if ($request->status === LoyaltyVisitRequest::EXPIRED || $request->status === $decision) {
                return $request->load('visit.reward');
            }
            if ($request->status !== LoyaltyVisitRequest::PENDING) {
                throw ValidationException::withMessages(['request' => 'La solicitud ya fue resuelta.']);
            }
            $customer = LoyaltyCustomer::where('organization_id', $organizationId)->findOrFail($request->loyalty_customer_id);
            if ($decision === LoyaltyVisitRequest::APPROVED) {
                $this->assertActive($customer);
                $visit = app(LoyaltyOperations::class)->visit($organizationId, $customer->id, $actor->id, $request->visit_key, $confirmedVisitId);
                $request->forceFill(['loyalty_visit_id' => $visit->id]);
            }
            $request->forceFill(['status' => $decision, 'resolved_at' => $now, 'resolved_by' => $actor->id])->save();

            return $request->load('visit.reward');
        }, 3);
    }

    private function assertActive(LoyaltyCustomer $customer): void
    {
        if (! $customer->is_active) {
            throw ValidationException::withMessages(['customer' => 'El consumidor está inactivo.']);
        }
    }

    private function assertCoverage(Organization $organization): void
    {
        abort_unless($organization->is_active
            && app(SubscriptionStatusService::class)->canWrite($organization)
            && array_key_exists('loyalty', app(OnboardingProgressService::class)->contractedSolutions($organization)), 403);
        if (! app(LoyaltyCommercial::class)->profile($organization)['tier']) {
            throw ValidationException::withMessages(['capacity' => 'La capacidad de Fidelización debe estar definida.']);
        }
        // Existing consumers occupy their slot already: do not call registration's assertSpace().
        if (! LoyaltyProgram::where('organization_id', $organization->id)->exists()) {
            throw ValidationException::withMessages(['program' => 'Configura el programa de Fidelización.']);
        }
    }

    private function authorizeOperator(Organization $organization, User $actor): void
    {
        abort_unless($actor->is_active && ! $actor->activation_pending && ! $actor->isCommercialExecutive(), 403);
        $context = app(OrganizationContext::class);
        abort_if($context->restricted() && ($context->id() !== $organization->id || $context->user?->id !== $actor->id), 403);
        $previous = get_object_vars($context);
        try {
            // Resolve current membership from DB, not caller-supplied/stale role or context.
            $membership = $actor->organizations()->where('organizations.id', $organization->id)->wherePivot('is_active', true)->first();
            $context->enabled = true;
            $context->commercialAccess = false;
            $context->organization = $organization;
            $context->user = $actor;
            $context->role = $membership?->pivot->role;
            Gate::forUser($actor)->authorize('create', LoyaltyVisit::class);
            abort_unless(app(ContractedModules::class)->allows($actor, 'loyalty'), 403);
        } finally {
            foreach ($previous as $property => $value) {
                $context->$property = $value;
            }
        }
    }

    private function expireLocked(int $organizationId, CarbonInterface $now): int
    {
        return LoyaltyVisitRequest::where('organization_id', $organizationId)->where('status', LoyaltyVisitRequest::PENDING)
            ->where('expires_at', '<=', $now)->update(['status' => LoyaltyVisitRequest::EXPIRED, 'resolved_at' => $now, 'updated_at' => $now]);
    }
}
