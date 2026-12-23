<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginSessionIntegrityTest extends TestCase
{
    // Session transitions ang focus dito dahil puwedeng maapektuhan ng login flow ang dating session data.

    use RefreshDatabase;

    #[DataProvider('staffRoles')]
    public function test_database_session_login_recovers_from_invalid_credentials_and_supports_logout_and_login(string $role, string $view): void
    {
        $this->useIsolatedDatabaseSessionsWithCsrf();
        $password = Str::random(24);
        $user = User::factory()->create(['role' => $role, 'password' => Hash::make($password)]);
        $form = $this->get(route('about'))->assertOk()->assertSee('id="staff-login-dialog"', false);
        $token = $this->formToken($form);
        $this->nextRequest($form);
        $invalid = $this->post(route('login.store'), ['_token' => $token, 'email' => $user->email, 'password' => $password.'x'])
            ->assertRedirect(route('about').'#staff-login');
        $this->assertGuest();
        $this->nextRequest($invalid);

        $form = $this->get(route('about'))->assertOk();
        $token = $this->formToken($form);
        $this->nextRequest($form);
        $login = $this->post(route('login.store'), ['_token' => $token, 'email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->nextRequest($login);
        $dashboard = $this->get(route('dashboard'))->assertOk()->assertViewIs($view);
        $logoutToken = $this->app['session']->token();
        $this->nextRequest($dashboard);
        $logout = $this->post(route('logout'), ['_token' => $logoutToken])->assertRedirect(route('home'));
        $this->assertGuest();
        $this->nextRequest($logout);

        $form = $this->get(route('about'))->assertOk();
        $token = $this->formToken($form);
        $this->nextRequest($form);
        $this->post(route('login.store'), ['_token' => $token, 'email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertSame($role, $user->fresh()->role);
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_replaying_the_pre_login_cookie_and_form_is_still_rejected_by_csrf(): void
    {
        $this->useIsolatedDatabaseSessionsWithCsrf();
        $password = Str::random(24);
        $user = User::factory()->create(['password' => Hash::make($password)]);
        $form = $this->get(route('about'))->assertOk();
        $cookieName = config('session.cookie');
        $originalCookie = $form->getCookie($cookieName)->getValue();
        $token = $this->formToken($form);
        $this->nextRequest($form);
        $login = $this->post(route('login.store'), ['_token' => $token, 'email' => $user->email, 'password' => $password])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(hash_equals($originalCookie, $login->getCookie($cookieName)->getValue()));
        $this->nextRequest($login);
        $this->withCookie($cookieName, $originalCookie);
        $this->post(route('login.store'), ['_token' => $token, 'email' => $user->email, 'password' => $password])->assertStatus(419);
        $this->assertGuest();
        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, User::query()->count());
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_approval_revocation_blocks_report_exports_in_the_existing_session(): void
    {
        $this->useIsolatedDatabaseSessionsWithCsrf();
        $user = User::factory()->create();
        $form = $this->get(route('about'))->assertOk();
        $token = $this->formToken($form);
        $this->nextRequest($form);
        $login = $this->post(route('login.store'), ['_token' => $token, 'email' => $user->email, 'password' => 'password']);
        $login->assertRedirect(route('dashboard', absolute: false));
        $this->nextRequest($login);
        $url = route('assistance.export', ['month' => '2026-10', 'format' => 'csv']);
        $export = $this->get($url)->assertOk();

        User::query()->whereKey($user->id)->update(['approval_status' => 'rejected']);
        $this->nextRequest($export);

        $this->withCredentials()->getJson($url)->assertForbidden();
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('staffRoles')]
    public function test_staff_workspace_requires_confirmed_two_factor_enrollment_when_enabled(string $role, string $view): void
    {
        config(['fortify.require_staff_two_factor' => true]);
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))->assertOk()->assertSee('Set up two-factor authentication to access the staff workspace.');

        $user->forceFill(['two_factor_secret' => encrypt('test-secret')])->save();
        $this->getJson(route('assistance.export', ['month' => '2026-10', 'format' => 'csv']))->assertForbidden();

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->get(route('dashboard'))->assertOk()->assertViewIs($view);
    }

    public static function staffRoles(): array
    {
        return [
            'Director' => ['project_director', 'dashboard'],
            'Caseworker' => ['caseworker', 'dashboard.caseworker'],
        ];
    }

    private function useIsolatedDatabaseSessionsWithCsrf(): void
    {
        // TestCase already guarded SQLite :memory:, fake mail and temporary paths before boot.
        config(['session.driver' => 'database', 'session.connection' => 'sqlite']);
        $this->app['env'] = 'local';
        $this->resetRequestServices();
    }

    private function nextRequest(TestResponse $response): void
    {
        $name = config('session.cookie');
        $cookie = $response->getCookie($name);
        $this->assertNotNull($cookie);
        $this->withCookie($name, $cookie->getValue());
        $this->resetRequestServices();
    }

    private function resetRequestServices(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
    }

    private function formToken(TestResponse $response): string
    {
        $matched = preg_match('/name="_token"\s+value="([^"]+)"/', $response->getContent(), $matches);
        $this->assertTrue($matched === 1);

        return html_entity_decode($matches[1], ENT_QUOTES);
    }
}
