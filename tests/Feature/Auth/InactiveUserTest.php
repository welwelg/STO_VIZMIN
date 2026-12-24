<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class InactiveUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_inactive_user_cannot_log_in_with_a_password()
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account is deactivated. Please contact an admin.']);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_that_the_account_is_inactive()
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_an_inactive_user_does_not_reach_the_two_factor_challenge()
    {
        $user = User::factory()->withTwoFactor()->inactive()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('login.id');
    }

    public function test_only_active_users_may_log_in_with_a_passkey()
    {
        $this->assertTrue($this->passkeyLoginIsAllowedFor(User::factory()->create()));
        $this->assertFalse($this->passkeyLoginIsAllowedFor(User::factory()->inactive()->create()));
    }

    public function test_a_user_deactivated_while_signed_in_is_logged_out()
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('dashboard'))->assertOk();

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk();
    }

    public function test_an_inactive_user_cannot_finish_a_change_they_had_open()
    {
        $user = User::factory()->inactive()->create(['name' => 'Before']);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'After', 'email' => $user->email])
            ->assertRedirect(route('login'));

        $this->assertSame('Before', $user->fresh()->name);
    }

    private function passkeyLoginIsAllowedFor(User $user): bool
    {
        return Passkeys::allowsLogin(new Request, (new Passkey)->setRelation('user', $user));
    }
}
