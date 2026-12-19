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
        $this->get(route('login'))->assertRedirect(route('about').'#staff-login');

        $this->get(route('about'))->assertOk()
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

    public function test_staff_login_modal_returns_errors_inline_and_redirects_only_after_authentication(): void
    {
        $user = User::factory()->create();
        $this->withHeader('X-Staff-Login-Modal', '1')
            ->postJson(route('login.store'), [
                'email' => $user->email,
                'password' => 'wrong-password',
                'login_return_to' => '/about#staff-login',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email')
            ->assertHeaderMissing('Location');
        $this->assertGuest();

        $this->withSession(['url.intended' => route('dashboard').'?from=login'])
            ->postJson(route('login.store'), [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard').'?from=login');
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('credentialFailures')]
    public function test_failed_credentials_show_the_same_password_feedback(bool $knownEmail): void
    {
        $email = $knownEmail ? User::factory()->create()->email : 'unknown@example.test';

        $response = $this->from(route('about'))->post(route('login.store'), [
            'email' => $email,
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect(route('about').'#staff-login')
            ->assertSessionHasErrors(['email' => __('auth.failed')])
            ->assertSessionHasInput('email', $email)
            ->assertSessionMissing('_old_input.password');

        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get(route('about'))->assertOk()
            ->assertSee('The login information you entered is incorrect.')
            ->assertSee('data-login-rejected', false)
            ->assertSee('aria-describedby="staff-login-password-error"', false)
            ->assertDontSee('aria-describedby="staff-login-email-error"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('value="'.$email.'"', false);

        $this->assertGuest();
    }

    public function test_failed_login_returns_to_the_public_page_that_opened_the_dialog(): void
    {
        foreach (['/', '/programs?area=physical#development-areas', '/contact', '//example.test/programs', 'https://example.test/contact', '/dashboard', '/\\example.test/contact'] as $returnTo) {
            $accepted = in_array($returnTo, ['/', '/programs?area=physical#development-areas', '/contact'], true);
            $destination = $accepted ? url($returnTo) : route('about').'#staff-login';

            $this->post(route('login.store'), [
                'email' => 'unknown@example.test',
                'password' => 'wrong-password',
                'login_return_to' => $returnTo,
            ])->assertRedirect($destination)
                ->assertSessionHasErrors(['email' => __('auth.failed')])
                ->assertSessionMissing('_old_input.password');

            if ($accepted) {
                $this->withCookie(config('session.cookie'), $this->app['session']->getId())
                    ->get(strtok($destination, '#'))->assertOk()
                    ->assertSee('data-open-on-load', false)
                    ->assertSee('The login information you entered is incorrect.');
            }

            $this->app['cache']->store()->clear();
        }
    }

    public static function credentialFailures(): array
    {
        return ['wrong password' => [true], 'unknown email' => [false]];
    }

    public function test_login_validation_marks_the_field_that_requires_correction(): void
    {
        $this->from(route('about'))->post(route('login.store'), ['email' => '', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get(route('about'))->assertOk()
            ->assertSee('aria-describedby="staff-login-email-error"', false)
            ->assertDontSee('data-login-rejected', false);

        $this->from(route('about'))->post(route('login.store'), ['email' => 'staff@example.test'])
            ->assertSessionHasErrors('password');
        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get(route('about'))->assertOk()
            ->assertSee('aria-describedby="staff-login-password-error"', false)
            ->assertDontSee('data-login-rejected', false);
    }

    public function test_login_attempts_from_public_pages_are_still_throttled(): void
    {
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'wrong-password'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('about'))->post(route('login.store'), $credentials)
                ->assertSessionHasErrors('email');
        }

        $this->from(route('about'))->post(route('login.store'), $credentials)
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
