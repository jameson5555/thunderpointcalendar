<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertRedirect(route('home', ['auth' => 'login'], absolute: false));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_declined_applicants_see_the_decision_after_entering_valid_credentials(): void
    {
        config(['thunderpoint.approval_contact_email' => null]);
        $user = User::factory()->pendingApproval()->create();
        $user->forceFill(['declined_at' => now()])->save();

        $this->get(route('approval.pending'))
            ->assertSee('Approval pending')
            ->assertDontSee('Account request declined');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionMissing('approvalDeclined');

        $this->followingRedirects()->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()
            ->assertSee('Account request declined')
            ->assertSee('Thunder Point member who referred you')
            ->assertDontSee('Approval pending');

        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_declined_applicants_can_see_the_configured_contact_address(): void
    {
        config(['thunderpoint.approval_contact_email' => 'approvals@example.test']);
        $user = User::factory()->pendingApproval()->create();
        $user->forceFill(['declined_at' => now()])->save();

        $this->get(route('approval.pending'))->assertDontSee('approvals@example.test');

        $this->followingRedirects()->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSee('mailto:approvals@example.test');

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
