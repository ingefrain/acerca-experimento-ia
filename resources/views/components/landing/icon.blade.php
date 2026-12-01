@props(['name'])
<svg {{ $attributes->merge(['class' => 'ui-icon']) }} xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
@switch($name)
    @case('arrow') <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/> @break
    @case('chevron') <path d="m9 18 6-6-6-6"/> @break
    @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
    @case('star') <path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.8 1-6.1-4.4-4.3 6.1-.9z"/> @break
    @case('menu-book') <path d="M12 7v14M3 18V4a2 2 0 0 1 2-2h3a4 4 0 0 1 4 4 4 4 0 0 1 4-4h3a2 2 0 0 1 2 2v14h-5a4 4 0 0 0-4 3 4 4 0 0 0-4-3z"/> @break
    @case('calendar') <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/> @break
    @case('message') <path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-4-.9L3 21l2-5a9 9 0 0 1-1-4 8.5 8.5 0 0 1 17-.5z"/> @break
    @case('scan') <path d="M4 9V5a1 1 0 0 1 1-1h4M15 4h4a1 1 0 0 1 1 1v4M20 15v4a1 1 0 0 1-1 1h-4M9 20H5a1 1 0 0 1-1-1v-4M4 12h16"/> @break
    @case('link') <path d="M10 13a5 5 0 0 0 7 .5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/> @break
    @case('hand') <path d="M8 13V6a2 2 0 0 1 4 0v5M12 11V5a2 2 0 0 1 4 0v6M16 11V7a2 2 0 0 1 4 0v8a7 7 0 0 1-7 7h-2a7 7 0 0 1-5-2l-4-4a2 2 0 0 1 3-3l3 3"/> @break
    @case('globe') <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/> @break
    @case('monitor') <rect x="2" y="3" width="20" height="15" rx="2"/><path d="M8 22h8M12 18v4"/> @break
    @case('utensils') <path d="M4 2v8a4 4 0 0 0 8 0V2M8 2v20M19 2c-2 2-3 5-3 9v2h3v9"/> @break
    @case('sparkles') <path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 17l.6 1.4L21 19l-1.4.6L19 21l-.6-1.4L17 19l1.4-.6z"/> @break
    @case('refresh') <path d="M20 7v5h-5M4 17v-5h5M5.8 9A7 7 0 0 1 18 6l2 1M4 17l2 1a7 7 0 0 0 12.2-3"/> @break
    @case('chart') <path d="M3 3v18h18M7 16l4-5 3 2 5-7"/> @break
    @case('pin') <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/> @break
    @case('check') <path d="m5 12 4 4L19 6"/> @break
    @case('phone') <rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 18h4"/> @break
    @case('people') <circle cx="9" cy="7" r="3"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M16 4a3 3 0 0 1 0 6M19 14a6 6 0 0 1 3 5v2"/> @break
    @case('gift') <rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13M12 8H8a3 3 0 1 1 3-3l1 3Zm0 0h4a3 3 0 1 0-3-3l-1 3Z"/> @break
    @case('coffee') <path d="M4 9h13v7a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9ZM17 10h2a3 3 0 0 1 0 6h-2M6 2c-2 2 2 3 0 5M11 2c-2 2 2 3 0 5M16 2c-2 2 2 3 0 5"/> @break
@endswitch
</svg>
