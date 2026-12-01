@props(['organization', 'active'])
<nav class="client-tabs" aria-label="Secciones del cliente">
@foreach(['summary'=>'Resumen','access'=>'Acceso','subscription'=>'Suscripción','billing'=>'Cobranza','followup'=>'Seguimiento','history'=>'Historial','privacy'=>'Privacidad'] as $key=>$label)
@if($key !== 'privacy' || auth()->user()->is_super_admin)
<a href="{{ route('admin.organizations.show', [$organization, 'section'=>$key]) }}" @if($active===$key) aria-current="page" @endif>{{ $label }}</a>
@endif
@endforeach
</nav>
