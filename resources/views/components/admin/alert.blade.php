@props(['variant' => 'info'])
<div {{ $attributes->class(['alert', 'alert-'.$variant]) }} role="{{ $variant === 'error' ? 'alert' : 'status' }}">
    <x-admin.icon :name="$variant === 'success' ? 'check' : ($variant === 'info' ? 'info' : 'warning')" />
    <div>{{ $slot }}</div>
</div>
