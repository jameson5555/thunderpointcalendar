<?php

namespace Tests\Feature;

use App\Mail\DraftBookingSubmittedMail;
use App\Models\Booking;
use App\Models\LivingArea;
use App\Models\NotificationLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\LivingAreaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BookingReliabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_deletion_preserves_confirmed_stays_and_admin_can_still_edit_them(): void
    {
        $this->seed(LivingAreaSeeder::class);
        $creator = User::factory()->create();
        $admin = User::factory()->create(['site_role' => 'admin']);
        $area = LivingArea::firstOrFail();
        $booking = Booking::create([
            'booking_group' => 'preserved-stay',
            'living_area_id' => $area->id,
            'created_by' => $creator->id,
            'guest_name' => 'Existing Guest',
            'start_date' => '2030-06-10',
            'end_date' => '2030-06-12',
            'status' => Booking::STATUS_ACTIVE,
        ]);

        // Exercise the schema change with an existing stay, as on deployment.
        $migration = require database_path('migrations/2026_10_27_000001_preserve_bookings_when_users_are_deleted.php');
        $migration->down();
        $migration->up();
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'created_by' => $creator->id]);

        $this->actingAs($creator)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertNull($creator->fresh());
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'created_by' => null, 'status' => Booking::STATUS_ACTIVE]);
        $this->actingAs($admin)->post('/bookings', [
            'living_area_ids' => [$area->id], 'guest_name' => 'Overlapping Guest',
            'start_date' => '2030-06-11', 'end_date' => '2030-06-11',
        ])->assertSessionHasErrors('living_area_ids');

        $this->actingAs($admin)->patch('/admin/bookings/preserved-stay', [
            'living_area_ids' => [$area->id], 'guest_name' => 'Updated Guest',
            'start_date' => '2030-06-10', 'end_date' => '2030-06-13',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin');
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'guest_name' => 'Updated Guest', 'created_by' => null]);
    }

    public function test_month_and_navigation_do_not_overflow_at_month_end(): void
    {
        CarbonImmutable::setTestNow('2026-03-31 12:00:00');
        try {
            $user = User::factory()->create();
            $this->actingAs($user)->get('/dashboard?month=2026-02')
                ->assertOk()->assertViewHas('monthLabel', 'February 2026')
                ->assertSee('month=2026-01', false)->assertSee('month=2026-03', false);
            $this->get('/dashboard?month=2026-03')->assertOk()
                ->assertSee('month=2026-02', false)->assertSee('month=2026-04', false);
            $this->get('/dashboard?month=2026-12')->assertOk()
                ->assertSee('month=2027-01', false);
            $this->getJson('/dashboard?month=2026-13')->assertUnprocessable()->assertJsonValidationErrors('month');
            $this->getJson('/dashboard?month=invalid')->assertUnprocessable()->assertJsonValidationErrors('month');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_booking_and_approval_succeed_without_contacting_smtp(): void
    {
        $this->seed(LivingAreaSeeder::class);
        $admin = User::factory()->create(['site_role' => 'admin']);
        $guest = User::factory()->create();
        Mail::shouldReceive('to')->never();

        $this->actingAs($guest)->post('/bookings', [
            'living_area_ids' => [LivingArea::firstOrFail()->id],
            'guest_name' => 'Queued Guest', 'start_date' => '2030-06-10', 'end_date' => '2030-06-12',
        ])->assertRedirect('/dashboard');
        $booking = Booking::firstOrFail();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertNull(NotificationLog::firstOrFail()->sent_at);

        $this->actingAs($admin)->patch('/admin/bookings/'.$booking->booking_group.'/approve')
            ->assertRedirect('/admin');
        $this->assertSame(Booking::STATUS_ACTIVE, $booking->fresh()->status);
        $this->assertDatabaseCount('jobs', 2);
        $this->assertDatabaseCount('notification_logs', 2);
    }

    public function test_failed_mail_can_be_retried_and_is_only_marked_sent_after_delivery(): void
    {
        $this->seed(LivingAreaSeeder::class);
        User::factory()->create(['site_role' => 'admin']);
        $this->actingAs(User::factory()->create())->post('/bookings', [
            'living_area_ids' => [LivingArea::firstOrFail()->id],
            'guest_name' => 'Retry Guest', 'start_date' => '2030-06-10', 'end_date' => '2030-06-12',
        ])->assertRedirect('/dashboard');

        $job = Queue::connection('database')->pop();
        $this->assertNotNull($job);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP unavailable'));
        try {
            $job->fire();
            $this->fail('Delivery should fail while SMTP is unavailable.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('SMTP unavailable', $exception->getMessage());
            $job->release(0);
        }
        $this->assertNull(NotificationLog::firstOrFail()->sent_at);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('jobs', 1);

        Mail::shouldReceive('getDefaultDriver')->andReturn('array');
        Mail::fake();
        $this->deliverQueuedNotifications();
        $this->assertNotNull(NotificationLog::firstOrFail()->sent_at);
        $this->assertDatabaseCount('jobs', 0);
        Mail::assertSent(DraftBookingSubmittedMail::class, 1);

        // A retry after successful completion must not send the same log twice.
        $job->fire();
        Mail::assertSent(DraftBookingSubmittedMail::class, 1);
    }
}
