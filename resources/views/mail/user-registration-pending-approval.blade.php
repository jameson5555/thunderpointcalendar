<p>A new Thunderpoint user has registered and is waiting for approval.</p>

<p>
    Name: {{ $pendingUserName }}<br>
    Email: {{ $pendingUserEmail }}<br>
    @if (filled($referral ?? null))
        Referral: {{ $referral }}<br>
    @endif
    Registered: {{ $registeredAt }}
</p>

<p>Review pending users here: <a href="{{ $adminUrl }}">{{ $adminUrl }}</a></p>
