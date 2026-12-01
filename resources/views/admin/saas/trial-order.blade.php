@extends('layouts.admin')
@section('title', 'Revisar contratación después de la prueba')
@section('content')
@include('admin.agenda.errors')
<section class="card">
    <h2>Tu preferencia guardada</h2>
    <p>{{ $selection->plan->name }} · {{ $selection->amount }} {{ $selection->currency }}/mes</p>
    @include('admin.saas.trial-solutions', ['rows' => $selection->solutions])
</section>
<section class="card">
    <h2>Condiciones actuales para contratar</h2>
    <p><strong>{{ $review['terms']['name'] }}</strong> · {{ $review['terms']['amount'] }} {{ $review['terms']['currency'] }}/mes</p>
    <p>{{ $review['terms']['description'] }}</p>
    <ul>
    @foreach($review['terms']['snapshot']['solutions'] as $row)
        <li>{{ $row['solution_name_snapshot'] }}
        @foreach($row['limits'] as $metric => $value)
            · {{ \App\Services\CommercialSolutionMetrics::forSolution(\App\Models\CommercialSolution::find($row['commercial_solution_id'])->slug)[$metric]['label'] ?? $metric }}:
            {{ $value === null ? 'Sin límite contractual' : number_format($value) }}
        @endforeach
        </li>
    @endforeach
    </ul>
    <p>Compara estas condiciones con tu preferencia. El precio no queda reservado indefinidamente. Si cambia antes de enviar, te pediremos revisarlo otra vez.</p>
    <p>Una orden anterior cancelada se conserva sin reabrirse. Las operaciones pendientes de conciliación bloquean una nueva emisión. Una orden pendiente existente conserva sus condiciones originales.</p>
    <form method="POST" action="{{ route('admin.trial.order.store') }}">
        @csrf
        <input type="hidden" name="selection_id" value="{{ $selection->id }}">
        <input type="hidden" name="quote" value="{{ $review['token'] }}">
        <label><input type="checkbox" name="confirm_conditions" value="1" required> Revisé y acepto las condiciones actuales para generar la primera orden.</label>
        <button class="btn primary" type="submit">Generar orden para contratar y pagar</button>
    </form>
    <p>Esta acción no realiza el pago ni activa servicios. Después podrás pagar mediante el checkout individual de Cargos.</p>
    <a href="{{ route('admin.subscription') }}">Volver a Mi plan</a>
</section>
@endsection
