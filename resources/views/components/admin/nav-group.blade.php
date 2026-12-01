@props(['label', 'open' => false])
<details class="nav-group" aria-label="{{ $label }}" @if($open) open @endif>
    <summary><span>{{ $label }}</span><x-admin.icon name="chevron" :size="16" /></summary>
    <div class="nav-group-links">{{ $slot }}</div>
</details>
