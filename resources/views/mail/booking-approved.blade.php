<p>Your Thunderpoint booking has been updated.</p>

<p>
    Guest: {{ $guestName }}<br>
    Approved areas: {{ implode(', ', $approvedAreaNames) }}<br>
    Nights: {{ $dateRange }}<br>
    Approved by: {{ $approvedByName }}
</p>

@if ($remainingAreaNames !== [])
    <p>Still pending: {{ implode(', ', $remainingAreaNames) }}</p>
@elseif ($allAreasApproved ?? true)
    <p>All requested living areas are now approved.</p>
@else
    <p>No living areas are still awaiting approval.</p>
@endif

<p>See your booking details here: <a href="{{ $dashboardUrl }}">{{ $dashboardUrl }}</a></p>
