<link rel="stylesheet" href="{{ asset('assets/admin/smart-link-statistics.css') }}?v={{ filemtime(public_path('assets/admin/smart-link-statistics.css')) }}">
<section class="card smart-statistics" aria-labelledby="smart-statistics-title">
<div class="smart-statistics-header"><div><h2 id="smart-statistics-title">Accesos al enlace</h2><p class="muted">Últimos 30 días · {{ $statistics['total'] }} accesos con redirección</p></div>
<nav aria-label="Agrupación del gráfico">@foreach(['day'=>'Día','week'=>'Semana','month'=>'Mes'] as $key=>$label)<a class="btn btn-secondary" href="{{ route('admin.smart-links.show', [$link, 'group'=>$key]) }}" @if($statistics['group']===$key) aria-current="true" @endif>{{ $label }}</a>@endforeach</nav></div>
@php($maximum = max(1, max(array_column($statistics['buckets'], 'count'))))
<svg class="smart-statistics-chart" viewBox="0 0 640 190" role="img" aria-labelledby="smart-chart-title smart-chart-description">
<title id="smart-chart-title">Accesos agrupados por {{ ['day'=>'día','week'=>'semana','month'=>'mes'][$statistics['group']] }}</title>
<desc id="smart-chart-description">{{ $statistics['total'] }} accesos. La tabla siguiente contiene los valores completos. Las semanas y meses incluyen sólo los días del periodo mostrado.</desc>
@foreach([0,1,2,3,4] as $tick)
<line x1="35" y1="{{ 150-$tick*32 }}" x2="630" y2="{{ 150-$tick*32 }}" stroke="#e2e8f0" />
<text x="28" y="{{ 154-$tick*32 }}" text-anchor="end">{{ round($maximum*$tick/4, 1) }}</text>
@endforeach
@foreach($statistics['buckets'] as $bucket)
@php($width = 590/count($statistics['buckets']))
<rect x="{{ 38+$loop->index*$width }}" y="{{ 150-128*$bucket['count']/$maximum }}" width="{{ max(2,$width-5) }}" height="{{ 128*$bucket['count']/$maximum }}" rx="3" fill="#7c3aed"><title>{{ $bucket['label'] }}: {{ $bucket['count'] }} accesos</title></rect>
@if($loop->index % max(1,(int)ceil(count($statistics['buckets'])/8)) === 0 || $loop->last)<text x="{{ 38+$loop->index*$width }}" y="174">{{ $bucket['label'] }}</text>@endif
@endforeach
</svg>
@if(!$statistics['total'])<p class="muted">No hay accesos con redirección en este periodo.</p>@endif
<div class="smart-statistics-breakdown">
@foreach(['origins'=>'Origen','devices'=>'Dispositivo estimado'] as $key=>$heading)
<div><h3>{{ $heading }}</h3>@foreach($statistics[$key] as $label=>$count)
@php($percentage = $statistics['total'] ? round(100*$count/$statistics['total'], 1) : 0)
<div class="smart-statistics-label"><span>{{ $label }}</span><span>{{ $count }} · {{ $percentage }}%</span></div>
<progress max="100" value="{{ $percentage }}" aria-label="{{ $heading }}: {{ $label }}, {{ $count }} accesos, {{ $percentage }} por ciento"></progress>
@endforeach</div>
@endforeach
</div>
<p class="muted">Accesos, no personas únicas. QR y NFC corresponden al enlace utilizado; el dispositivo se estima a partir del navegador.</p>
@if($statistics['unavailable'])<p class="muted">{{ $statistics['unavailable'] }} intentos sin cobertura, excluidos del gráfico y porcentajes.</p>@endif
<details><summary>Ver valores del gráfico</summary><table><thead><tr><th>Inicio del grupo dentro del periodo</th><th>Accesos</th></tr></thead><tbody>@foreach($statistics['buckets'] as $bucket)<tr><td>{{ $bucket['label'] }}</td><td>{{ $bucket['count'] }}</td></tr>@endforeach</tbody></table></details>
</section>
