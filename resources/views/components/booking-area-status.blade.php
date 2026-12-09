@props(['area', 'colors', 'showStatus' => false])

<span class="tp-chip border-transparent" style="background-color: {{ $colors['background'] ?? 'var(--tp-brown-strong)' }}; color: {{ $colors['foreground'] ?? '#fffdf5' }};">
    {{ $area['name'] }}@if ($showStatus) — {{ $area['status'] }}@endif
</span>
