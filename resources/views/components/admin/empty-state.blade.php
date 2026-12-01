@props(['title', 'description', 'href' => null, 'action' => 'Crear', 'icon' => null])
<div class="empty-state">
    <div class="empty-icon"><x-admin.icon :name="$icon ?? ($href ? 'plus' : 'search')" :size="25" /></div>
    <h3>{{ $title }}</h3>
    <p>{{ $description }}</p>
    @if($href)<x-admin.button :href="$href">{{ $action }}</x-admin.button>@endif
</div>
