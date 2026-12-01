@props(['readiness', 'compact' => false])
<section class="card client-readiness {{ $compact ? 'client-readiness--compact' : '' }}" aria-labelledby="client-readiness-heading">
    @if($compact)
        <div class="section-heading"><div><h2 id="client-readiness-heading">{{ $readiness['all_ready'] ? 'Tus servicios están listos' : 'Puesta en marcha' }}</h2>
        <p>{{ $readiness['all_ready'] ? 'La configuración de los servicios de tu plan está completa.' : 'Consulta qué falta para comenzar a usar tus servicios.' }}</p></div>
        @if($readiness['percent'] !== null)<strong>{{ $readiness['percent'] }}% configurado</strong>@endif</div>
        @if($readiness['percent'] !== null)<progress value="{{ $readiness['percent'] }}" max="100" aria-label="Progreso de configuración de servicios">{{ $readiness['percent'] }}%</progress>@endif
        <a class="btn btn-secondary" href="{{ route('admin.welcome.show') }}">{{ $readiness['all_ready'] ? 'Revisar servicios' : 'Ver qué falta' }} →</a>
    @else
        <div class="section-heading"><div><h2 id="client-readiness-heading">{{ $readiness['all_ready'] ? 'Tus servicios están listos' : ($readiness['account_attention'] ? 'Tu cuenta necesita atención' : (!$readiness['has_services'] ? 'Servicios por confirmar' : 'Completa la configuración de tu negocio')) }}</h2>
        <p>@if($readiness['account_attention'])El equipo ACERCA debe revisar el estado de la cuenta para habilitar tus servicios.@elseif(!$readiness['has_services'])El equipo ACERCA confirmará qué servicios están disponibles para tu negocio.@elseif($readiness['all_ready'])Las configuraciones aplicables están completas. Tus servicios están listos para usarse.@else Tu cuenta está activa, pero todavía necesitamos completar algunas configuraciones para que puedas utilizar todos los servicios disponibles en tu plan.@endif</p></div>
        @if($readiness['percent'] !== null)<strong>{{ $readiness['completed_requirements'] }} de {{ $readiness['total_requirements'] }} requisitos completos</strong>@endif</div>
        @if($readiness['percent'] !== null)
            <progress value="{{ $readiness['percent'] }}" max="100" aria-label="Progreso de configuración de servicios">{{ $readiness['percent'] }}%</progress>
        @endif
        @if(!$readiness['has_services'])
            <div class="client-readiness-empty" role="status"><strong>Servicios por confirmar</strong>
                <p>{{ $readiness['account_attention'] ? 'El equipo ACERCA debe revisar el estado de tu cuenta antes de habilitar los servicios.' : 'El equipo ACERCA debe confirmar qué servicios están disponibles para tu negocio.' }}</p>
                @if($readiness['contact_url'])<a class="btn btn-secondary" href="{{ $readiness['contact_url'] }}">Solicitar ayuda a ACERCA</a>@endif
            </div>
        @else
            <p class="client-readiness-count" role="status">{{ $readiness['ready_count'] }} de {{ count($readiness['services']) }} servicios listos para utilizarse.</p>
            <div class="client-service-list">
                @foreach($readiness['services'] as $service)
                    <article class="client-service client-service--{{ $service['state'] }}" aria-labelledby="client-service-{{ $loop->index }}">
                        <header class="client-service-heading"><h3 id="client-service-{{ $loop->index }}">{{ $service['name'] }}</h3>
                            <span class="client-service-state" role="status">{{ $service['state_label'] }}</span></header>
                        <p>{{ $service['summary'] }}</p>
                        <ul class="client-service-requirements">
                            @foreach($service['requirements'] as $requirement)
                                <li class="{{ $requirement['done'] ? 'is-done' : 'is-pending' }}">
                                    <span class="client-service-mark" aria-hidden="true">{{ $requirement['done'] ? '✓' : '○' }}</span>
                                    <span><strong>{{ $requirement['label'] }}</strong>@if(!$requirement['done'])<small>{{ $requirement['message'] }}</small>
                                        @if($requirement['action_url'] && $requirement['action_url'] !== $service['action_url'])<a class="client-requirement-action" href="{{ $requirement['action_url'] }}">{{ $requirement['action_label'] }} →</a>@endif
                                    @endif</span>
                                    <span class="client-service-result">{{ $requirement['done'] ? 'Listo' : 'Pendiente' }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if($service['action_url'])<a class="btn btn-secondary" href="{{ $service['action_url'] }}">{{ $service['action_label'] }} →</a>
                        @elseif($service['state'] === 'pending')<p class="client-service-help">Pide a la persona administradora del negocio que complete la configuración.</p>@endif
                    </article>
                @endforeach
            </div>
        @endif
    @endif
</section>
