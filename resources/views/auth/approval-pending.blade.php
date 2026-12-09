@php
    $declined = session('approvalDeclined', false);
    $title = $declined ? 'Account request declined' : 'Approval pending';
    $contactEmail = config('thunderpoint.approval_contact_email');
@endphp

<x-guest-layout :title="$title">
    <div class="space-y-5">
        <div class="space-y-2">
            <p class="tp-meta text-[var(--tp-status)]">Account access</p>
            <h1 class="tp-heading-page">{{ $title }}</h1>
        </div>

        <div class="rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] p-4 text-sm leading-6 text-[var(--tp-muted)]">
            @if ($declined && $contactEmail)
                <p>If you think this was a mistake, email us to ask us to reconsider. Include the email you used to register and how you’re connected to Thunder Point.</p>
                <a href="mailto:{{ $contactEmail }}" class="tp-link my-1 inline-block min-h-11 break-all py-2">{{ $contactEmail }}</a>
            @elseif ($declined)
                If you think this was a mistake, contact the Thunder Point member who referred you or a Thunder Point administrator. Share the email you used to register and how you’re connected to Thunder Point.
            @else
                Once an admin approves your account, you can sign in from the home page and open the calendar. If approval has already gone through, try signing in again.
            @endif
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <a href="{{ route('home') }}" class="tp-button-secondary">Return home</a>
        </div>
    </div>
</x-guest-layout>
