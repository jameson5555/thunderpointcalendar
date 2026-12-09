<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\BookingGroupService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminBookingCancelController extends Controller
{
    public function __construct(private readonly BookingGroupService $bookingGroups) {}

    public function __invoke(Request $request, string $bookingGroup): RedirectResponse
    {
        $query = $this->manageableBookings($request, $bookingGroup)->where('status', Booking::STATUS_ACTIVE);
        $bookings = $this->bookingGroups->closeBookings($query, $bookingGroup, $request->user(), Booking::STATUS_CANCELLED);

        abort_if($bookings->isEmpty(), 404);

        return redirect()
            ->route('admin.index')
            ->with('status', 'Confirmed stay cancelled.');
    }

    public function decline(Request $request, string $bookingGroup): RedirectResponse
    {
        $query = $this->manageableBookings($request, $bookingGroup)->where('status', Booking::STATUS_DRAFT);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $declined = $this->bookingGroups->closeBookings($query, $bookingGroup, $request->user(), Booking::STATUS_DECLINED, $validated['reason']);

        return redirect()->route('admin.index')->withFragment('booking-group-'.$bookingGroup)
            ->with('status', $declined->isEmpty()
                ? 'There are no pending areas to decline for this request.'
                : 'Pending areas declined.');
    }

    private function manageableBookings(Request $request, string $bookingGroup): Builder
    {
        $user = $request->user();

        abort_unless($user?->canAccessAdmin(), 403);

        return Booking::query()->inGroup($bookingGroup)
            ->when(! $user->isAdmin(), fn (Builder $query) => $query->whereIn('living_area_id', $user->managedAreaIds()));
    }
}
