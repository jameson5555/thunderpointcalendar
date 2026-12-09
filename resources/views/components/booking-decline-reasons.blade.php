@props(['areas'])

@php($declines = $areas->filter(fn ($area) => filled($area['reason'])))

@if ($declines->isNotEmpty())
    <ul class="mt-3 space-y-1 text-sm leading-6 text-[var(--tp-muted)]">
        @foreach ($declines as $area)
            <li class="break-words"><span class="font-semibold">{{ $area['name'] }} was declined.</span> {{ $area['reason'] }}</li>
        @endforeach
    </ul>
@endif
