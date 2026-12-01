@php
$month=$agenda['month']; $selected=$agenda['selected'];
$gridStart=$month->startOfWeek(0); $gridEnd=$month->endOfMonth()->endOfWeek(6);
$states=\App\Models\Appointment::STATUSES;
@endphp
<div class="client-agenda-grid"><section class="card client-calendar" aria-labelledby="dashboard-calendar-title">
<div class="client-calendar-heading"><h2 id="dashboard-calendar-title">{{ $month->locale('es')->translatedFormat('F Y') }}</h2><nav aria-label="Mes del calendario"><a class="btn btn-secondary client-calendar-arrow" aria-label="Mes anterior" href="{{ route('admin.dashboard',['month'=>$month->subMonth()->format('Y-m')]) }}">‹</a><a class="btn btn-secondary client-calendar-arrow" aria-label="Mes siguiente" href="{{ route('admin.dashboard',['month'=>$month->addMonth()->format('Y-m')]) }}">›</a><a class="btn btn-secondary" href="{{ route('admin.dashboard') }}">Hoy</a></nav></div>
<div class="client-calendar-week" aria-hidden="true">@foreach(['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'] as $weekday)<span>{{ $weekday }}</span>@endforeach</div>
<div class="client-calendar-days">
@for($day=$gridStart;$day<=$gridEnd;$day=$day->addDay())
@if(!$day->isSameMonth($month))<span class="client-calendar-outside" aria-hidden="true">{{ $day->day }}</span>@else
@php($dayCounts=$agenda['counts'][$day->toDateString()] ?? [])
<a class="client-calendar-day {{ $day->isSameDay($selected) ? 'selected' : '' }}" href="{{ route('admin.dashboard',['month'=>$month->format('Y-m'),'day'=>$day->toDateString()]) }}#day-appointments" aria-label="{{ $day->format('d/m/Y') }}: {{ array_sum($dayCounts) }} citas" @if($day->isSameDay($selected)) aria-current="date" @endif><strong>{{ $day->day }}</strong><span class="client-calendar-indicators">@foreach($dayCounts as $state=>$number)<span class="client-status {{ $state }}" title="{{ $states[$state] ?? $state }}: {{ $number }}"><span class="client-status-dot"></span>{{ $number }}<span class="sr-only"> {{ $states[$state] ?? $state }}</span></span>@endforeach</span></a>
@endif
@endfor
</div><div class="client-calendar-legend">@foreach($states as $state=>$label)<span class="client-status {{ $state }}"><span class="client-status-dot"></span>{{ $label }}</span>@endforeach</div>
<section id="day-appointments" tabindex="-1"><h3>Citas del {{ $selected->format('d/m/Y') }}</h3>@forelse($agenda['appointments'] as $appointment)<a class="attention-row" href="{{ route('admin.appointments.show',$appointment) }}"><span><strong>{{ $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('H:i') }} · {{ $appointment->customer_name }}</strong><small>{{ $appointment->service?->name }} · {{ $appointment->staffMember?->name }}</small></span><span class="client-status {{ $appointment->status }}">{{ $states[$appointment->status] }}</span></a>@empty<p>No hay citas para este día.</p>@endforelse{{ $agenda['appointments']->links() }}</section></section>
<section class="card"><div class="section-heading"><h2>Próximas citas</h2><a class="btn btn-secondary" href="{{ route('admin.appointments.index') }}">Ver todas</a></div>@forelse($agenda['upcoming'] as $appointment)<a class="attention-row" href="{{ route('admin.appointments.show',$appointment) }}"><span><strong>{{ $appointment->starts_at->setTimezone(config('acerca.timezone'))->format('d/m H:i') }} · {{ $appointment->customer_name }}</strong><small>{{ $appointment->service?->name }}</small></span><span class="client-status {{ $appointment->status }}">{{ $states[$appointment->status] }}</span></a>@empty<p>No tienes próximas citas pendientes o confirmadas.</p>@endforelse</section></div>
