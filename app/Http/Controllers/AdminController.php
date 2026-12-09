<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingActivityLog;
use App\Models\LivingArea;
use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()?->canAccessAdmin(), 403);

        $user = $request->user();
        $accessibleAreaIds = $user->isAdmin()
            ? null
            : $user->managedAreaIds();

        $livingAreas = $user->isAdmin()
            ? LivingArea::query()->with('managers')->orderBy('display_order')->get()
            : $user->managedAreas()->with('managers')->orderBy('display_order')->get();

        $bookingQuery = Booking::query()
            ->with(['livingArea', 'creator'])
            ->orderByDesc('start_date');

        $activeBookingsQuery = Booking::query()
            ->where('status', Booking::STATUS_ACTIVE)
            ->orderBy('start_date');

        if ($accessibleAreaIds !== null) {
            $bookingQuery->whereIn('living_area_id', $accessibleAreaIds);
            $activeBookingsQuery->whereIn('living_area_id', $accessibleAreaIds);
        }

        $activeBookings = $activeBookingsQuery->get();

        $groupsOutsideScope = $accessibleAreaIds === null
            ? collect()
            : Booking::query()->open()->whereNotNull('booking_group')
                ->whereNotIn('living_area_id', $accessibleAreaIds)->distinct()->pluck('booking_group')->flip();

        $bookingGroups = $bookingQuery
            ->get()
            ->groupBy(fn (Booking $booking) => $booking->groupKey())
            ->map(fn (Collection $group, $key) => $this->bookingGroupSummary(
                $group,
                $activeBookings,
                $groupsOutsideScope->has($key),
                $user->isAdmin() ? null : $user->id,
            ))
            ->values();

        return view('admin.index', [
            'isAdminView' => $user->isAdmin(),
            'livingAreas' => $livingAreas,
            'bookingGroups' => $bookingGroups,
            'paymentMethods' => config('thunderpoint.payment_methods'),
            'pendingUsers' => $user->isAdmin()
                ? User::query()->pendingApproval()->orderBy('created_at')->get()
                : collect(),
            'declinedUsers' => $user->isAdmin()
                ? User::query()->whereNotNull('declined_at')->latest('declined_at')->get()
                : collect(),
            'users' => $user->isAdmin()
                ? User::query()->whereNotNull('approved_at')->with('managedAreas')->orderBy('name')->get()
                : collect(),
        ]);
    }

    private function bookingGroupSummary(Collection $group, Collection $activeBookings, bool $hasUnmanagedAreas, ?int $viewerId): array
    {
        $confirmed = $group->where('status', Booking::STATUS_ACTIVE);
        $pending = $group->where('status', Booking::STATUS_DRAFT);
        /** @var Booking $first */
        $first = $confirmed->first() ?? $pending->first() ?? $group->first();
        $groupKey = $first->groupKey();
        $status = $group->pluck('status')->unique()->values();
        $groupStatus = $status->count() > 1 ? 'mixed' : $status->first();
        $canEdit = $confirmed->isNotEmpty() && $pending->isEmpty() && ! $hasUnmanagedAreas;

        return [
            'group' => $groupKey,
            'area_statuses' => $group->map->areaStatus(),
            'area_ids' => $confirmed->pluck('living_area_id')->values(),
            'guest_name' => $first->guest_name,
            'requested_by' => $first->creator?->name,
            'start_date' => $first->start_date,
            'end_date' => $first->end_date,
            'status' => $groupStatus,
            'has_pending' => $pending->isNotEmpty(),
            'has_confirmed' => $confirmed->isNotEmpty(),
            'can_edit_confirmed' => $canEdit,
            'amount_cents' => $first->amount_cents,
            'payment_status' => $first->payment_status,
            'payment_method' => $first->payment_method,
            'payment_reference' => $first->payment_reference,
            'cancelled_at' => $group->pluck('cancelled_at')->filter()->sortDesc()->first(),
            'note' => $first->note,
            'unavailable_ranges_by_area' => $this->unavailableRangesByArea(
                $activeBookings,
                $canEdit ? $groupKey : null,
            ),
            'history' => $this->groupHistory($groupKey, $group->modelKeys(), $viewerId),
        ];
    }

    private function unavailableRangesByArea(Collection $bookings, ?string $exceptBookingGroup = null): array
    {
        return $bookings
            ->filter(fn (Booking $booking) => $exceptBookingGroup === null || $booking->groupKey() !== $exceptBookingGroup)
            ->groupBy('living_area_id')
            ->map(fn (Collection $areaBookings) => $areaBookings
                ->sortBy('start_date')
                ->map(fn (Booking $booking) => [
                    'from' => $booking->start_date->toDateString(),
                    'to' => $booking->end_date->toDateString(),
                ])
                ->values()
                ->all())
            ->all();
    }

    private function groupHistory(string $bookingGroup, array $bookingIds, ?int $viewerId): array
    {
        $activity = BookingActivityLog::query()
            ->with(['actor', 'booking.livingArea'])
            ->where('booking_group', $bookingGroup)
            ->when($viewerId !== null, fn ($query) => $query->whereIn('booking_id', $bookingIds))
            ->latest()
            ->get()
            ->map(function (BookingActivityLog $log): array {
                $areaName = $log->booking?->livingArea?->name ?? 'Selected area';

                return [
                    'headline' => match ($log->action) {
                        'draft_submitted' => sprintf('Draft submitted for %s', $areaName),
                        'booking_approved' => sprintf('Approved for %s', $areaName),
                        'active_booking_created' => sprintf('Confirmed stay created for %s', $areaName),
                        'booking_updated' => sprintf('Confirmed stay updated for %s', $areaName),
                        'booking_cancelled' => sprintf('Cancelled for %s', $areaName),
                        'booking_declined' => sprintf('Request declined for %s', $areaName),
                        'booking_withdrawn' => sprintf('Request withdrawn for %s', $areaName),
                        default => Str::headline(str_replace('_', ' ', $log->action)),
                    },
                    'context' => collect([
                        optional($log->created_at)->format('M j, g:i a'),
                        $log->actor?->name ? sprintf('by %s', $log->actor->name) : null,
                    ])->filter()->join(' · '),
                ];
            })
            ->all();

        $notifications = NotificationLog::query()
            ->where('booking_group', $bookingGroup)
            ->when($viewerId !== null, fn ($query) => $query->where(fn ($query) => $query
                ->whereIn('booking_id', $bookingIds)->orWhere('user_id', $viewerId)))
            ->latest()
            ->get()
            ->map(function (NotificationLog $log): array {
                return [
                    'headline' => $log->subject.($log->sent_at === null ? ' (delivery pending)' : ''),
                    'context' => collect([
                        sprintf('To %s', $log->recipient_name ?: $log->recipient_email),
                        optional($log->sent_at ?? $log->created_at)->format('M j, g:i a'),
                    ])->filter()->join(' · '),
                ];
            })
            ->all();

        return [
            'activity' => $activity,
            'notifications' => $notifications,
        ];
    }
}
