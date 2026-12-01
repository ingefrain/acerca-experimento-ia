@extends('layouts.admin')
@section('title', 'Agenda')
@section('subtitle', 'Calendario semanal · Ciudad de México')
@section('content')
@include('admin.agenda.navigation')
<div class="page-intro"><div><h2>{{ $start->format('d/m/Y') }} — {{ $start->addDays(6)->format('d/m/Y') }}</h2><p>Citas ordenadas por hora en cada día.</p></div></div>
<div class="actions agenda-week-nav"><a class="btn btn-secondary" href="{{ route('admin.appointments.calendar', array_merge(request()->except(['page', 'date']), ['week' => $start->subWeek()->toDateString()])) }}">← Anterior</a><a class="btn btn-secondary" href="{{ route('admin.appointments.calendar') }}">Esta semana</a><a class="btn btn-secondary" href="{{ route('admin.appointments.calendar', array_merge(request()->except(['page', 'date']), ['week' => $start->addWeek()->toDateString()])) }}">Siguiente →</a></div>
@include('admin.agenda.errors')
@include('admin.agenda.appointments.filters')
<div class="agenda-week">@for($offset = 0; $offset < 7; $offset++) @php($day = $start->addDays($offset))<section class="agenda-day"><h2>{{ \App\Models\WorkingHour::DAYS[$day->dayOfWeekIso] }} <small>{{ $day->format('d/m') }}</small></h2>@forelse($appointments->get($day->toDateString(), collect()) as $appointment)@include('admin.agenda.appointments.card')@empty<p class="muted">Sin citas</p>@endforelse</section>@endfor</div>
@endsection
