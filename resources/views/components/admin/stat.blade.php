@props(['label', 'value', 'icon' => 'home', 'accent' => false])
<div {{ $attributes->class(['stat-card', 'stat-card-accent' => $accent]) }}>
    <span class="stat-icon"><x-admin.icon :name="$icon" :size="22" /></span>
    <span class="stat-label">{{ $label }}</span>
    <strong class="stat-value">{{ is_numeric($value) ? number_format($value) : $value }}</strong>
</div>
