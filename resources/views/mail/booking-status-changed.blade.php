<p>{{ $message }}</p>

<p>
    Guest: {{ $guestName }}<br>
    Living areas: {{ implode(', ', $areaNames) }}<br>
    Nights: {{ $dateRange }}
</p>

@if ($reason !== null)
    <p>Reason: {{ $reason }}</p>
@endif

<p><a href="{{ $dashboardUrl }}">View your bookings</a></p>
