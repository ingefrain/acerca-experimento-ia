@extends('labor.terminals.layout')
@section('content')
<script src="{{ asset('assets/employee/geolocation.js') }}" defer></script><script src="{{ asset('assets/employee/terminal.js') }}" defer></script>
<section class="card" id="terminal" data-cancel-url="{{ route($kiosk?'labor.flow.terminal.kiosk.cancel':'labor.flow.terminal.cancel',$org) }}" data-key="{{ $org }}:{{ $t->id }}" data-kiosk="{{ $kiosk?'1':'0' }}" data-mark-url="{{ route($kiosk?'labor.flow.terminal.kiosk.mark':'labor.flow.terminal.mark',$org) }}" data-challenge-url="{{ route('labor.flow.terminal.challenge',$org) }}">
<h1>{{ $kiosk?'Checar con número y PIN':'Terminal portátil' }}</h1><h2>{{ $center->name }}</h2><p>{{ $point->name }} · Confirma el lugar antes de checar.</p>
@if(!$kiosk && (config('attendance.offline_enabled') || config('attendance.collective_enabled')))
<p><a class="button" href="{{ route('labor.offline.index',$org) }}">Capturar cuadrilla / preparar offline</a></p>
@endif
@if(!$kiosk)
<section class="terminal-qr"><button id="terminal-qr" type="button">Generar QR dinámico</button><div id="terminal-qr-result" hidden><img id="terminal-qr-image" width="224" height="224" alt="QR temporal para checar"><p id="terminal-qr-expiry" role="status"></p></div><p>Varios trabajadores pueden escanearlo desde sus navegadores vinculados. El QR por sí solo no acredita presencia.</p></section>
@endif
<form id="terminal-identify" method="POST" autocomplete="off" action="{{ route($kiosk?'labor.flow.terminal.kiosk.identify':'labor.flow.terminal.assist',$org) }}">@csrf
@if($kiosk)<label>Número de empleado<input name="number" autocomplete="off" autocapitalize="characters" maxlength="32" required></label><label>PIN laboral<input name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="off" required></label><div id="terminal-periods" hidden><label>Relación<select name="employment_id"></select></label><p>Vuelve a escribir el PIN para confirmar la relación elegida.</p></div><button>Continuar</button>
@else<h2>Captura asistida</h2><label>Trabajador<select name="employment_id" required>@foreach($periods as $p)<option value="{{ $p->id }}">{{ $p->display_name }} · Desde {{ $p->starts_on }}</option>@endforeach</select></label><label>Motivo<input name="reason" minlength="8" maxlength="240" placeholder="Por ejemplo: sin teléfono disponible" required></label><p>Quedarás como autor de la declaración; el trabajador será su sujeto.</p><button>Consultar acciones del trabajador</button>@endif
</form>
<div id="terminal-worker" hidden><h2 id="terminal-worker-name"></h2><p id="terminal-state" class="attendance-state" role="status"></p><form id="terminal-actions"><div class="flow-actions attendance-actions" id="terminal-buttons"></div></form>@include('labor.geo.preview')<details id="terminal-schedule" hidden><summary>Horario y descanso</summary><p id="terminal-schedule-text"></p></details><button id="terminal-cancel" type="button">Cancelar y limpiar</button></div>
<div class="attendance-feedback" id="terminal-feedback" role="status" aria-live="polite"></div><button id="terminal-retry" type="button" hidden>Recuperar el mismo checado</button><button id="terminal-rejected" type="button" hidden>Limpiar intento rechazado</button>
@if($kiosk)<a href="{{ route('labor.flow.terminal.exit',$org) }}">Finalizar terminal (responsable)</a>@else<a href="{{ route('labor.flow.terminal.index',$org) }}">Administrar terminales</a>@endif
</section>
@endsection
