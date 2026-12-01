@php($laborNavGroups=$laborNavGroups??\App\Attendance\LaborNavigation::groups(auth()->user(),(int)($org??$organization->id??0)))
@if($laborNavGroups)<nav class="labor-section-nav" data-labor-navigation aria-label="Tareas de Control de asistencia">@foreach($laborNavGroups as $label=>$links)
@php($activeGroup=collect($links)->contains(fn($link)=>\App\Attendance\LaborNavigation::active($link)))
<details name="labor-navigation-groups" @class(['is-active'=>$activeGroup])><summary>{{ $label }}@if($activeGroup)<span class="sr-only"> · Sección actual</span>@endif</summary><ul>@foreach($links as $link)<li><a href="{{ $link['url'] }}" @if(\App\Attendance\LaborNavigation::active($link)) aria-current="page" @endif>{{ $link['label'] }}</a></li>@endforeach</ul></details>@endforeach</nav>@endif
