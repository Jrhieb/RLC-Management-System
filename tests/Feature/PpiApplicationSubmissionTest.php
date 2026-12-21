<?php

namespace Tests\Feature;

use App\Mail\ApplicationNoticeMail;
use App\Models\PpiAnswerOption;
use App\Models\PpiHouseholdApplication;
use App\Models\PpiQuestion;
use App\Models\PpiScorecard;
use App\Models\User;
use App\Services\PpiScorecardResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\PpiTestScorecard;
use Tests\TestCase;

class PpiApplicationSubmissionTest extends TestCase
{
    // Sensitive ang points at application data, kaya sabay na chine-check ang intake prerequisites, public output, at persisted score.

    use RefreshDatabase;

    public function test_staging_guest_intake_requires_opt_in_and_keeps_the_email_allowlist(): void
    {
        $this->enableIntake();
        config([
            'ppi.intake.render_service' => 'rlc-staging',
            'ppi.intake.staging_guest_enabled' => true,
            'ppi.intake.staging_recipients' => ['approved@example.test'],
        ]);
        $scorecard = PpiTestScorecard::create();
        Mail::fake();
        $director = User::factory()->create(['role' => 'project_director']);

        $form = $this->get(route('program-application', ['public' => 1]))->assertOk()->assertSee('Staging applications are open');
        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'), [
            'submission_key' => $form->viewData('submissionKey'),
            'contact_preference' => 'email',
            'email' => 'outside@example.test',
        ]);
        $this->postJson(route('ppi-applications.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $payload['email'] = 'approved@example.test';
        $this->postJson(route('ppi-applications.store'), $payload)->assertCreated();
        $this->assertDatabaseCount('ppi_household_applications', 1);

        $this->actingAs($director)->get(route('ppi-applications.index'))->assertOk()
            ->assertSee(PpiHouseholdApplication::query()->sole()->reference);
    }

    public function test_staging_guest_intake_accepts_any_valid_email_when_enabled(): void
    {
        $this->enableIntake();
        config([
            'ppi.intake.render_service' => 'rlc-staging',
            'ppi.intake.staging_guest_enabled' => true,
            'ppi.intake.staging_recipients' => [],
            'ppi.intake.staging_allow_any_email' => true,
        ]);
        $scorecard = PpiTestScorecard::create();
        Mail::fake();

        $form = $this->get(route('program-application', ['public' => 1]))->assertOk()
            ->assertSee('Staging applications are open')
            ->assertDontSee('approved test email address');
        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'), [
            'submission_key' => $form->viewData('submissionKey'),
            'contact_preference' => 'email',
            'email' => 'anyone@example.test',
        ]);
        $this->postJson(route('ppi-applications.store'), $payload)->assertCreated();
        $this->assertDatabaseCount('ppi_household_applications', 1);

        $payload['submission_key'] = $this->get(route('program-application', ['public' => 1]))->viewData('submissionKey');
        $payload['email'] = 'not-an-email';
        $this->postJson(route('ppi-applications.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_both_render_staging_services_require_staff_for_ppi_intake(): void
    {
        $resolver = new PpiScorecardResolver;
        foreach (['rlc-staging', 'rlc-staging-wtnr'] as $service) {
            config(['ppi.intake.render_service' => $service]);
            $this->assertTrue(PpiScorecardResolver::staging());
            $this->assertFalse($resolver->allowsApplicant(null));
        }
    }

    public function test_staging_intake_requires_staff_access_and_an_approved_email(): void
    {
        $this->enableIntake();
        config([
            'ppi.intake.render_service' => 'rlc-staging',
            'ppi.intake.staging_recipients' => [' approved@example.test '],
            'services.brevo.sms_enabled' => true,
        ]);
        $scorecard = PpiTestScorecard::create();

        $this->get(route('program-application', ['public' => 1]))->assertOk()->assertSee('Sample preview');
        $this->postJson(route('ppi-applications.store'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'project_director']));
        $form = $this->get(route('program-application', ['public' => 1]))->assertOk()
            ->assertSee('Staging applications are open')
            ->assertDontSee('value="sms"', false)
            ->assertDontSee('value="phone"', false)->assertSee('28 or below')->assertSee('above 28');

        $submissionKey = $form->viewData('submissionKey');
        $notice = PpiScorecardResolver::stagingPrivacyNotice();
        $version = hash('sha256', $notice);
        $form->assertSee(Str::markdown($notice, ['html_input' => 'strip', 'allow_unsafe_links' => false]), false)
            ->assertSee('name="privacy_notice_version" value="'.$version.'"', false);

        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'), [
            'submission_key' => $submissionKey,
            'contact_preference' => 'email',
            'email' => 'outside@example.test',
        ]);
        $this->postJson(route('ppi-applications.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('ppi_household_applications', 0);

        Mail::fake();
        $payload['email'] = 'Approved@example.test';
        config(['ppi.passing_score' => 29]);
        $this->postJson(route('ppi-applications.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('privacy_notice_version');
        $this->assertDatabaseCount('ppi_household_applications', 0);
        config(['ppi.passing_score' => 28]);
        $this->postJson(route('ppi-applications.store'), $payload)->assertCreated();
        $this->assertDatabaseCount('ppi_household_applications', 1);
        $this->assertDatabaseHas('ppi_household_applications', ['privacy_notice_version' => $version]);

        config(['ppi.intake.render_service' => 'rlc-management-system']);
        $this->get(route('program-application', ['public' => 1]))->assertOk()->assertSee('Sample preview');
        $this->postJson(route('ppi-applications.store'), $payload)->assertForbidden();
    }

    public function test_application_page_shows_a_four_step_preview_without_opening_intake(): void
    {
        config(['ppi.intake.enabled' => false]);

        $this->get(route('program-application', ['public' => 1]))
            ->assertOk()
            ->assertSeeInOrder(['Household Details', 'PPI Questions', 'Household Members', 'Review &amp; Submit'], false)
            ->assertSee('Skip this step')
            ->assertSee('Sample preview')
            ->assertDontSee('name="submission_key"', false);

        $this->assertDatabaseCount('ppi_household_applications', 0);
    }

    public function test_live_form_offers_only_configured_channels_and_always_offers_phone_follow_up(): void
    {
        $this->enableIntake();
        PpiTestScorecard::create();
        config(['services.brevo.sms_enabled' => false]);
        $this->get(route('program-application', ['public' => 1]))->assertOk()->assertDontSee('Sample preview')
            ->assertSee('Phone follow-up')->assertDontSee('value="sms"', false);
        $this->postJson(route('ppi-applications.store'), ['contact_preference' => 'sms'])->assertUnprocessable()->assertJsonValidationErrors('contact_preference');

        config(['services.brevo.sms_enabled' => true]);
        $firstForm = $this->get(route('program-application', ['public' => 1]))->assertOk()
            ->assertDontSee('Sample preview')
            ->assertSee('action="/ppi-applications"', false)
            ->assertSee('Fictional PPI question 1')
            ->assertDontSee('"points"', false)
            ->assertSessionHas('ppi_opened_forms')->viewData('submissionKey');
        $otherForm = $this->get(route('program-application', ['public' => 1]))->assertOk()->viewData('submissionKey');

        $this->assertNotSame($firstForm, $otherForm);
        $this->assertContains($firstForm, session('ppi_opened_forms'));
        $this->assertContains($otherForm, session('ppi_opened_forms'));
    }

    public function test_phone_only_results_use_sms_once_and_delivery_failure_preserves_the_application(): void
    {
        $this->enableIntake();
        Http::preventStrayRequests();
        Http::fake(['https://api.brevo.com/v3/transactionalSMS/send' => Http::response([], 422)]);
        $scorecard = PpiTestScorecard::create();
        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'), ['email' => null, 'contact_preference' => 'sms']);

        $first = $this->withSession(['ppi_submission_key' => $payload['submission_key']])
            ->postJson(route('ppi-applications.store'), $payload)->assertCreated()->json('reference');
        $this->postJson(route('ppi-applications.store'), $payload)->assertOk()->assertJsonPath('reference', $first);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['recipient'] === '+639171234567'
            && str_contains($request['content'], $first)
            && ! str_contains($request['content'], 'score'));
        $this->assertDatabaseHas('ppi_guardian_notices', ['channel' => 'sms', 'kind' => 'receipt', 'status' => 'failed']);
        Mail::assertNothingOutgoing();
    }

    public function test_screening_boundary_is_inclusive_and_keeps_points_private(): void
    {
        $this->enableIntake();
        $scorecard = PpiTestScorecard::create();
        $director = User::factory()->create(['role' => 'project_director']);
        $positive = PpiTestScorecard::answers($scorecard);
        $zero = PpiTestScorecard::answers($scorecard, 'B');

        foreach ([28 => 6, 29 => 7] as $score => $lastAnswer) {
            $answers = array_replace($zero, array_slice($positive, 0, 6), [$lastAnswer => $positive[$lastAnswer]]);
            $payload = PpiTestScorecard::payload($answers, [
                'complete_address' => $score.' Test Street',
                'child_first_name' => 'Child '.$score,
                'household_members' => [['name' => 'Sample member', 'monthly_income' => null]],
            ]);

            $response = $this->withSession(['ppi_submission_key' => $payload['submission_key']])
                ->postJson(route('ppi-applications.store'), $payload)
                ->assertCreated()
                ->assertJsonMissingPath('ppi_score')
                ->assertJsonPath('status', $score === 28 ? 'submitted' : 'did_not_pass_screening');

            if ($score === 28) {
                $this->assertNotEmpty($response->json('reference'));
            } else {
                $response->assertJsonMissingPath('reference')
                    ->assertJsonPath('reapply_on', now()->addDays(30)->toDateString());
                $this->postJson(route('ppi-applications.store'), $payload)->assertOk()
                    ->assertExactJson($response->json());
                $payload['answers'] = $zero;
                $payload['child_first_name'] = 'Changed after submission';
                $this->postJson(route('ppi-applications.store'), $payload)->assertOk()
                    ->assertExactJson($response->json());
            }
        }

        $this->assertDatabaseHas('ppi_household_applications', ['ppi_score' => 28, 'status' => 'submitted']);
        $this->assertDatabaseCount('ppi_household_applications', 1);
        $this->assertDatabaseCount('ppi_application_answers', 10);
        $this->assertDatabaseCount('ppi_household_members', 1);
        $this->assertDatabaseCount('ppi_application_status_events', 1);
        $this->assertDatabaseCount('ppi_screening_cooldowns', 1);
        $this->assertDatabaseHas('ppi_household_members', ['name' => 'Sample member', 'monthly_income' => null]);
        $this->actingAs($director)->getJson(route('dashboard.notifications'))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'New PPI application');
    }

    public function test_intake_stays_closed_until_privacy_configuration_is_complete(): void
    {
        config([
            'ppi.intake.enabled' => false,
            'ppi.intake.privacy_contact' => null,
            'ppi.intake.privacy_acknowledgment' => null,
            'ppi.intake.retention_notice' => null,
        ]);

        $this->postJson(route('ppi-applications.store'), [])->assertForbidden();

        config([
            'ppi.intake.enabled' => true,
            'ppi.intake.privacy_contact' => null,
            'ppi.intake.privacy_acknowledgment' => 'Synthetic acknowledgment',
            'ppi.intake.retention_notice' => 'Synthetic retention notice',
        ]);

        $this->postJson(route('ppi-applications.store'), [])->assertForbidden();
        $this->assertDatabaseCount('ppi_household_applications', 0);
    }

    public function test_screening_cooldown_holds_until_the_displayed_date_without_extending_on_retry(): void
    {
        $this->enableIntake();
        Http::fake();
        $scorecard = PpiTestScorecard::create();
        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard));
        $expiry = today()->addDays(30);
        $this->withSession(['ppi_submission_key' => $payload['submission_key']])
            ->postJson(route('ppi-applications.store'), $payload)
            ->assertCreated()->assertJsonPath('reapply_on', $expiry->toDateString());

        $this->travel(29)->days();
        $payload['submission_key'] = (string) Str::uuid();
        $payload['child_first_name'] = '  FICTIONAL  ';
        $payload['email'] = 'different@example.test';
        $payload['answers'] = PpiTestScorecard::answers($scorecard, 'B');
        $this->withSession(['ppi_submission_key' => $payload['submission_key']])
            ->postJson(route('ppi-applications.store'), $payload)
            ->assertOk()->assertJsonPath('reapply_on', $expiry->toDateString());
        $this->assertDatabaseCount('ppi_household_applications', 0);
        $this->assertDatabaseCount('ppi_director_notifications', 0);
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();

        $this->travelTo($expiry);
        $payload['submission_key'] = (string) Str::uuid();
        $payload['answers'] = PpiTestScorecard::answers($scorecard);
        $this->withSession(['ppi_submission_key' => $payload['submission_key']])
            ->postJson(route('ppi-applications.store'), $payload)
            ->assertCreated()->assertJsonPath('reapply_on', $expiry->copy()->addDays(30)->toDateString());
        $this->assertDatabaseCount('ppi_screening_cooldowns', 1);
    }

    public function test_intake_requires_an_active_scorecard(): void
    {
        $this->enableIntake();

        $this->postJson(route('ppi-applications.store'), [])
            ->assertStatus(503);
        $this->assertDatabaseCount('ppi_household_applications', 0);
    }

    public function test_incomplete_active_scorecard_blocks_intake(): void
    {
        $this->enableIntake();

        $scorecard = PpiScorecard::factory()->create();

        foreach (range(1, 9) as $position) {
            PpiQuestion::factory()->for($scorecard, 'scorecard')->create([
                'code' => 'Q'.$position,
                'position' => $position,
            ]);
        }

        $this->postJson(route('ppi-applications.store'), [])
            ->assertStatus(503);
        $this->assertDatabaseCount('ppi_household_applications', 0);
    }

    public function test_submission_is_scored_stored_and_notifies_verified_directors(): void
    {
        $this->enableIntake();
        $scorecard = PpiTestScorecard::create();
        $director = User::factory()->create(['role' => 'project_director']);
        $unverifiedDirector = User::factory()->unverified()->create(['role' => 'project_director']);
        $caseworker = User::factory()->create();
        $token = (string) Str::uuid();
        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'));

        $response = $this->withSession(['ppi_submission_key' => $token])
            ->postJson(route('ppi-applications.store'), [
                'submission_key' => $token,
            ] + $payload);

        $response->assertCreated()
            ->assertJsonPath('status', 'submitted')
            ->assertJsonPath('message', 'Thank you for applying to RLCP. Your application has been submitted. Please wait for further notice from us by email or phone.')
            ->assertJsonMissingPath('ppi_score')
            ->assertHeader('Cache-Control', 'no-store, private');

        $reference = $response->json('reference');
        $this->assertIsString($reference);
        $this->assertMatchesRegularExpression('/^PPI-\d{4}-[A-Z2-9]{8}$/', $reference);

        $application = PpiHouseholdApplication::query()->sole();
        $this->assertSame($reference, $application->reference);
        $this->assertSame($scorecard->id, $application->ppi_scorecard_id);
        $this->assertSame(0, $application->ppi_score);
        $this->assertSame('submitted', $application->status->value);
        $this->assertNotNull($application->privacy_acknowledged_at);
        $this->assertNotNull($application->guardian_consented_at);
        $this->assertSame($application->privacy_notice_version, $application->guardian_consent_notice_version);
        $this->assertSame(PpiScorecardResolver::privacyNoticeVersion(), $application->privacy_notice_version);
        $this->assertNotNull($application->submitted_at);
        $this->assertNotNull($application->scored_at);
        $this->assertSame(10, $application->answers()->count());
        $this->assertSame(0, (int) $application->answers()->sum('points_awarded'));
        $this->assertSame(1, $application->members()->count());
        $this->assertDatabaseHas('ppi_application_status_events', [
            'ppi_household_application_id' => $application->id,
            'from_status' => null,
            'to_status' => 'submitted',
            'actor_id' => null,
        ]);
        $this->assertDatabaseHas('ppi_director_notifications', [
            'ppi_household_application_id' => $application->id,
            'recipient_id' => $director->id,
            'kind' => 'new_application',
        ]);
        $this->assertDatabaseMissing('ppi_director_notifications', ['recipient_id' => $unverifiedDirector->id]);
        $this->assertDatabaseMissing('ppi_director_notifications', ['recipient_id' => $caseworker->id]);
        $this->assertDatabaseCount('beneficiaries', 0);
        Mail::assertSent(ApplicationNoticeMail::class, fn (ApplicationNoticeMail $mail): bool => $mail->hasTo($payload['email']) && $mail->reference === $reference);
    }

    public function test_repeating_the_same_submission_key_returns_the_original_application(): void
    {
        $this->enableIntake();
        $scorecard = PpiTestScorecard::create();
        $token = (string) Str::uuid();
        $payload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'));

        $first = $this->withSession(['ppi_submission_key' => $token])
            ->postJson(route('ppi-applications.store'), ['submission_key' => $token] + $payload)
            ->assertCreated()
            ->json('reference');

        $second = $this->postJson(route('ppi-applications.store'), ['submission_key' => $token] + $payload)
            ->assertOk()
            ->json('reference');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('ppi_household_applications', 1);
        $this->assertDatabaseCount('ppi_application_answers', 10);
        Mail::assertSentCount(1);
    }

    public function test_a_pending_child_is_blocked_but_a_sibling_can_apply(): void
    {
        $this->enableIntake();
        $scorecard = PpiTestScorecard::create();
        $firstToken = (string) Str::uuid();
        $firstPayload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'), [
            'contact_number' => '0917-123-4567',
        ]);

        $this->withSession(['ppi_submission_key' => $firstToken])
            ->postJson(route('ppi-applications.store'), ['submission_key' => $firstToken] + $firstPayload)
            ->assertCreated();

        $secondToken = (string) Str::uuid();
        $secondPayload = PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'B'), [
            'submission_key' => $secondToken,
            'contact_number' => '+639171234567',
        ]);

        $this->withSession(['ppi_submission_key' => $secondToken])
            ->postJson(route('ppi-applications.store'), $secondPayload)
            ->assertStatus(422);

        $secondPayload['child_first_name'] = 'Another fictional child';
        $this->postJson(route('ppi-applications.store'), $secondPayload)->assertCreated();
        $this->assertDatabaseCount('ppi_household_applications', 2);
    }

    public function test_submission_requires_a_session_bound_token(): void
    {
        $this->enableIntake();
        $scorecard = PpiTestScorecard::create();
        $token = (string) Str::uuid();

        $this->postJson(
            route('ppi-applications.store'),
            ['submission_key' => $token] + PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard)),
        )->assertForbidden();

        $this->assertDatabaseCount('ppi_household_applications', 0);
    }

    public function test_submission_validates_every_required_field_and_answer(): void
    {
        $this->enableIntake();
        $scorecard = PpiTestScorecard::create();
        $token = (string) Str::uuid();

        $this->withSession(['ppi_submission_key' => $token])
            ->postJson(route('ppi-applications.store'), ['submission_key' => $token])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'child_first_name',
                'child_last_name',
                'child_sex',
                'child_date_of_birth',
                'guardian_name',
                'guardian_relationship',
                'contact_number',
                'barangay',
                'city_municipality',
                'complete_address',
                'privacy_acknowledgment',
                'answers',
            ]);

        $answers = PpiTestScorecard::answers($scorecard);
        array_pop($answers);

        $this->postJson(
            route('ppi-applications.store'),
            ['submission_key' => $token] + PpiTestScorecard::payload($answers),
        )->assertStatus(422)->assertJsonValidationErrors(['answers']);

        $this->assertDatabaseCount('ppi_household_applications', 0);
    }

    public function test_a_negative_score_is_stored_as_a_signed_value(): void
    {
        $this->enableIntake();

        $scorecard = PpiScorecard::factory()->create(['version' => 'test-1']);

        foreach (range(1, 10) as $position) {
            $question = PpiQuestion::factory()->for($scorecard, 'scorecard')->create([
                'code' => 'Q'.$position,
                'position' => $position,
            ]);

            PpiAnswerOption::factory()->for($question, 'question')->create([
                'code' => 'A',
                'points' => -2,
                'position' => 1,
            ]);

            PpiAnswerOption::factory()->for($question, 'question')->create([
                'code' => 'B',
                'points' => 1,
                'position' => 2,
            ]);
        }

        $scorecard = $scorecard->fresh(['questions.options']);
        $token = (string) Str::uuid();

        $this->withSession(['ppi_submission_key' => $token])
            ->postJson(
                route('ppi-applications.store'),
                ['submission_key' => $token] + PpiTestScorecard::payload(PpiTestScorecard::answers($scorecard, 'A')),
            )
            ->assertCreated();

        $this->assertDatabaseHas('ppi_household_applications', ['ppi_score' => -20]);
    }

    private function enableIntake(): void
    {
        config([
            'ppi.intake.enabled' => true,
            'ppi.intake.privacy_contact' => 'Synthetic privacy contact',
            'ppi.intake.privacy_acknowledgment' => 'Synthetic privacy acknowledgment',
            'ppi.intake.retention_notice' => 'Synthetic retention notice',
            'ppi.scorecard.version' => 'test-1',
            'mail.mailers.brevo.key' => 'synthetic-mail',
            'services.brevo.sms_enabled' => true,
            'services.brevo.sms_key' => 'synthetic-sms',
            'services.brevo.sms_sender' => 'RLCP',
            'services.brevo.sms_country_codes' => ['63'],
            'services.brevo.sms_daily_limit' => 5,
        ]);
    }
}
