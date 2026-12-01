<?php

namespace App\Services;

use App\Models\AccountActivation;
use App\Models\Organization;
use App\Models\OrganizationFollowup;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class ClientOperationsQuery
{
    public function query(): Builder
    {
        $active = fn ($q) => $q->where('is_active', true);
        $query = $this->commercial()->with(['currentSubscription.solutions' => fn ($q) => $q
            ->join('commercial_solutions', 'commercial_solutions.id', '=', 'subscription_solutions.commercial_solution_id')
            ->select('subscription_solutions.*', 'commercial_solutions.slug as capability_slug')])->withExists([
                'smartLinks as setup_reviews_ready' => fn ($q) => $active($q)->where('destination_type', 'redirect')->whereNotNull('destination_url'),
                'microsites as setup_microsite_ready' => fn ($q) => $active($q)->where(fn ($q) => $q->whereNotNull('logo_path')->orWhereNotNull('primary_color')->orWhereNotNull('secondary_color'))->whereHas('links', $active),
                'menus as setup_menu_ready' => fn ($q) => $active($q)->whereHas('categories', fn ($q) => $active($q)->whereHas('items', $active)),
                'staffMembers as setup_appointments_ready' => fn ($q) => $active($q)->whereHas('services', $active)->whereHas('workingHours', $active),
                'users as setup_access_ready' => fn ($q) => $q->where('users.is_active', true)->where('activation_pending', false)->where('organization_user.is_active', true)->where('organization_user.role', 'organization_admin'),
            ]);
        $finances = DB::query()->fromSub(app(ChargeSummaryQuery::class)->query(), 'balances')->select('organization_id')
            ->selectRaw('SUM(balance_amount) AS balance_total')
            ->selectRaw('SUM(CASE WHEN due_date < ? THEN balance_amount ELSE 0 END) AS overdue_total', [now(config('acerca.timezone'))->toDateString()])->groupBy('organization_id');
        $followups = OrganizationFollowup::whereNull('completed_at')->select('organization_id')->selectRaw('MIN(DATE(due_date)) AS next_follow_up_at')->groupBy('organization_id');
        $activations = AccountActivation::whereNull('used_at')->whereNull('revoked_at')
            ->whereHas('user', fn ($q) => $q->where('activation_pending', true)->where('is_active', true))
            ->select('organization_id')->selectRaw('COUNT(*) AS pending_activations')->groupBy('organization_id');

        return $query->addSelect('activity.last_activity_at', 'followups.next_follow_up_at')
            ->leftJoinSub($finances, 'finances', 'finances.organization_id', '=', 'organizations.id')
            ->leftJoinSub($this->activity(), 'activity', 'activity.organization_id', '=', 'organizations.id')
            ->leftJoinSub($followups, 'followups', 'followups.organization_id', '=', 'organizations.id')
            ->leftJoinSub($activations, 'invites', 'invites.organization_id', '=', 'organizations.id')
            ->selectRaw('COALESCE(finances.balance_total, 0) AS balance_total, COALESCE(finances.overdue_total, 0) AS overdue_total, COALESCE(invites.pending_activations, 0) AS pending_activations');
    }

    public function commercial(): Builder
    {
        $now = now()->toDateTimeString();
        // Same precedence as SubscriptionStatusService; parity includes date boundaries in tests.
        $subscriptions = Subscription::effectiveCurrent()->select('organization_id')
            ->selectRaw("CASE WHEN is_free_trial = true THEN CASE WHEN trial_ends_at > ? THEN 'trial' ELSE 'expired' END WHEN status = 'suspended' THEN 'suspended' WHEN starts_at > ? THEN 'scheduled'
                WHEN status = 'cancelled' OR cancel_at_period_end = true THEN CASE WHEN COALESCE(paid_through, ends_at, trial_ends_at) > ? THEN 'active' ELSE 'cancelled' END
                WHEN paid_through > ? THEN 'active' WHEN trial_ends_at > ? THEN 'trial' WHEN grace_ends_at > ? THEN 'past_due'
                WHEN paid_through IS NOT NULL OR grace_ends_at IS NOT NULL OR billing_mode = 'automatic' THEN 'expired'
                WHEN status = 'expired' OR ends_at < ? THEN 'expired'
                WHEN renews_at < ? THEN CASE WHEN status = 'trial' THEN 'expired' ELSE 'past_due' END ELSE status END AS effective_status", [$now, $now, $now, $now, $now, $now, $now, $now])
            ->selectRaw('CASE WHEN ends_at IS NOT NULL AND (renews_at IS NULL OR ends_at < renews_at) THEN ends_at ELSE renews_at END AS due_at');

        return Organization::query()->select('organizations.*', 'contract.due_at')
            ->leftJoinSub($subscriptions, 'contract', 'contract.organization_id', '=', 'organizations.id')
            ->selectRaw("COALESCE(contract.effective_status, 'missing') AS effective_status");
    }

    private function activity()
    {
        // Fixed identifiers: no login inference, commercial edits are excluded from usage.
        $events = DB::table('analytics_events')->select('organization_id', 'created_at AS occurred_at')->where('event_type', 'visit');
        foreach (['appointments', 'leads', 'smart_links', 'microsites', 'menus', 'services', 'staff_members', 'working_hours', 'schedule_blocks'] as $table) {
            $events->unionAll(DB::table($table)->select('organization_id', 'updated_at AS occurred_at'));
        }
        $events->unionAll(DB::table('microsite_links')->join('microsites', 'microsites.id', '=', 'microsite_links.microsite_id')->select('microsites.organization_id', 'microsite_links.updated_at AS occurred_at'));
        $events->unionAll(DB::table('menu_categories')->join('menus', 'menus.id', '=', 'menu_categories.menu_id')->select('menus.organization_id', 'menu_categories.updated_at AS occurred_at'));
        $events->unionAll(DB::table('menu_items')->join('menu_categories', 'menu_categories.id', '=', 'menu_items.menu_category_id')->join('menus', 'menus.id', '=', 'menu_categories.menu_id')->select('menus.organization_id', 'menu_items.updated_at AS occurred_at'));

        return DB::query()->fromSub($events, 'usage_events')->whereNotNull('organization_id')->where('occurred_at', '<=', now())->select('organization_id')->selectRaw('MAX(occurred_at) AS last_activity_at')->groupBy('organization_id');
    }

    public function inactive(Builder $query): Builder
    {
        $cutoff = now()->subDays(config('acerca.inactive_client_days'));

        return $query->where(fn ($q) => $q->where('activity.last_activity_at', '<=', $cutoff)
            ->orWhere(fn ($q) => $q->whereNull('activity.last_activity_at')->where('organizations.created_at', '<=', $cutoff)));
    }

    public function due(Builder $query, int $days): Builder
    {
        return $query->whereIn('contract.effective_status', ['active', 'trial', 'past_due'])
            ->whereBetween('contract.due_at', [now(), now()->addDays($days)]);
    }

    public function filter(Builder $query, array $filters): Builder
    {
        if ($seller = $filters['acquired_by'] ?? null) $query->where('organizations.acquired_by', $seller);
        if ($term = $filters['q'] ?? null) {
            $query->where(fn ($q) => $q->whereLike('organizations.name', '%'.$term.'%')->orWhereLike('organizations.contact_name', '%'.$term.'%')->orWhereLike('organizations.email', '%'.$term.'%')->orWhereLike('organizations.phone', '%'.$term.'%'));
        }
        if ($status = $filters['status'] ?? null) {
            $status === 'missing' ? $query->whereNull('contract.effective_status') : $query->where('contract.effective_status', $status);
        }
        if (($filters['billing'] ?? null) === 'overdue') {
            $query->where('finances.overdue_total', '>', 0);
        } elseif (($filters['billing'] ?? null) === 'outstanding') {
            $query->where('finances.balance_total', '>', 0);
        }
        if (($filters['activity'] ?? null) === 'inactive') {
            $this->inactive($query);
        } elseif (($filters['activity'] ?? null) === 'recent') {
            $query->where('activity.last_activity_at', '>', now()->subDays(config('acerca.inactive_client_days')));
        }
        if ($days = $filters['due'] ?? null) {
            $this->due($query, (int) $days);
        }
        if (($filters['followup'] ?? null) === 'due') {
            $query->where('followups.next_follow_up_at', '<=', now(config('acerca.timezone'))->toDateString());
        }
        $sort = $filters['sort'] ?? 'name';
        $column = ['name' => 'organizations.name', 'due' => 'contract.due_at', 'balance' => 'finances.balance_total', 'followup' => 'followups.next_follow_up_at', 'activity' => 'activity.last_activity_at', 'status' => 'contract.effective_status'][$sort];
        $query->orderByRaw('CASE WHEN '.$column.' IS NULL THEN 1 ELSE 0 END');

        return $query->orderBy($column, in_array($sort, ['balance', 'activity'], true) ? 'desc' : 'asc')->orderBy('organizations.id');
    }

    public function describe(Organization $organization): array
    {
        $activity = $organization->last_activity_at ? CarbonImmutable::parse($organization->last_activity_at) : null;
        $age = (int) ($activity ?? $organization->created_at)->diffInDays(now());
        $inactive = $age >= config('acerca.inactive_client_days');
        $due = $organization->due_at ? CarbonImmutable::parse($organization->due_at) : null;
        $soon = $due && $due->betweenIncluded(now(), now()->addDays(7));
        $contract = $organization->currentSubscription;
        $modules = $contract?->commercial_terms_confirmed_at
            ? $contract->solutions->pluck('solution_name_snapshot', 'capability_slug')->all() : [];
        $ready = ['reviews' => $organization->setup_reviews_ready, 'smart-links' => $organization->setup_reviews_ready,
            'microsite' => $organization->setup_microsite_ready, 'menu' => $organization->setup_menu_ready,
            'appointments' => $organization->setup_appointments_ready,
            'leads' => Route::has('admin.leads.index') && Route::has('admin.leads.status')];
        $incomplete = ! $organization->setup_access_ready || $modules === []
            || collect(['name', 'contact_name', 'phone', 'email', 'address'])->contains(fn ($field) => blank($organization->$field))
            || collect(array_keys($modules))->contains(fn ($module) => empty($ready[$module]));
        $health = match (true) {
            $organization->effective_status === 'suspended' => 'suspended',
            in_array($organization->effective_status, ['expired', 'cancelled'], true) => 'expired',
            ! $organization->setup_completed_at => 'setup',
            $inactive => 'inactive',
            ! $organization->is_active || ! in_array($organization->effective_status, ['active', 'trial'], true)
                || $organization->balance_total > 0 || $organization->pending_activations > 0 || $incomplete || $soon
                || ($organization->next_follow_up_at && $organization->next_follow_up_at <= now(config('acerca.timezone'))->toDateString()) => 'attention',
            default => 'healthy',
        };
        $reasons = [];
        if (! $organization->is_active) {
            $reasons[] = 'Negocio deshabilitado';
        }
        if (! in_array($organization->effective_status, ['active', 'trial'], true)) {
            $reasons[] = 'Revisar estado de suscripción';
        }
        if ($organization->balance_total > 0) {
            $reasons[] = 'Saldo pendiente';
        }
        if ($organization->pending_activations > 0) {
            $reasons[] = 'Activación pendiente';
        }
        if ($soon) {
            $reasons[] = 'Vencimiento en 7 días';
        }
        if ($incomplete) {
            $reasons[] = 'Configuración parcial; los módulos son opcionales';
        }
        if ($organization->next_follow_up_at && $organization->next_follow_up_at <= now(config('acerca.timezone'))->toDateString()) {
            $reasons[] = 'Seguimiento pendiente para hoy o atrasado';
        }

        return ['health' => $health, 'reasons' => $reasons, 'activity' => $activity, 'inactive' => $inactive, 'age' => $age, 'due' => $due, 'soon' => $soon,
            'activity_label' => $activity ? ($inactive ? 'Sin actividad desde hace '.$age.' días' : 'Actividad hace '.$age.' días') : 'Sin uso registrado · cuenta creada hace '.$age.' días'];
    }
}
