@can('internal')
<details class="card client-activity"><summary>Actividad del cliente <span class="muted">Métricas y uso reciente</span></summary><div class="ops-client-head"><div><h2>Estado del cliente</h2><p>{{ $health['activity_label'] }}</p></div><x-admin.health :status="$health['health']" /></div>
@if($health['reasons'])<p class="ops-meta">{{ implode(' · ', $health['reasons']) }}</p>@endif
<div class="ops-stat-grid"><div><strong>{{ $organization->active_smart_links_count }}</strong><span>Smart Links activos</span></div>
@foreach(['visits'=>'Visitas','leads'=>'Leads nuevos','appointments'=>'Citas creadas'] as $key=>$label)<div><strong>{{ $usage[$key]['recent'] }}</strong><span>{{ $label }} · 30 días</span><small>{{ $usage[$key]['trend'] === null ? 'Sin datos suficientes' : ($usage[$key]['trend']>0 ? '+' : '').$usage[$key]['trend'].'% vs 30 días anteriores' }}</small><small>Periodo anterior: {{ $usage[$key]['previous'] }}</small></div>@endforeach
<div><strong>{{ $usage['nfc'] }} / {{ $usage['qr'] }}</strong><span>NFC / QR · 30 días</span></div><div><strong>{{ $organization->future_appointments_count }}</strong><span>Citas futuras pendientes o confirmadas</span></div>
<div><strong>{{ $organization->microsites_count }}</strong><span>Micrositios</span></div><div><strong>{{ $organization->menus_count }}</strong><span>Menús</span></div><div><strong>{{ $organization->users_count }}</strong><span>Usuarios asociados</span></div></div>
<p class="ops-meta">La salud es una señal para seguimiento, no un bloqueo automático. Configurar todos los módulos es opcional. Las tendencias de citas miden altas, incluyendo citas canceladas.</p></details>

@endcan
