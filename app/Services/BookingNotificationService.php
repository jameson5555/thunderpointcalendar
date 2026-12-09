<?php

namespace App\Services;

use App\Mail\BookingApprovedMail;
use App\Mail\BookingStatusChangedMail;
use App\Mail\DraftBookingSubmittedMail;
use App\Mail\DraftBookingUpdatedMail;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BookingNotificationService
{
    public function __construct(private readonly NotificationDeliveryService $delivery) {}

    public function notifyDraftSubmitted(Collection $bookings): void
    {
        if ($bookings->isEmpty()) {
            return;
        }

        $bookings->loadMissing(['livingArea', 'creator']);

        $firstBooking = $bookings->first();
        $areaNames = $bookings->pluck('livingArea.name')->filter()->unique()->values();
        $approvalUrl = route('admin.index', absolute: true).'#booking-group-'.$firstBooking->groupKey();
        $paymentMethod = $this->paymentMethodLabel((string) $firstBooking->payment_method);
        $subject = sprintf('New Thunderpoint draft booking for %s', $areaNames->join(', '));

        $recipients = User::query()
            ->whereNotNull('approved_at')
            ->where(function ($query) use ($bookings): void {
                $query->where('site_role', 'admin')
                    ->orWhereHas('managedAreas', function ($managedAreas) use ($bookings): void {
                        $managedAreas->whereIn('living_areas.id', $bookings->pluck('living_area_id')->all());
                    });
            })
            ->get()
            ->unique('email')
            ->values();

        foreach ($recipients as $recipient) {
            $this->delivery->queue($recipient->email, new DraftBookingSubmittedMail(
                guestName: (string) $firstBooking->guest_name,
                areaNames: $areaNames->all(),
                dateRange: $this->formatDateRange($firstBooking),
                requestedByName: (string) optional($firstBooking->creator)->name,
                paymentMethod: $paymentMethod,
                paymentReference: $firstBooking->payment_reference,
                approvalUrl: $approvalUrl,
            ), [
                'booking_id' => $firstBooking->id,
                'booking_group' => $firstBooking->groupKey(),
                'user_id' => $recipient->id,
                'notification_type' => 'draft_submitted',
                'recipient_email' => $recipient->email,
                'recipient_name' => $recipient->name,
                'subject' => $subject,
                'meta' => [
                    'area_names' => $areaNames->all(),
                    'approval_url' => $approvalUrl,
                ],
            ]);
        }
    }

    public function notifyApproval(Collection $approvedBookings, User $approver): void
    {
        if ($approvedBookings->isEmpty()) {
            return;
        }

        $approvedBookings->loadMissing(['livingArea', 'creator']);

        $firstBooking = $approvedBookings->first();
        $creator = $firstBooking->creator;

        if (! $creator) {
            return;
        }

        $groupBookings = Booking::query()
            ->with('livingArea')
            ->inGroup($firstBooking->groupKey())
            ->get();

        $approvedAreaNames = $approvedBookings->pluck('livingArea.name')->filter()->unique()->values();
        $remainingAreaNames = $groupBookings
            ->where('status', Booking::STATUS_DRAFT)
            ->pluck('livingArea.name')
            ->filter()
            ->unique()
            ->values();
        $dashboardUrl = route('dashboard').'#your-booking-'.$firstBooking->groupKey();
        $subject = sprintf('Thunderpoint booking update for %s', $firstBooking->guest_name);

        $this->delivery->queue($creator->email, new BookingApprovedMail(
            guestName: (string) $firstBooking->guest_name,
            approvedAreaNames: $approvedAreaNames->all(),
            remainingAreaNames: $remainingAreaNames->all(),
            dateRange: $this->formatDateRange($firstBooking),
            approvedByName: $approver->name,
            dashboardUrl: $dashboardUrl,
            allAreasApproved: $groupBookings->every(fn (Booking $booking) => $booking->status === Booking::STATUS_ACTIVE),
        ), [
            'booking_id' => $firstBooking->id,
            'booking_group' => $firstBooking->groupKey(),
            'user_id' => $creator->id,
            'notification_type' => 'booking_approved',
            'recipient_email' => $creator->email,
            'recipient_name' => $creator->name,
            'subject' => $subject,
            'meta' => [
                'approved_area_names' => $approvedAreaNames->all(),
                'remaining_area_names' => $remainingAreaNames->all(),
                'approved_by' => $approver->name,
                'dashboard_url' => $dashboardUrl,
            ],
        ]);
    }

    public function notifyStatusChange(Collection $bookings, string $change, ?string $reason = null): void
    {
        $bookings->loadMissing(['creator', 'livingArea']);
        $first = $bookings->first();
        $creator = $first->creator;

        if (! $creator) {
            return;
        }

        [$subject, $message] = match ($change) {
            'booking_updated' => ['Your Thunderpoint stay was changed', 'Your confirmed stay was changed. The details below reflect the updated stay.'],
            'booking_cancelled' => ['Your Thunderpoint stay was cancelled', 'Your confirmed stay was cancelled for the areas listed below.'],
            'booking_declined' => ['Your Thunderpoint booking request was declined', 'Your request was declined for the areas listed below.'],
        };
        $areaNames = $bookings->pluck('livingArea.name')->filter()->unique()->values()->all();
        $group = $first->groupKey();
        $dashboardUrl = route('dashboard').'#your-booking-'.$group;

        $this->delivery->queue($creator->email, new BookingStatusChangedMail(
            subjectLine: $subject,
            message: $message,
            guestName: $first->guest_name,
            areaNames: $areaNames,
            dateRange: $this->formatDateRange($first),
            dashboardUrl: $dashboardUrl,
            reason: $reason,
        ), [
            'booking_id' => $first->id,
            'booking_group' => $group,
            'user_id' => $creator->id,
            'notification_type' => $change,
            'recipient_email' => $creator->email,
            'recipient_name' => $creator->name,
            'subject' => $subject,
            'meta' => ['area_names' => $areaNames, 'dashboard_url' => $dashboardUrl],
        ]);
    }

    public function notifyDraftUpdated(Collection $bookings, array $previousAreaIds, array $previousSummary): void
    {
        if ($bookings->isEmpty()) {
            return;
        }

        $bookings->loadMissing(['livingArea', 'creator']);

        $firstBooking = $bookings->first();
        $areaNames = $bookings->pluck('livingArea.name')->filter()->unique()->values();
        $allAreaIds = collect($previousAreaIds)
            ->merge($bookings->pluck('living_area_id'))
            ->unique()
            ->values()
            ->all();
        $approvalUrl = route('admin.index', absolute: true).'#booking-group-'.$firstBooking->groupKey();
        $paymentMethod = $this->paymentMethodLabel((string) $firstBooking->payment_method);
        $subject = sprintf('Updated Thunderpoint draft booking for %s', $areaNames->join(', '));
        $previousDateRange = sprintf(
            '%s to %s',
            CarbonImmutable::parse($previousSummary['start_date'])->format('M j, Y'),
            CarbonImmutable::parse($previousSummary['end_date'])->format('M j, Y'),
        );

        $recipients = User::query()
            ->whereNotNull('approved_at')
            ->where(function ($query) use ($allAreaIds): void {
                $query->where('site_role', 'admin')
                    ->orWhereHas('managedAreas', function ($managedAreas) use ($allAreaIds): void {
                        $managedAreas->whereIn('living_areas.id', $allAreaIds);
                    });
            })
            ->get()
            ->unique('email')
            ->values();

        foreach ($recipients as $recipient) {
            $this->delivery->queue($recipient->email, new DraftBookingUpdatedMail(
                guestName: (string) $firstBooking->guest_name,
                previousAreaNames: $previousSummary['area_names'],
                previousDateRange: $previousDateRange,
                areaNames: $areaNames->all(),
                dateRange: $this->formatDateRange($firstBooking),
                requestedByName: (string) optional($firstBooking->creator)->name,
                paymentMethod: $paymentMethod,
                paymentReference: $firstBooking->payment_reference,
                approvalUrl: $approvalUrl,
            ), [
                'booking_id' => $firstBooking->id,
                'booking_group' => $firstBooking->groupKey(),
                'user_id' => $recipient->id,
                'notification_type' => 'draft_updated',
                'recipient_email' => $recipient->email,
                'recipient_name' => $recipient->name,
                'subject' => $subject,
                'meta' => [
                    'previous_area_names' => $previousSummary['area_names'],
                    'previous_date_range' => $previousDateRange,
                    'area_names' => $areaNames->all(),
                    'approval_url' => $approvalUrl,
                ],
            ]);
        }
    }

    private function formatDateRange(Booking $booking): string
    {
        return sprintf(
            '%s to %s',
            $booking->start_date->format('M j, Y'),
            $booking->end_date->format('M j, Y'),
        );
    }

    private function paymentMethodLabel(string $paymentMethod): string
    {
        return config("thunderpoint.payment_methods.{$paymentMethod}")
            ?? strtoupper(str_replace('_', ' ', $paymentMethod));
    }
}
