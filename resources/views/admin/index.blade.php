<x-app-layout :title="$isAdminView ? 'Administration' : 'Area management'">
    <x-slot name="header">
        <div>
            <p class="tp-meta text-[var(--tp-text-accent)]">Admin</p>
            <h1 class="mt-2 tp-heading-page">{{ $isAdminView ? 'Thunderpoint administration' : 'Poobah area management' }}</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-[var(--tp-muted)]">{{ $isAdminView ? 'Approve people and bookings, manage areas, and assign roles.' : 'Review stays for your areas and update their settings.' }}</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl px-3 py-8 sm:px-6 lg:px-8">
        @php
            $livingAreaColorMap = $livingAreas->mapWithKeys(fn ($area) => [$area->name => [
                'background' => $area->deep_color,
                'foreground' => $area->labelColor(),
            ]]);
            $paymentLabels = [
                'unpaid' => 'Pay later',
                'pending' => 'Payment selected',
                'submitted' => 'Payment submitted',
            ];
            $draftBookingCount = $bookingGroups->where('has_pending', true)->count();
            $activeBookingCount = $bookingGroups->where('has_pending', false)->where('has_confirmed', true)->count();
            $completedBookingCount = $bookingGroups->count() - $draftBookingCount - $activeBookingCount;
        @endphp

        <x-error-summary :errors="$errors" class="mb-6" />

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="space-y-6">
                <section class="tp-surface tp-surface--guidance p-5 sm:p-6">
                    <div class="space-y-5">
                        <div>
                            <p class="tp-meta">Start here</p>
                            <h2 class="mt-2 tp-heading-section">Bookings to review and update</h2>
                            <p class="mt-2 max-w-3xl text-sm leading-6 text-[var(--tp-muted)]">
                                {{ $isAdminView
                                    ? 'Review booking details first, then approve drafts or update confirmed stays. Area settings stay available in the right column while you work.'
                                    : 'Review the bookings for the areas you manage first, then approve drafts or update confirmed stays. Your area settings stay available in the right column.' }}
                            </p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface)] px-4 py-3">
                                <p class="tp-meta">Needs approval</p>
                                <p class="mt-2 font-display text-3xl text-[var(--tp-bark)]">{{ $draftBookingCount }}</p>
                            </div>
                            <div class="rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface)] px-4 py-3">
                                <p class="tp-meta">Confirmed stays</p>
                                <p class="mt-2 font-display text-3xl text-[var(--tp-bark)]">{{ $activeBookingCount }}</p>
                            </div>
                            <div class="rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface)] px-4 py-3">
                                <p class="tp-meta">Closed items</p>
                                <p class="mt-2 font-display text-3xl text-[var(--tp-bark)]">{{ $completedBookingCount }}</p>
                            </div>
                        </div>
                    </div>
                </section>

                <section>
                    <div>
                        <div>
                            <p class="tp-meta">Booking queue</p>
                            <h2 class="mt-2 tp-heading-section">All booking groups for this page</h2>
                        </div>
                        <p class="mt-2 text-sm leading-6 text-[var(--tp-muted)]">Newest stays and requests appear first.</p>
                    </div>
                </section>

                <div class="grid gap-4">
                    @forelse ($bookingGroups as $booking)
                        @php
                            $statusClass = match ($booking['status']) {
                                'active' => 'text-[var(--tp-status)]',
                                'mixed' => 'text-[var(--tp-status)]',
                                default => 'text-[var(--tp-muted)]',
                            };
                        @endphp
                        <article id="booking-group-{{ $booking['group'] }}" class="tp-surface tp-surface--booking p-5">
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($booking['area_statuses'] as $areaStatus)
                                            <x-booking-area-status :area="$areaStatus" :colors="$livingAreaColorMap[$areaStatus['name']] ?? []" :show-status="$booking['status'] === 'mixed'" />
                                        @endforeach
                                    </div>

                                    <h3 class="mt-4 tp-heading-item">{{ $booking['guest_name'] }}</h3>
                                    <p class="mt-1 text-sm leading-6 text-[var(--tp-muted)]">Requested by {{ $booking['requested_by'] ?? 'Unknown user' }}</p>
                                    <p class="text-sm leading-6 text-[var(--tp-muted)]">Nights of {{ $booking['start_date']->format('M j, Y') }} to {{ $booking['end_date']->format('M j, Y') }}</p>
                                </div>

                                <span class="text-xs font-semibold uppercase tracking-[0.16em] {{ $statusClass }}">{{ \App\Models\Booking::statusLabel($booking['status']) }}</span>
                            </div>

                            <div class="mt-5 grid gap-3 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface)] p-4 text-sm text-[var(--tp-bark)] md:grid-cols-2">
                                <div>
                                    <p class="tp-meta">Amount</p>
                                    <p class="mt-1 font-semibold">${{ number_format(($booking['amount_cents'] ?? 0) / 100, 0) }}</p>
                                </div>
                                <div>
                                    <p class="tp-meta">Payment</p>
                                    <p class="mt-1 font-semibold">{{ $paymentLabels[$booking['payment_status']] ?? ucfirst($booking['payment_status']) }}</p>
                                </div>
                                <div>
                                    <p class="tp-meta">Method</p>
                                    <p class="mt-1 font-semibold">{{ $paymentMethods[$booking['payment_method']] ?? strtoupper(str_replace('_', ' ', (string) $booking['payment_method'])) }}</p>
                                </div>
                                <div>
                                    <p class="tp-meta">Reference</p>
                                    <p class="mt-1 font-semibold">{{ $booking['payment_reference'] ?: 'None yet' }}</p>
                                </div>
                            </div>

                            @if ($booking['note'])
                                <div class="mt-4 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] px-4 py-3 text-sm leading-6 text-[var(--tp-muted)]">
                                    {{ $booking['note'] }}
                                </div>
                            @endif

                            <x-booking-decline-reasons :areas="$booking['area_statuses']" />

                            @if ($booking['has_pending'])
                                <form method="POST" action="{{ route('admin.bookings.approve', $booking['group']) }}" class="mt-5">
                                    @csrf
                                    @method('PATCH')
                                    <x-primary-button class="justify-center">{{ $booking['status'] === 'mixed' ? 'Approve pending areas' : ($isAdminView ? 'Approve Draft Booking' : 'Approve My Area Draft') }}</x-primary-button>
                                </form>

                                @php
                                    $declineReasonId = 'decline_reason_'.$booking['group'];
                                    $declineError = old('decline_group') === $booking['group'] && $errors->has('reason');
                                @endphp
                                <details class="mt-3 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] px-4" @if ($declineError) open @endif>
                                    <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-[var(--tp-bark)]">Decline pending areas</summary>
                                    <form method="POST" action="{{ route('admin.bookings.decline', $booking['group']) }}" class="space-y-3 pb-4">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="decline_group" value="{{ $booking['group'] }}">
                                        <x-input-label :for="$declineReasonId" value="Reason to share with the member" />
                                        <textarea id="{{ $declineReasonId }}" name="reason" rows="3" maxlength="1000" required @if ($declineError) aria-invalid="true" aria-describedby="{{ $declineReasonId }}_error" @endif class="w-full rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-control)] px-4 py-3 text-[var(--tp-bark)] shadow-sm focus:border-[var(--tp-focus-ring)] focus:ring-[var(--tp-focus)]">{{ $declineError && is_string(old('reason')) ? old('reason') : '' }}</textarea>
                                        @if ($declineError)
                                            <x-input-error :id="$declineReasonId.'_error'" :messages="$errors->get('reason')" />
                                        @endif
                                        <x-primary-button>Decline and notify member</x-primary-button>
                                    </form>
                                </details>
                            @endif

                            @if ($booking['can_edit_confirmed'])
                                <details class="mt-5 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] px-4 py-4">
                                    <summary class="cursor-pointer text-sm font-semibold uppercase tracking-[0.16em] text-[var(--tp-text-accent)]"><span class="ml-2">Edit or cancel this stay</span></summary>

                                    <form method="POST" action="{{ route('admin.bookings.update', $booking['group']) }}" class="mt-4 space-y-4">
                                        @csrf
                                        @method('PATCH')

                                        <div>
                                            <x-input-label :for="'edit_guest_name_'.$booking['group']" :value="__('Guest Name')" />
                                            <x-text-input id="{{ 'edit_guest_name_'.$booking['group'] }}" name="guest_name" type="text" class="mt-2 w-full" :value="old('guest_name', $booking['guest_name'])" />
                                        </div>

                                        <x-date-range-picker
                                            :id="'edit_dates_'.$booking['group']"
                                            label="Stay Dates"
                                            start-name="start_date"
                                            end-name="end_date"
                                            :start-value="old('start_date', $booking['start_date']->toDateString())"
                                            :end-value="old('end_date', $booking['end_date']->toDateString())"
                                            :disabled-ranges-by-area="$booking['unavailable_ranges_by_area']"
                                        />

                                        <div>
                                            <x-input-label :value="__('Living Areas')" />
                                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                                @foreach ($livingAreas as $area)
                                                    <label class="flex items-center gap-3 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-control)] px-4 py-3 text-sm font-semibold text-[var(--tp-bark)]">
                                                        <input type="checkbox" name="living_area_ids[]" value="{{ $area->id }}" class="rounded border-[var(--tp-border-strong)] text-[var(--tp-accent)] focus:ring-[var(--tp-focus)]" @checked(collect(old('living_area_ids', $booking['area_ids']->all()))->contains($area->id))>
                                                        <span aria-hidden="true" class="inline-flex h-3.5 w-3.5 rounded-full" style="background-color: {{ $area->deep_color }};"></span>
                                                        <span>{{ $area->name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>

                                        <div>
                                            <x-input-label :for="'edit_note_'.$booking['group']" :value="__('Stay Note')" />
                                            <textarea id="{{ 'edit_note_'.$booking['group'] }}" name="note" rows="4" class="mt-2 w-full rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-control)] px-4 py-3 text-[var(--tp-bark)] shadow-sm focus:border-[var(--tp-ember)] focus:ring-[var(--tp-focus)]">{{ old('note', $booking['note']) }}</textarea>
                                        </div>

                                        <div class="grid gap-4 md:grid-cols-2">
                                            <div>
                                                <x-input-label :for="'edit_payment_method_'.$booking['group']" :value="__('Payment Method')" />
                                                <select id="{{ 'edit_payment_method_'.$booking['group'] }}" name="payment_method" class="mt-2 w-full rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-control)] px-4 py-3 text-[var(--tp-bark)] shadow-sm focus:border-[var(--tp-ember)] focus:ring-[var(--tp-focus)]">
                                                    @foreach ($paymentMethods as $paymentValue => $paymentLabel)
                                                        <option value="{{ $paymentValue }}" @selected(old('payment_method', $booking['payment_method']) === $paymentValue)>{{ $paymentLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <x-input-label :for="'edit_payment_reference_'.$booking['group']" :value="__('Payment Reference')" />
                                                <x-text-input id="{{ 'edit_payment_reference_'.$booking['group'] }}" name="payment_reference" type="text" class="mt-2 w-full" :value="old('payment_reference', $booking['payment_reference'])" />
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap gap-3">
                                            <x-primary-button class="justify-center">{{ __('Save Confirmed Stay') }}</x-primary-button>
                                        </div>
                                    </form>

                                    <x-booking-cancel-form :group="$booking['group']" />
                                </details>
                            @elseif ($booking['has_confirmed'])
                                <details class="mt-3 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] px-4 pb-3">
                                    <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-[var(--tp-bark)]">Cancel confirmed areas</summary>
                                    <x-booking-cancel-form :group="$booking['group']" label="Cancel confirmed areas" />
                                </details>
                            @elseif ($booking['status'] === 'cancelled' && $booking['cancelled_at'])
                                <p class="mt-5 text-sm font-semibold text-[var(--tp-error)]">Cancelled {{ $booking['cancelled_at']->format('M j, Y g:i a') }}</p>
                            @endif

                            <details class="mt-5 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] px-4 py-4">
                                <summary class="cursor-pointer text-sm font-semibold uppercase tracking-[0.16em] text-[var(--tp-text-accent)]"><span class="ml-2">Booking history</span></summary>

                                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                                    <div>
                                        <p class="tp-meta">Activity</p>
                                        <div class="mt-3 space-y-3">
                                            @forelse ($booking['history']['activity'] as $entry)
                                                <div class="rounded-[1rem] border border-[rgba(47,37,29,0.08)] bg-[rgba(239,230,218,0.4)] px-4 py-3 text-sm text-[var(--tp-bark)]">
                                                    <p class="font-semibold">{{ $entry['headline'] }}</p>
                                                    <p class="mt-1 text-xs uppercase tracking-[0.16em] text-[var(--tp-muted)]">{{ $entry['context'] }}</p>
                                                </div>
                                            @empty
                                                <p class="text-sm leading-6 text-[var(--tp-muted)]">No activity yet.</p>
                                            @endforelse
                                        </div>
                                    </div>

                                    <div>
                                        <p class="tp-meta">Emails</p>
                                        <div class="mt-3 space-y-3">
                                            @forelse ($booking['history']['notifications'] as $entry)
                                                <div class="rounded-[1rem] border border-[rgba(47,37,29,0.08)] bg-[rgba(239,230,218,0.4)] px-4 py-3 text-sm text-[var(--tp-bark)]">
                                                    <p class="font-semibold">{{ $entry['headline'] }}</p>
                                                    <p class="mt-1 text-xs uppercase tracking-[0.16em] text-[var(--tp-muted)]">{{ $entry['context'] }}</p>
                                                </div>
                                            @empty
                                                <p class="text-sm leading-6 text-[var(--tp-muted)]">No emails yet.</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                            </details>
                        </article>
                    @empty
                        <div class="rounded-[1rem] border border-dashed border-[var(--tp-border)] bg-[var(--tp-surface-muted)] px-5 py-8 text-center text-sm leading-6 text-[var(--tp-muted)] md:col-span-2">
                            No booking requests need attention right now.
                        </div>
                    @endforelse
                </div>

                @if ($isAdminView)
                    <section id="account-approvals" class="tp-surface tp-surface--guidance p-5">
                        <div>
                            <p class="tp-meta">User approvals</p>
                            <h3 class="mt-2 tp-heading-item">Pending account approvals</h3>
                            <p class="mt-2 text-sm leading-6 text-[var(--tp-muted)]">Handle these after the current booking queue is under control.</p>
                        </div>

                        <div class="mt-6 space-y-4">
                            @forelse ($pendingUsers as $pendingUser)
                                <article class="tp-surface-subtle p-4">
                                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                        <div class="min-w-0 break-words">
                                            <div class="flex flex-wrap gap-2">
                                                <span class="tp-chip border-transparent bg-[var(--tp-orange)] text-[#17120f]">Pending</span>
                                            </div>
                                            <h4 class="mt-4 tp-heading-subitem">{{ $pendingUser->name }}</h4>
                                            <p class="mt-1 text-sm text-[var(--tp-muted)]">{{ $pendingUser->email }}</p>
                                            @if (filled($pendingUser->referral))
                                                <p class="mt-1 text-sm text-[var(--tp-muted)]">Referred by {{ $pendingUser->referral }}</p>
                                            @endif
                                            <p class="mt-2 text-xs font-semibold uppercase tracking-[0.16em] text-[var(--tp-muted)]">Registered {{ optional($pendingUser->created_at)->format('M j, Y g:i a') }}</p>
                                        </div>

                                        <div class="grid gap-2 sm:min-w-[12rem] sm:shrink-0">
                                            <form method="POST" action="{{ route('admin.users.approve', $pendingUser) }}">
                                                @csrf
                                                @method('PATCH')
                                                <x-primary-button class="w-full">{{ __('Approve User') }}</x-primary-button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.users.decline', $pendingUser) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="min-h-11 w-full rounded-[0.95rem] border border-[var(--tp-border-strong)] px-4 py-2 text-sm font-semibold text-[var(--tp-bark)] hover:bg-[var(--tp-surface-muted)]" aria-label="Decline request from {{ $pendingUser->name }}">
                                                    Decline request
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <div class="rounded-[1rem] border border-dashed border-[var(--tp-border)] bg-[var(--tp-surface-muted)] px-5 py-6 text-sm leading-6 text-[var(--tp-muted)]">
                                    No pending users right now.
                                </div>
                            @endforelse
                        </div>

                        @if ($declinedUsers->isNotEmpty())
                            <details class="mt-5 rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] px-4">
                                <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-[var(--tp-bark)]">Declined requests ({{ $declinedUsers->count() }})</summary>

                                <ul class="divide-y divide-[var(--tp-border)] pb-2">
                                    @foreach ($declinedUsers as $declinedUser)
                                        <li class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                                            <div class="min-w-0 break-words">
                                                <p class="font-semibold text-[var(--tp-bark)]">{{ $declinedUser->name }}</p>
                                                <p class="text-sm text-[var(--tp-muted)]">{{ $declinedUser->email }}</p>
                                                @if (filled($declinedUser->referral))
                                                    <p class="text-sm text-[var(--tp-muted)]">Referred by {{ $declinedUser->referral }}</p>
                                                @endif
                                                <p class="text-sm text-[var(--tp-muted)]">Declined {{ $declinedUser->declined_at->format('M j, Y g:i a') }}</p>
                                            </div>
                                            <form method="POST" action="{{ route('admin.users.reopen', $declinedUser) }}" class="sm:shrink-0">
                                                @csrf
                                                @method('PATCH')
                                                <x-secondary-button type="submit" class="w-full" aria-label="Return {{ $declinedUser->name }}'s request to pending">Return to pending</x-secondary-button>
                                            </form>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </section>

                    <section class="tp-surface tp-surface--settings p-5">
                        <div>
                            <p class="tp-meta">User roles</p>
                            <h3 class="mt-2 tp-heading-item">Assign Poobahs by living area</h3>
                            <p class="mt-2 text-sm leading-6 text-[var(--tp-muted)]">Use these role controls after the booking queue is handled.</p>
                        </div>

                        <div class="mt-6 space-y-5">
                            @foreach ($users as $managedUser)
                                <article class="tp-surface-subtle p-4">
                                    <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                                        <h4 class="tp-heading-subitem">{{ $managedUser->name }}</h4>
                                        <p class="text-sm text-[var(--tp-muted)]">{{ $managedUser->email }}</p>
                                    </div>

                                    <div class="mt-4 grid gap-3 lg:grid-cols-2">
                                        @foreach ($livingAreas as $area)
                                            <form method="POST" action="{{ route('admin.living-areas.managers.update', [$area, $managedUser]) }}" class="rounded-[1rem] border border-[rgba(47,37,29,0.08)] bg-[rgba(239,230,218,0.4)] p-4">
                                                @csrf
                                                @method('PATCH')

                                                <div class="flex items-center justify-between gap-3">
                                                    <div>
                                                        <p class="font-semibold text-[var(--tp-bark)]">{{ $area->name }}</p>
                                                        <label for="role_{{ $managedUser->id }}_{{ $area->id }}" class="tp-meta">Role for {{ $managedUser->name }}</label>
                                                    </div>
                                                    <span aria-hidden="true" class="inline-flex h-3.5 w-3.5 rounded-full" style="background-color: {{ $area->deep_color }};"></span>
                                                </div>

                                                <select id="role_{{ $managedUser->id }}_{{ $area->id }}" name="role" class="mt-3 w-full rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-control)] px-4 py-3 text-[var(--tp-bark)] shadow-sm focus:border-[var(--tp-focus-ring)] focus:ring-[var(--tp-focus)]">
                                                    <option value="standard" @selected(! $managedUser->managedAreas->contains('id', $area->id))>Standard</option>
                                                    <option value="poobah" @selected($managedUser->managedAreas->contains('id', $area->id))>Poobah</option>
                                                </select>

                                                <x-primary-button class="mt-3 justify-center">{{ __('Save Role') }}</x-primary-button>
                                            </form>
                                        @endforeach
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            </section>

            <aside class="space-y-6">
                <section class="tp-surface tp-surface--settings p-5 sm:p-6">
                    <div>
                        <p class="tp-meta">Area settings</p>
                        <h3 class="mt-2 tp-heading-item">Names and booking messages</h3>
                        <p class="mt-2 text-sm leading-6 text-[var(--tp-muted)]">
                            {{ $isAdminView
                                ? 'Keep these details current so people see the right area names and instructions when they book.'
                                : 'Update the names and booking notes for the areas you manage without leaving the booking queue.' }}
                        </p>
                    </div>

                    <div class="mt-6 space-y-4">
                        @foreach ($livingAreas as $area)
                            <article class="rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-surface-raised)] p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <h4 class="tp-heading-subitem">{{ $area->name }}</h4>
                                    <span aria-hidden="true" class="inline-flex h-4 w-4 rounded-full" style="background-color: {{ $area->deep_color }};"></span>
                                </div>

                                <form method="POST" action="{{ route('admin.living-areas.update', $area) }}" class="mt-5 space-y-4">
                                    @csrf
                                    @method('PATCH')

                                    <div>
                                        <x-input-label :for="'name_'.$area->id" :value="__('Area Name')" />
                                        <x-text-input id="{{ 'name_'.$area->id }}" name="name" type="text" class="mt-2 w-full" :value="old('name', $area->name)" />
                                    </div>

                                    <div>
                                        <x-input-label :for="'booking_message_'.$area->id" :value="__('Booking Form Message')" />
                                        <textarea id="{{ 'booking_message_'.$area->id }}" name="booking_message" rows="4" class="mt-2 w-full rounded-[1rem] border border-[var(--tp-border)] bg-[var(--tp-control)] px-4 py-3 text-[var(--tp-bark)] shadow-sm focus:border-[var(--tp-ember)] focus:ring-[var(--tp-focus)]">{{ old('booking_message', $area->booking_message) }}</textarea>
                                    </div>

                                    <div class="flex flex-wrap gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-[rgba(61,52,39,0.7)]">
                                        @foreach ($area->managers as $manager)
                                            <span class="tp-chip">Poobah: {{ $manager->name }}</span>
                                        @endforeach
                                        @if ($area->managers->isEmpty())
                                            <span class="tp-chip">No Poobah assigned yet</span>
                                        @endif
                                    </div>

                                    <x-primary-button class="justify-center">{{ __('Save Area Settings') }}</x-primary-button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
