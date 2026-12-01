@props(['variant' => 'primary', 'href' => null, 'type' => 'button'])
@php
    $writeLink = $href && preg_match('~/admin/.*(?:/create|/edit)(?:\?|$)~', $href);
    $canShow = !$writeLink || \Illuminate\Support\Facades\Gate::allows('operate');
    if ($writeLink && str_contains($href, '/admin/organizations')) {
        $organization = app(\App\Tenancy\OrganizationContext::class)->organization;
        $canShow = str_contains($href, '/create')
            ? \Illuminate\Support\Facades\Gate::allows('create', \App\Models\Organization::class)
            : (auth()->user()?->is_super_admin || ($organization && \Illuminate\Support\Facades\Gate::allows('update', $organization)));
    }
@endphp
@if($canShow)
@if($href)
<a href="{{ $href }}" {{ $attributes->class(['btn', 'btn-'.$variant]) }}>{{ $slot }}</a>
@else
<button type="{{ $type }}" {{ $attributes->class(['btn', 'btn-'.$variant]) }}>{{ $slot }}</button>
@endif
@endif
