@props(['href', 'active' => false, 'icon' => null])
<a class="side-link {{ $active ? 'active' : '' }}" href="{{ $href }}" @if($active) aria-current="page" @endif>
    @if($icon)<x-admin.icon :name="$icon" />@endif
    <span>{{ $slot }}</span>
</a>
