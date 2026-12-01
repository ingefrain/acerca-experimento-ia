@extends('layouts.admin')
@section('title', 'Confirmación de pago')
@section('subtitle', 'Estado del pago con Mercado Pago')
@section('content')
<section class="card" aria-labelledby="billing-return-title">
@if($confirmed)
<span class="badge subscription-active">Pago confirmado</span>
<h2 id="billing-return-title">Tu pago ya fue confirmado.</h2>
<p>El movimiento aparece en tu historial y el saldo del cargo fue actualizado.</p>
@else
<span class="badge charge-pending">Confirmación pendiente</span>
<h2 id="billing-return-title">Estamos confirmando tu pago.</h2>
<p>Mercado Pago puede tardar unos momentos en notificarnos. No registres el pago manualmente ni intentes pagarlo otra vez.</p>
@endif
@if($charge)<p><strong>{{ $charge->concept }}</strong></p>@endif
<p><a class="btn" href="{{ route('admin.subscription') }}">Volver a Mi plan</a></p>
</section>
@endsection
