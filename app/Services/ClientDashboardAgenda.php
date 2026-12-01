<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Appointment;
use Carbon\CarbonImmutable;

class ClientDashboardAgenda
{
    public function forOrganization(Organization $organization, array $filters = []): array
    {
        $tz = config('acerca.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $month = isset($filters['month']) ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'], $tz) : $today->startOfMonth();
        $selected = isset($filters['day']) ? CarbonImmutable::parse($filters['day'], $tz) : ($month->isSameMonth($today) ? $today : $month);
        abort_unless($selected->format('Y-m') === $month->format('Y-m'), 422);
        $base = $organization->appointments();
        $events = (clone $base)->where('starts_at','>=',$month->utc())->where('starts_at','<',$month->addMonth()->utc())->get(['starts_at','status']);
        $counts = [];
        foreach ($events as $event) {
            $day = $event->starts_at->setTimezone($tz)->toDateString();
            $counts[$day][$event->status] = ($counts[$day][$event->status] ?? 0) + 1;
        }
        $upcoming = (clone $base)->with(['service','staffMember'])->whereIn('status',Appointment::BLOCKING_STATUSES)->where('starts_at','>=',now())->orderBy('starts_at')->limit(5)->get();
        return [
            'month'=>$month,'selected'=>$selected,'today'=>$today,'counts'=>$counts,
            'todayCount'=>(clone $base)->where('starts_at','>=',$today->utc())->where('starts_at','<',$today->addDay()->utc())->where('status','!=','cancelled')->count(),
            'upcoming'=>$upcoming,
            'appointments'=>(clone $base)->with(['service','staffMember'])->where('starts_at','>=',$selected->utc())->where('starts_at','<',$selected->addDay()->utc())->orderBy('starts_at')->paginate(10)->withQueryString(),
            'setup'=>app(AgendaSetupService::class)->status($organization),
        ];
    }
}
