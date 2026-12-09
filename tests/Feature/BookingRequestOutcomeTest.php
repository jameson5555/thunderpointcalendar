<?php

namespace Tests\Feature;

use App\Mail\BookingStatusChangedMail;
use App\Models\Booking;
use App\Models\LivingArea;
use App\Models\User;
use App\Services\BookingGroupService;
use Database\Seeders\LivingAreaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BookingRequestOutcomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LivingAreaSeeder::class);
    }

    public function test_poobah_can_decline_only_their_pending_area_and_notify_the_member(): void
    {
        Mail::fake();
        $member = User::factory()->create();
        $poobah = User::factory()->create();
        [$first, $second] = $this->createRequest($member)->all();
        $group = $first->booking_group;
        $poobah->managedAreas()->attach($first->living_area_id, ['role' => 'poobah']);
        $reason = 'The area is closed for repairs.';
        $declineUrl = route('admin.bookings.decline', $group);

        $this->actingAs($member)->patch($declineUrl, ['reason' => $reason])->assertForbidden();
        $this->actingAs($poobah)->patch($declineUrl)->assertSessionHasErrors('reason');
        $this->patch($declineUrl, ['reason' => $reason])->assertRedirect(route('admin.index').'#booking-group-'.$group);
        $this->patch($declineUrl, ['reason' => $reason])->assertRedirect();

        $this->assertSame(Booking::STATUS_DECLINED, $first->fresh()->status);
        $this->assertSame($reason, $first->fresh()->decline_reason);
        $this->assertSame(Booking::STATUS_DRAFT, $second->fresh()->status);
        $this->assertDatabaseHas('booking_activity_logs', [
            'booking_id' => $first->id, 'actor_id' => $poobah->id, 'action' => 'booking_declined',
        ]);

        $this->actingAs($member)->get(route('dashboard'))->assertOk()->assertSee($reason);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertDontSee($reason);

        Mail::assertNothingSent();
        $this->deliverQueuedNotifications();
        Mail::assertSent(BookingStatusChangedMail::class, 1);
        Mail::assertSent(BookingStatusChangedMail::class, fn (BookingStatusChangedMail $mail) => $mail->hasTo($member->email)
            && $mail->reason === $reason && $mail->areaNames === [$first->livingArea->name]);
    }

    public function test_member_can_withdraw_pending_areas_without_cancelling_confirmed_areas(): void
    {
        $member = User::factory()->create();
        $poobah = User::factory()->create();
        [$first, $second] = $this->createRequest($member)->all();
        $group = $first->booking_group;
        $poobah->managedAreas()->attach($first->living_area_id, ['role' => 'poobah']);

        $this->actingAs($poobah)->patch(route('admin.bookings.approve', $group))->assertRedirect();
        $this->actingAs(User::factory()->create())->patch(route('bookings.withdraw', $group))->assertNotFound();
        $this->actingAs($member)->patch(route('bookings.withdraw', $group))
            ->assertRedirect(route('dashboard').'#your-booking-'.$group);

        $this->assertSame(Booking::STATUS_ACTIVE, $first->fresh()->status);
        $this->assertSame(Booking::STATUS_WITHDRAWN, $second->fresh()->status);
        $this->get(route('dashboard'))->assertSee($second->livingArea->name.' — Withdrawn')->assertDontSee('Withdraw pending areas');

        $this->actingAs($poobah)->patch(route('admin.bookings.update', $group), [
            'living_area_ids' => [$first->living_area_id],
            'guest_name' => 'Updated guest',
            'start_date' => '2030-07-12',
            'end_date' => '2030-07-14',
        ])->assertRedirect(route('admin.index'));

        $this->assertSame('Updated guest', $first->fresh()->guest_name);
        $this->assertSame(Booking::STATUS_WITHDRAWN, $second->fresh()->status);
    }

    public function test_a_legacy_booking_without_a_group_can_be_approved(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['site_role' => 'admin']);
        $booking = $this->createRequest($member)->first();
        $booking->update(['booking_group' => null]);

        $this->actingAs($admin)->patch(route('admin.bookings.approve', $booking->id))->assertRedirect();

        $this->assertSame(Booking::STATUS_ACTIVE, $booking->fresh()->status);
        $this->assertDatabaseHas('notification_logs', [
            'booking_id' => $booking->id,
            'booking_group' => (string) $booking->id,
            'notification_type' => 'booking_approved',
        ]);
    }

    private function createRequest(User $member): Collection
    {
        return app(BookingGroupService::class)->create($member, LivingArea::query()->orderBy('id')->take(2)->get(), [
            'guest_name' => 'Test guest',
            'start_date' => '2030-07-10',
            'end_date' => '2030-07-11',
        ]);
    }
}
