@props(['label' => 'Más acciones'])
<details class="action-menu" data-action-menu>
    <summary aria-label="{{ $label }}"><x-admin.icon name="more" :size="20" /></summary>
    <div class="action-menu-content" role="group" aria-label="{{ $label }}">{{ $slot }}</div>
</details>
