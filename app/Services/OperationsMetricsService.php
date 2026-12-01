<?php

namespace App\Services;

use App\Models\AccountActivation;
use App\Models\AnalyticsEvent;
use App\Models\Appointment;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\OrganizationFollowup;
use App\Models\SmartLink;
use Illuminate\Support\Facades\DB;

class OperationsMetricsService
{
    public function dashboard(): array
    {
        $clients = app(ClientOperationsQuery::class);
        $states = DB::query()->fromSub($clients->commercial(), 'clients')->select('effective_status')->selectRaw('COUNT(*) AS total')->groupBy('effective_status')->pluck('total', 'effective_status');
        $visits = AnalyticsEvent::where('event_type', 'visit')->whereBetween('created_at', [now()->subDays(30), now()])
            ->selectRaw("COUNT(*) AS visits, COUNT(CASE WHEN source = 'nfc' THEN 1 END) AS nfc, COUNT(CASE WHEN source = 'qr' THEN 1 END) AS qr")->first();
        $today = now(config('acerca.timezone'))->startOfDay()->utc();
        $appointments = Appointment::selectRaw("COUNT(CASE WHEN starts_at >= ? AND starts_at < ? THEN 1 END) AS today,
            COUNT(CASE WHEN starts_at >= ? AND status IN ('pending', 'confirmed') THEN 1 END) AS upcoming", [$today, $today->copy()->addDay(), now()])->first();

        return [
            'states' => $states, 'financial' => app(BillingSummaryService::class)->metrics(), 'visits' => $visits,
            'smart_links' => SmartLink::where('is_active', true)->count(),
            'recent_leads' => Lead::whereBetween('created_at', [now()->subDays(30), now()])->count(),
            'new_leads' => Lead::where('status', 'new')->count(),
            'counts' => ['appointments_today' => (int) $appointments->today, 'appointments_upcoming' => (int) $appointments->upcoming],
            'upcoming_appointments' => Appointment::whereIn('status', Appointment::BLOCKING_STATUSES)->whereBetween('starts_at', [now(), now()->addDays(7)])->count(),
            'inactive' => $clients->inactive($clients->query())->count(),
            'pending_activations' => AccountActivation::whereNull('used_at')->whereNull('revoked_at')->whereHas('user', fn ($q) => $q->where('activation_pending', true))->count(),
            'followups_due' => OrganizationFollowup::whereNull('completed_at')->whereDate('due_date', '<=', now(config('acerca.timezone'))->toDateString())->count(),
            'due_clients' => $clients->due($clients->query(), 7)->with('currentSubscription.plan')->orderBy('contract.due_at')->limit(5)->get(),
            'followups' => OrganizationFollowup::with('organization')->whereNull('completed_at')->whereDate('due_date', '<=', now(config('acerca.timezone'))->toDateString())->orderBy('due_date')->limit(5)->get(),
        ];
    }

    public function client(Organization $organization): array
    {
        $organization->loadCount(['smartLinks as active_smart_links_count' => fn ($q) => $q->where('is_active', true), 'microsites', 'menus', 'users',
            'appointments as future_appointments_count' => fn ($q) => $q->whereIn('status', Appointment::BLOCKING_STATUSES)->where('starts_at', '>=', now())]);
        $result = [];
        foreach (['visits' => $organization->analyticsEvents()->where('event_type', 'visit'), 'leads' => $organization->leads(), 'appointments' => $organization->appointments()] as $name => $query) {
            $counts = $query->where('created_at', '>=', now()->subDays(60))->where('created_at', '<=', now())
                ->selectRaw('COUNT(CASE WHEN created_at >= ? THEN 1 END) AS recent, COUNT(CASE WHEN created_at < ? THEN 1 END) AS previous', [now()->subDays(30), now()->subDays(30)])->first();
            $result[$name] = ['recent' => (int) $counts->recent, 'previous' => (int) $counts->previous,
                'trend' => $counts->previous > 0 ? round(($counts->recent - $counts->previous) / $counts->previous * 100, 1) : null];
        }
        $sources = $organization->analyticsEvents()->where('event_type', 'visit')->whereBetween('created_at', [now()->subDays(30), now()])
            ->selectRaw("COUNT(CASE WHEN source = 'nfc' THEN 1 END) AS nfc, COUNT(CASE WHEN source = 'qr' THEN 1 END) AS qr")->first();
        $result['nfc'] = (int) $sources->nfc;
        $result['qr'] = (int) $sources->qr;

        return $result;
    }
}
