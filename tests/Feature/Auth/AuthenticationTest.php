<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    // Ang login response ang contract na sinusukat kasama ang guest at authenticated session state.

    use RefreshDatabase;

    public function test_login_redirects_to_the_staff_login_dialog(): void
    {
        $this->get(route('login'))->assertRedirect(route('home').'#staff-login');

        $this->get(route('home'))->assertOk()
            ->assertSee('id="staff-login-dialog"', false)
            ->assertSee('action="'.route('login.store').'"', false);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }

    #[DataProvider('credentialFailures')]
    public function test_failed_credentials_show_the_same_password_feedback(bool $knownEmail): void
    {
        $email = $knownEmail ? User::factory()->create()->email : 'unknown@example.test';

        $response = $this->from(route('home'))->post(route('login.store'), [
            'email' => $email,
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect(route('home').'#staff-login')
            ->assertSessionHasErrors(['email' => __('auth.failed')])
            ->assertSessionHasInput('email', $email)
            ->assertSessionMissing('_old_input.password');

        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get(route('home'))->assertOk()
            ->assertSee('Email or password is incorrect. Check your email and try again, or reset your password.')
            ->assertSee('data-login-rejected', false)
            ->assertSee('aria-describedby="staff-login-password-error"', false)
            ->assertDontSee('aria-describedby="staff-login-email-error"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('value="'.$email.'"', false);

        $this->assertGuest();
    }

    public static function credentialFailures(): array
    {
        return ['wrong password' => [true], 'unknown email' => [false]];
    }

    public function test_login_validation_marks_the_field_that_requires_correction(): void
    {
        $this->from(route('home'))->post(route('login.store'), ['email' => '', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get(route('home'))->assertOk()
            ->assertSee('aria-describedby="staff-login-email-error"', false)
            ->assertDontSee('data-login-rejected', false);

        $this->from(route('home'))->post(route('login.store'), ['email' => 'staff@example.test'])
            ->assertSessionHasErrors('password');
        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get(route('home'))->assertOk()
            ->assertSee('aria-describedby="staff-login-password-error"', false)
            ->assertDontSee('data-login-rejected', false);
    }

    public function test_login_attempts_from_public_pages_are_still_throttled(): void
    {
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'wrong-password'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('home'))->post(route('login.store'), $credentials)
                ->assertSessionHasErrors('email');
        }

        $this->from(route('home'))->post(route('login.store'), $credentials)
            ->assertTooManyRequests();

        $this->assertGuest();
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }
}
