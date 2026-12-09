<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingActivityLog;
use App\Models\LivingArea;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingGroupService
{
    public function __construct(private readonly BookingNotificationService $notifications) {}

    public function withBookingLock(Closure $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            // Four shared area rows give every booking writer the same lock order.
            // SQLite ignores FOR UPDATE, so acquire its write lock before reading.
            if (DB::connection()->getDriverName() === 'sqlite') {
                DB::table('living_areas')->update(['display_order' => DB::raw('display_order')]);
            } else {
                LivingArea::query()->orderBy('id')->lockForUpdate()->get();
            }

            return $callback();
        }, 5);
    }

    public function create(User $user, Collection $livingAreas, array $attributes, string $status = Booking::STATUS_DRAFT, ?User $approvedBy = null): Collection
    {
        $startDate = CarbonImmutable::parse($attributes['start_date']);
        $endDate = CarbonImmutable::parse($attributes['end_date']);

        $amountCents = $this->calculateAmountCents($user, $livingAreas, $startDate, $endDate);
        $paymentMethod = $attributes['payment_method'] ?? 'pay_later';
        $paymentReference = $attributes['payment_reference'] ?? null;
        $paymentStatus = $this->resolvePaymentStatus($paymentMethod, $paymentReference);
        $groupCode = (string) Str::uuid();
        $createdBookingIds = [];

        $this->withBookingLock(function () use ($user, $livingAreas, $attributes, $startDate, $endDate, $amountCents, $paymentMethod, $paymentReference, $paymentStatus, $groupCode, $status, $approvedBy, &$createdBookingIds): void {
            $this->ensureAreasAreAvailable($livingAreas, $startDate, $endDate);
            $createdBookingIds = [];
            foreach ($livingAreas as $livingArea) {
                $booking = Booking::create([
                    'booking_group' => $groupCode,
                    'living_area_id' => $livingArea->id,
                    'created_by' => $user->id,
                    'guest_name' => $attributes['guest_name'],
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'status' => $status,
                    'note' => $attributes['note'] ?? null,
                    'amount_cents' => $amountCents,
                    'payment_status' => $paymentStatus,
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $paymentReference,
                    'approved_by' => $status === Booking::STATUS_ACTIVE ? $approvedBy?->id : null,
                    'approved_at' => $status === Booking::STATUS_ACTIVE ? now() : null,
                ]);

                $createdBookingIds[] = $booking->id;
            }
        });

        return Booking::query()
            ->with(['livingArea', 'creator', 'approver'])
            ->whereKey($createdBookingIds)
            ->get();
    }

    public function updateDraft(User $user, string $bookingGroup, Collection $livingAreas, array $attributes): Collection
    {
        $startDate = CarbonImmutable::parse($attributes['start_date']);
        $endDate = CarbonImmutable::parse($attributes['end_date']);

        $amountCents = $this->calculateAmountCents($user, $livingAreas, $startDate, $endDate);
        $paymentMethod = $attributes['payment_method'] ?? 'pay_later';
        $paymentReference = $attributes['payment_reference'] ?? null;
        $paymentStatus = $this->resolvePaymentStatus($paymentMethod, $paymentReference);

        $this->withBookingLock(function () use ($user, $bookingGroup, $livingAreas, $attributes, $startDate, $endDate, $amountCents, $paymentMethod, $paymentReference, $paymentStatus): void {
            $this->ensureAreasAreAvailable($livingAreas, $startDate, $endDate);
            $existingBookings = Booking::query()
                ->inGroup($bookingGroup)
                ->open()
                ->lockForUpdate()
                ->get()
                ->keyBy('living_area_id');

            abort_if($existingBookings->isEmpty(), 404);
            abort_unless(
                $existingBookings->every(fn (Booking $booking) => $booking->status === Booking::STATUS_DRAFT
                    && $booking->created_by === $user->id),
                403,
            );

            $selectedAreaIds = $livingAreas->pluck('id');

            foreach ($livingAreas as $livingArea) {
                $values = [
                    'created_by' => $user->id,
                    'guest_name' => $attributes['guest_name'],
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'status' => Booking::STATUS_DRAFT,
                    'note' => $attributes['note'] ?? null,
                    'amount_cents' => $amountCents,
                    'payment_status' => $paymentStatus,
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $paymentReference,
                    'approved_by' => null,
                    'approved_at' => null,
                ];

                $existingBooking = $existingBookings->get($livingArea->id);

                if ($existingBooking) {
                    $existingBooking->forceFill($values)->save();

                    continue;
                }

                Booking::create([
                    'booking_group' => $bookingGroup,
                    'living_area_id' => $livingArea->id,
                    ...$values,
                ]);
            }

            Booking::query()
                ->inGroup($bookingGroup)
                ->where('status', Booking::STATUS_DRAFT)
                ->whereNotIn('living_area_id', $selectedAreaIds)
                ->delete();
        });

        return Booking::query()
            ->with(['livingArea', 'creator'])
            ->inGroup($bookingGroup)
            ->where('status', Booking::STATUS_DRAFT)
            ->orderBy('living_area_id')
            ->get();
    }

    public function updateActive(User $actor, string $bookingGroup, Collection $livingAreas, array $attributes): Collection
    {
        $startDate = CarbonImmutable::parse($attributes['start_date']);
        $endDate = CarbonImmutable::parse($attributes['end_date']);

        return $this->withBookingLock(function () use ($actor, $bookingGroup, $livingAreas, $attributes, $startDate, $endDate): Collection {
            $this->ensureAreasAreAvailable($livingAreas, $startDate, $endDate, $bookingGroup);
            $existingBookings = Booking::query()
                ->inGroup($bookingGroup)
                ->open()
                ->lockForUpdate()
                ->get()
                ->keyBy('living_area_id');

            abort_if($existingBookings->isEmpty(), 404);
            abort_unless(
                $existingBookings->every(fn (Booking $booking) => $booking->status === Booking::STATUS_ACTIVE),
                403,
            );
            abort_unless(
                $existingBookings->every(fn (Booking $booking) => $actor->managesArea($booking->living_area_id)),
                403,
            );

            $originalBooking = $existingBookings->first();
            $creator = $originalBooking->creator ?? new User(['site_role' => 'standard']);
            $amountCents = $this->calculateAmountCents($creator, $livingAreas, $startDate, $endDate);
            $paymentMethod = $attributes['payment_method'] ?? 'pay_later';
            $paymentReference = $attributes['payment_reference'] ?? null;
            $paymentStatus = $this->resolvePaymentStatus($paymentMethod, $paymentReference);
            $selectedAreaIds = $livingAreas->pluck('id');
            $changed = false;

            foreach ($livingAreas as $livingArea) {
                $values = [
                    'guest_name' => $attributes['guest_name'],
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'status' => Booking::STATUS_ACTIVE,
                    'note' => $attributes['note'] ?? null,
                    'amount_cents' => $amountCents,
                    'payment_status' => $paymentStatus,
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $paymentReference,
                    'cancelled_by' => null,
                    'cancelled_at' => null,
                ];

                $existingBooking = $existingBookings->get($livingArea->id);

                if ($existingBooking) {
                    $existingBooking->forceFill($values);

                    if ($existingBooking->isDirty()) {
                        $existingBooking->save();
                        $changed = true;
                    }

                    continue;
                }

                Booking::create([
                    'booking_group' => $bookingGroup,
                    'living_area_id' => $livingArea->id,
                    'created_by' => $originalBooking->created_by,
                    'approved_by' => $originalBooking->approved_by ?? $actor->id,
                    'approved_at' => $originalBooking->approved_at ?? now(),
                    ...$values,
                ]);
                $changed = true;
            }

            $removed = Booking::query()
                ->inGroup($bookingGroup)
                ->where('status', Booking::STATUS_ACTIVE)
                ->whereNotIn('living_area_id', $selectedAreaIds)
                ->delete();

            $updated = Booking::query()
                ->with(['livingArea', 'creator', 'approver'])
                ->inGroup($bookingGroup)
                ->where('status', Booking::STATUS_ACTIVE)
                ->orderBy('living_area_id')
                ->get();

            if ($changed || $removed > 0) {
                foreach ($updated as $booking) {
                    $this->recordChange($booking, $bookingGroup, $actor, 'booking_updated', Booking::STATUS_ACTIVE);
                }

                $this->notifications->notifyStatusChange($updated, 'booking_updated');
            }

            return $updated;
        });
    }

    public function closeBookings(Builder $query, string $bookingGroup, User $actor, string $status, ?string $reason = null): Collection
    {
        return $this->withBookingLock(function () use ($query, $bookingGroup, $actor, $status, $reason): Collection {
            $bookings = $query->with(['livingArea', 'creator'])->get();
            $action = 'booking_'.$status;

            foreach ($bookings as $booking) {
                $fromStatus = $booking->status;
                $attributes = match ($status) {
                    Booking::STATUS_CANCELLED => ['cancelled_by' => $actor->id, 'cancelled_at' => now()],
                    Booking::STATUS_DECLINED => ['decline_reason' => $reason],
                    default => [],
                };
                $booking->forceFill(['status' => $status, ...$attributes])->save();
                $this->recordChange($booking, $bookingGroup, $actor, $action, $fromStatus);
            }

            if ($bookings->isNotEmpty() && $status !== Booking::STATUS_WITHDRAWN) {
                $this->notifications->notifyStatusChange($bookings, $action, $reason);
            }

            return $bookings;
        });
    }

    private function recordChange(Booking $booking, string $group, User $actor, string $action, string $fromStatus): void
    {
        BookingActivityLog::create([
            'booking_id' => $booking->id,
            'booking_group' => $group,
            'actor_id' => $actor->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $booking->status,
            'details' => [
                'living_area_id' => $booking->living_area_id,
                'guest_name' => $booking->guest_name,
            ],
        ]);
    }

    public function resolvePaymentStatus(string $paymentMethod, ?string $paymentReference): string
    {
        if ($paymentMethod === 'pay_later') {
            return Booking::PAYMENT_UNPAID;
        }

        if (filled($paymentReference)) {
            return Booking::PAYMENT_SUBMITTED;
        }

        return Booking::PAYMENT_PENDING;
    }

    public function ensureAreasAreAvailable(
        Collection $livingAreas,
        CarbonInterface|string $startDate,
        CarbonInterface|string $endDate,
        ?string $exceptBookingGroup = null,
    ): void {
        $conflictQuery = Booking::query()
            ->with('livingArea')
            ->blocking()
            ->whereIn('living_area_id', $livingAreas->pluck('id'))
            ->overlapping($startDate, $endDate);

        if ($exceptBookingGroup !== null) {
            $conflictQuery->where(fn (Builder $query) => $query
                ->where('booking_group', '!=', $exceptBookingGroup)
                ->orWhere(fn (Builder $query) => $query->whereNull('booking_group')
                    ->when(ctype_digit($exceptBookingGroup), fn (Builder $query) => $query->whereKeyNot($exceptBookingGroup))));
        }

        $conflicts = $conflictQuery
            ->get()
            ->pluck('livingArea.name')
            ->filter()
            ->unique()
            ->values();

        if ($conflicts->isNotEmpty()) {
            throw ValidationException::withMessages([
                'living_area_ids' => sprintf('These living areas already have a blocking booking in that range: %s.', $conflicts->join(', ')),
            ]);
        }
    }

    private function calculateAmountCents(User $user, Collection $livingAreas, CarbonImmutable $startDate, CarbonImmutable $endDate): int
    {
        $nights = (int) $startDate->startOfDay()->diffInDays($endDate->startOfDay()) + 1;
        $allAreaCount = LivingArea::query()->count();

        if ($livingAreas->count() === $allAreaCount && $nights === 7) {
            return 50000;
        }

        return $livingAreas
            ->sum(function (LivingArea $livingArea) use ($user, $nights): int {
                $nightlyRate = $user->managesArea($livingArea->id) ? 1000 : 2000;

                return $nightlyRate * $nights;
            });
    }
}
