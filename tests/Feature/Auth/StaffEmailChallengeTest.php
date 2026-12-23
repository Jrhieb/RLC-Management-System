<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\StaffEmailChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StaffEmailChallengeTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $codes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['fortify.staff_email_challenge' => true, 'fortify.require_staff_two_factor' => true]);
    }

    public function test_verified_staff_remain_guests_until_their_single_use_code_is_confirmed(): void
    {
        // The resend countdown is in whole seconds, so a slow run would show 59.
        $this->freezeTime();
        $user = User::factory()->create(['role' => 'project_director', 'email' => 'jordan@example.test']);
        $this->captureCodes(1);
        $challenge = route('staff-email.challenge');
        $this->get($challenge)->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrect'])
            ->assertSessionHasErrors('email');
        $this->start($user);
        $this->assertGuest();
        $id = session(StaffEmailChallenge::SESSION_KEY);
        $this->get($challenge)->assertOk()
            ->assertSee('data-auth-initial="email-code"', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSeeTextInOrder(['Check', 'your inbox'])
            ->assertSee('j***@example.test')
            ->assertDontSee($user->email)
            ->assertSee('data-code-resend="60"', false);

        $this->post(route('staff-email.verify'), ['code' => $this->codes[0]])->assertRedirect()
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, session(StaffEmailChallenge::VERIFIED_KEY));
        $this->assertNull(session(StaffEmailChallenge::SESSION_KEY));
        $this->get(route('dashboard'))->assertOk();

        $this->post(route('logout'))->assertRedirect();
        $this->withSession([StaffEmailChallenge::SESSION_KEY => $id])->from($challenge)
            ->post(route('staff-email.verify'), ['code' => $this->codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_verification_stays_on_the_public_page_that_opened_login(): void
    {
        $user = User::factory()->create(['role' => 'project_director', 'email' => 'jordan@example.test']);
        $this->captureCodes(2);
        $origin = '/programs?area=physical#development-areas';

        $this->post(route('login.store'), [
            'email' => $user->email, 'password' => 'password', 'login_return_to' => $origin,
        ])->assertRedirect(url($origin));
        $this->assertGuest();
        $this->get('/programs?area=physical')->assertOk()
            ->assertSee('data-auth-initial="email-code"', false)
            ->assertSee('j***@example.test')
            ->assertHeader('Cache-Control', 'no-store, private');

        $wrong = $this->codes[0] === '000000' ? '000001' : '000000';
        $this->post(route('staff-email.verify'), ['code' => $wrong])
            ->assertRedirect(url($origin))->assertSessionHasErrors('code');
        $this->withCookie(config('session.cookie'), $this->app['session']->getId())
            ->get('/programs?area=physical')->assertSee('The code is incorrect.');
        $this->travel(61)->seconds();
        $this->post(route('staff-email.resend'))->assertRedirect(url($origin));
        $this->get('/programs?area=physical')->assertSee('A new sign-in code was sent.');
        $this->post(route('staff-email.verify'), ['code' => $this->codes[1]])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_resend_throttles_requests_and_invalidates_the_expired_code(): void
    {
        $user = User::factory()->create(['role' => 'project_director']);
        $this->captureCodes(2);
        $this->start($user);
        $this->from(route('staff-email.challenge'))->post(route('staff-email.resend'))->assertSessionHasErrors('code');
        $this->travel(6)->minutes();
        $this->get(route('staff-email.challenge'))->assertSee('data-code-resend="0"', false);
        $this->from(route('staff-email.challenge'))->post(route('staff-email.verify'), ['code' => $this->codes[0]])
            ->assertSessionHasErrors('code');
        $this->post(route('staff-email.resend'))->assertSessionHas('status', 'A new sign-in code was sent.');
        $this->assertGuest();
        $this->post(route('staff-email.verify'), ['code' => $this->codes[1]])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_five_failed_guesses_end_the_challenge(): void
    {
        $user = User::factory()->create(['role' => 'project_director']);
        $this->captureCodes(1);
        $this->start($user);
        $wrong = $this->codes[0] === '000000' ? '000001' : '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('staff-email.challenge'))->post(route('staff-email.verify'), ['code' => $wrong])
                ->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');
        }

        $this->post(route('staff-email.verify'), ['code' => $this->codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_staff_workspace_rejects_a_session_without_completed_verification(): void
    {
        $user = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_email_challenge_is_disabled_by_default_outside_staging_configuration(): void
    {
        config(['fortify.staff_email_challenge' => false, 'fortify.require_staff_two_factor' => false]);
        $user = User::factory()->create(['role' => 'project_director']);
        Mail::shouldReceive('raw')->never();
        $this->get(route('staff-email.challenge'))->assertNotFound();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_new_staff_verify_at_first_login_without_gaining_pending_workspace_access(): void
    {
        config(['fortify.staff_email_challenge' => false, 'fortify.require_staff_two_factor' => false]);
        $user = User::factory()->unverified()->pendingApproval()->create(['staff_registration_acknowledged_at' => now()]);
        $this->captureCodes(1);
        $this->start($user);
        $this->assertGuest();
        $this->post(route('staff-email.verify'), ['code' => $this->codes[0]])->assertRedirect(route('account.status'));
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->assertFalse($user->canAccessStaff());
        $this->get(route('dashboard'))->assertRedirect(route('account.status'));
    }

    private function start(User $user): void
    {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => '1'])
            ->assertRedirect(route('staff-email.challenge'));
    }

    private function captureCodes(int $count): void
    {
        Mail::shouldReceive('raw')->times($count)->withArgs(function (string $body, callable $message): bool {
            if (! preg_match('/\b([0-9]{6})\b/', $body, $matches)) {
                return false;
            }

            $this->codes[] = $matches[1];

            return true;
        });
    }
}
