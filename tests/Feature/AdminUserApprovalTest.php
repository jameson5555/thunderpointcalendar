<?php

namespace Tests\Feature;

use App\Mail\UserAccountApprovedMail;
use App\Models\LivingArea;
use App\Models\User;
use Database\Seeders\LivingAreaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminUserApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LivingAreaSeeder::class);
    }

    public function test_admin_screen_shows_pending_account_approvals(): void
    {
        $admin = User::factory()->create(['site_role' => 'admin']);
        $pendingUser = User::factory()->pendingApproval()->create([
            'name' => 'Pending Person',
            'email' => 'pending@example.com',
            'referral' => 'Avery Member',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Pending account approvals')
            ->assertSee($pendingUser->name)
            ->assertSee($pendingUser->email)
            ->assertSee('Referred by Avery Member')
            ->assertSee('Approve User')
            ->assertSee('Decline request');
    }

    public function test_admin_can_approve_a_pending_user(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['site_role' => 'admin']);
        $pendingUser = User::factory()->pendingApproval()->create([
            'name' => 'Needs Approval',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.approve', $pendingUser))
            ->assertRedirect(route('admin.index', absolute: false));

        $this->assertNotNull($pendingUser->fresh()->approved_at);

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('data-flash-toast-region', false)
            ->assertSee('Needs Approval is now approved.')
            ->assertSee('No pending users right now.');

        Mail::assertNothingSent();
        $this->patch(route('admin.users.approve', $pendingUser))->assertRedirect();
        $this->deliverQueuedNotifications();
        Mail::assertSent(UserAccountApprovedMail::class, 1);
        Mail::assertSent(UserAccountApprovedMail::class, fn (UserAccountApprovedMail $mail) => $mail->hasTo($pendingUser->email)
            && $mail->loginUrl === route('login'));
    }

    public function test_admin_can_decline_and_reopen_an_account_request(): void
    {
        $admin = User::factory()->create(['site_role' => 'admin']);
        $pendingUser = User::factory()->pendingApproval()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.decline', $pendingUser))
            ->assertRedirect(route('admin.index').'#account-approvals');

        $pendingUser->refresh();
        $this->assertNotNull($pendingUser->declined_at);
        $this->assertNull($pendingUser->approved_at);

        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('No pending users right now.')
            ->assertSee('Declined requests (1)')
            ->assertSee($pendingUser->email)
            ->assertSee('Return to pending');

        $this->patch(route('admin.users.approve', $pendingUser))
            ->assertSessionHas('status', 'Return the declined request from '.$pendingUser->name.' to pending before approving it.');

        $this->assertNull($pendingUser->fresh()->approved_at);

        $this->patch(route('admin.users.reopen', $pendingUser))
            ->assertRedirect(route('admin.index').'#account-approvals');

        $this->assertNull($pendingUser->fresh()->declined_at);
        $this->get(route('admin.index'))
            ->assertSee('Decline request from '.$pendingUser->name)
            ->assertDontSee('Declined requests');

        $this->patch(route('admin.users.approve', $pendingUser))->assertRedirect();
        $this->assertNotNull($pendingUser->fresh()->approved_at);
    }

    public function test_an_approved_user_cannot_be_declined_as_a_pending_request(): void
    {
        $admin = User::factory()->create(['site_role' => 'admin']);
        $approvedUser = User::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.decline', $approvedUser))
            ->assertSessionHas('status', 'Only pending requests can be declined. The request from '.$approvedUser->name.' has already been reviewed.');

        $approvedUser->refresh();
        $this->assertNotNull($approvedUser->approved_at);
        $this->assertNull($approvedUser->declined_at);
    }

    public function test_non_admin_users_cannot_review_account_requests(): void
    {
        $poobah = User::factory()->create();
        $managedArea = LivingArea::query()->firstOrFail();
        $poobah->managedAreas()->attach($managedArea->id, ['role' => 'poobah']);
        $pendingUser = User::factory()->pendingApproval()->create();

        $this->actingAs($poobah)
            ->patch(route('admin.users.approve', $pendingUser))
            ->assertForbidden();

        $this->patch(route('admin.users.decline', $pendingUser))->assertForbidden();
        $this->patch(route('admin.users.reopen', $pendingUser))->assertForbidden();

        $this->assertNull($pendingUser->fresh()->approved_at);
    }
}
