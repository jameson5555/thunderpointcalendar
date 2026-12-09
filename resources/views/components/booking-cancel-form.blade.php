@props(['group', 'label' => 'Cancel Stay'])

<form method="POST" action="{{ route('admin.bookings.cancel', $group) }}" class="mt-4">
    @csrf
    @method('PATCH')
    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full border border-[var(--tp-error)] bg-[rgba(145,60,25,0.1)] px-4 py-2 text-sm font-semibold uppercase tracking-[0.16em] text-[var(--tp-error)]">{{ $label }}</button>
</form>
