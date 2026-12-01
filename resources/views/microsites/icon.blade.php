<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
@switch($type)
    @case('whatsapp')<path d="M20 11.5a8 8 0 0 1-11.7 7.1L4 20l1.4-4.2A8 8 0 1 1 20 11.5Z"/><path d="M9 8.5c.4 3 2.4 5 5.5 6l1.4-1.3"/>@break
    @case('instagram')<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>@break
    @case('facebook')<path d="M15 21v-8h3l.5-4H15V7c0-1.2.5-2 2-2h2V2.5A17 17 0 0 0 16.5 2C13 2 11 4 11 7v2H8v4h3v8"/>@break
    @case('maps')<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>@break
    @case('reviews')<path d="m12 2 3 6 6.6 1-4.8 4.7 1.1 6.6L12 17.2l-5.9 3.1 1.1-6.6L2.4 9 9 8Z"/>@break
    @case('menu')<path d="M4 5h16M4 10h16M4 15h16M4 20h11"/>@break
    @case('appointment')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M9 15l2 2 4-4"/>@break
    @default<path d="M10 13a5 5 0 0 0 7 .3l2-2a5 5 0 0 0-7-7l-1.3 1.3M14 11a5 5 0 0 0-7-.3l-2 2a5 5 0 0 0 7 7l1.3-1.3"/>
@endswitch
</svg>
