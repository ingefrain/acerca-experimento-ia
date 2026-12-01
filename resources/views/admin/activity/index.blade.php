@extends('layouts.admin')
@section('title', 'Actividad del sitio')
@section('subtitle', 'Presencia reciente estimada')
@section('content-page-heading', true)
@section('content')
<link rel="stylesheet" href="{{ asset('assets/presence/monitor.css') }}?v={{ filemtime(public_path('assets/presence/monitor.css')) }}">
<section class="presence-monitor" data-monitor data-endpoint="{{ route('admin.activity.status', [], false) }}">
    <div class="presence-heading"><div><h1>Actividad del sitio</h1><p>Señales cada 30 segundos · Ventana de 90 segundos</p></div><button type="button" class="btn btn-primary" data-refresh>Actualizar</button></div>
    <p class="presence-state" role="status" aria-live="polite" data-state>Monitor sin datos confiables</p>
    <div class="presence-counts">
        <article><span>Visitantes activos estimados</span><strong data-total>—</strong></article>
        <article><span>Usuarios identificados</span><strong data-identified>—</strong></article>
        <article><span>Visitantes anónimos</span><strong data-anonymous>—</strong></article>
    </div>
    <p data-health>Comprobando almacenamiento y señales…</p>
    <dl class="presence-times"><div><dt>Última señal recibida</dt><dd data-signal>—</dd></div><div><dt>Última actualización</dt><dd data-updated>—</dd></div></dl>
    <h2>Usuarios identificados</h2>
    <p>Se muestra la sección más reciente por usuario, hasta 100 filas. Los visitantes anónimos sólo se agregan al contador.</p>
    <div class="presence-users" data-users></div>
    <p class="presence-warning">La ausencia de actividad no garantiza que no haya pagos, operaciones financieras ni trabajos en curso. Revise las colas y procesos antes de iniciar mantenimiento.</p>
    <p class="presence-help">Esta pantalla no se cuenta. Pestañas ocultas o sin interacción durante cinco minutos, JavaScript bloqueado, conexiones interrumpidas y navegadores sin sesión pueden limitar la precisión. El monitor necesita una primera señal y 90 segundos de observación; perder la caché reinicia esa comprobación.</p>
</section>
<script defer src="{{ asset('assets/presence/monitor.js') }}?v={{ filemtime(public_path('assets/presence/monitor.js')) }}"></script>
@endsection
