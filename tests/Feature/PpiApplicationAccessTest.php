<?php

namespace Tests\Feature;

use App\Enums\PpiApplicationStatus;
use App\Models\BeneficiaryApplication;
use App\Models\PpiDirectorNotification;
use App\Models\PpiHouseholdApplication;
use App\Models\User;
use App\Services\PpiScorecardResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Tests\Support\PpiTestScorecard;
use Tests\Support\TestIsolation;
use Tests\TestCase;

class PpiApplicationAccessTest extends TestCase
{
    // Director review ang access boundary, habang ang tracked statuses ang basehan kung kailan puwedeng mag-handoff.

    use RefreshDatabase;

    public function test_application_sheet_uses_staff_scope_and_keeps_the_public_form_available(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $assigned = BeneficiaryApplication::submit(['guardian_name' => 'Fixture Guardian', 'contact_number' => '09123456789', 'barangay' => 'Test', 'municipality' => 'Test City', 'reason' => 'Fixture']);
        $assigned->forceFill(['assigned_caseworker_id' => $worker->id])->save();
        PpiHouseholdApplication::factory()->create([
            'beneficiary_application_id' => $assigned->id, 'child_first_name' => 'Sample', 'child_last_name' => 'Applicant',
        ]);
        $unassigned = BeneficiaryApplication::submit(['guardian_name' => 'Other Guardian', 'contact_number' => '09123456788', 'barangay' => 'Test', 'municipality' => 'Test City', 'reason' => 'Fixture']);

        $this->get(route('program-application'))->assertOk()->assertViewIs('public.application');
        $this->actingAs($director)->get(route('attendance.index'))->assertOk()->assertSee('data-application-url="/application"', false);
        $this->get(route('program-application'))->assertOk()
            ->assertSee('data-application-sheet', false)->assertSee('data-attendance-url="/attendance"', false);
        $this->getJson(route('program-application'))->assertOk()->assertJsonPath('total', 2)
            ->assertJsonFragment(['id' => $unassigned->id]);
        $this->get(route('program-application', ['public' => 1]))->assertOk()->assertViewIs('public.application');

        $this->actingAs($worker)->getJson(route('program-application', ['q' => 'Sample Applicant']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $assigned->id)
            ->assertJsonPath('rows.0.name', 'Sample Applicant')->assertJsonPath('rows.0.submittedOn', $assigned->created_at->format('M j, Y'));
        $this->getJson(route('program-application'))->assertOk()->assertJsonPath('total', 1)
            ->assertJsonMissing(['id' => $unassigned->id]);

        $this->getJson(route('applications.show', $assigned))->assertOk()
            ->assertJsonPath('sections.Parent or guardian.Name', 'Fixture Guardian')
            ->assertJsonPath('sections.Application.Reason for applying', 'Fixture');
        $this->getJson(route('applications.show', $unassigned))->assertForbidden();
    }

    public function test_unlinked_submission_appears_in_director_sheet_and_inbox(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $application = PpiHouseholdApplication::factory()->create(['beneficiary_application_id' => null]);
        $notification = PpiDirectorNotification::create([
            'ppi_household_application_id' => $application->id,
            'recipient_id' => $director->id,
            'kind' => PpiDirectorNotification::NEW_APPLICATION,
        ]);

        $sheet = $this->actingAs($director)->getJson(route('program-application', ['q' => $application->reference]))
            ->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.applicationReference', $application->reference)
            ->assertJsonPath('rows.0.submittedOn', ($application->submitted_at ?? $application->created_at)->format('M j, Y'));
        $details = $sheet->json('rows.0.detailsUrl');
        $this->getJson($details)->assertOk()->assertJsonPath('sections.Application', fn (array $fields): bool => $fields['Reference No.'] === $application->reference);

        $this->getJson(route('account.notifications.count'))->assertOk()->assertJsonPath('unread_count', 1);
        $inbox = $this->getJson(route('account.notifications.index'))->assertOk()
            ->assertJsonPath('items.0.id', 'ppi-'.$notification->id)
            ->assertJsonPath('items.0.title', 'New beneficiary application')
            ->assertJsonPath('items.0.url', route('program-application', ['open' => $application->reference], absolute: false));
        $this->postJson($inbox->json('items.0.read_url'))->assertOk()->assertJsonPath('unread_count', 0);

        $this->actingAs($worker)->getJson(route('program-application'))->assertOk()->assertJsonPath('total', 0);
        $this->getJson($details)->assertForbidden();
        $this->postJson($inbox->json('items.0.read_url'))->assertNotFound();
    }

    public function test_task_filters_preserve_application_scope_and_round_links(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $other = User::factory()->create();
        $first = PpiHouseholdApplication::factory()->create(['ppi_score' => 18]);
        $second = PpiHouseholdApplication::factory()->create(['ppi_score' => 20]);
        $this->actingAs($director)->post(route('intake-rounds.store'), ['name' => 'Task list intake', 'allocation' => 2])->assertSessionHasNoErrors();
        $round = DB::table('ppi_intake_rounds')->value('id');
        $this->post(route('intake-rounds.shortlist'), ['round_id' => $round, 'selected' => [$first->id, $second->id]])->assertSessionHasNoErrors();
        $this->post(route('ppi-applications.assign', $first), ['caseworker_id' => $worker->id])->assertRedirect();
        $this->post(route('ppi-applications.assign', $second), ['caseworker_id' => $other->id])->assertRedirect();

        $this->get(route('ppi-applications.index', ['stage' => '1', 'round' => $round]))->assertOk()
            ->assertSee('Assignment & assessment')->assertSee('Awaiting assessment')
            ->assertSee($first->reference)->assertSee($second->reference)
            ->assertSee(route('intake-rounds.index', ['round' => $round]).'#round-'.$round);
        $this->get(route('ppi-applications.index', ['stage' => '0', 'round' => $round]))->assertOk()
            ->assertDontSee($first->reference)->assertDontSee($second->reference);
        $this->actingAs($worker)->get(route('applications.assigned', ['stage' => '1', 'round' => $round]))->assertOk()
            ->assertSee($first->reference)->assertDontSee($second->reference)->assertSee('Complete assessment')
            ->assertDontSee(route('intake-rounds.index', ['round' => $round]).'#round-'.$round);
    }

    public function test_staging_hostname_fallback_keeps_ppi_intake_staff_only(): void
    {
        config([
            'ppi.intake.enabled' => true,
            'ppi.intake.render_service' => 'unexpected-service-name',
            'ppi.intake.render_hostname' => ' RLC-STAGING-I6SC.ONRENDER.COM ',
            'ppi.intake.staging_recipients' => ['approved@example.test'],
            'ppi.intake.privacy_contact' => 'Synthetic contact',
            'ppi.intake.privacy_acknowledgment' => 'Synthetic acknowledgment',
            'ppi.intake.retention_notice' => 'Synthetic retention notice',
            'mail.mailers.brevo.key' => 'synthetic-key',
            'mail.from.address' => 'sender@example.test',
        ]);
        PpiTestScorecard::create((string) config('ppi.scorecard.version'));

        $this->assertTrue(PpiScorecardResolver::staging());
        $this->get(route('program-application', ['public' => 1]))->assertOk()
            ->assertSee('Live testing requires an approved staging staff account.')
            ->assertSee('Sample preview');
        $this->postJson(route('ppi-applications.store'))->assertForbidden();

        $this->actingAs(User::factory()->create())->get(route('program-application', ['public' => 1]))->assertOk()
            ->assertSee('Staging applications are open')
            ->assertDontSee('Sample preview');

        config([
            'ppi.intake.render_service' => null,
            'ppi.intake.render_hostname' => 'rlc-management-system.onrender.com',
        ]);

        $this->assertFalse(PpiScorecardResolver::staging());
        $this->get(route('program-application', ['public' => 1]))->assertOk()->assertSee('Sample preview');
        $this->postJson(route('ppi-applications.store'))->assertForbidden();
    }

    public function test_staging_intake_needs_an_allowlist_unless_any_email_is_enabled(): void
    {
        config([
            'ppi.intake.enabled' => true,
            'ppi.intake.render_service' => 'rlc-staging',
            'ppi.intake.staging_recipients' => [],
            'ppi.intake.privacy_contact' => 'Synthetic contact',
            'ppi.intake.privacy_acknowledgment' => 'Synthetic acknowledgment',
            'ppi.intake.retention_notice' => 'Synthetic retention notice',
            'mail.mailers.brevo.key' => 'synthetic-key',
            'mail.from.address' => 'sender@example.test',
        ]);
        $resolver = new PpiScorecardResolver;

        $this->assertFalse($resolver->intakeConfigured());
        config(['ppi.intake.staging_allow_any_email' => true]);
        $this->assertTrue($resolver->intakeConfigured());
    }

    public function test_staff_workspace_counts_filtered_records_before_pagination(): void
    {
        URL::forceRootUrl('http://rlcp-staff.test');
        Vite::useHotFile($this->app->storagePath('framework/testing/unused-applications.hot'));
        $director = User::factory()->create(['role' => 'project_director']);
        User::factory()->create(['name' => 'Fixture Caseworker']);
        $scorecard = PpiTestScorecard::create();
        $matching = PpiHouseholdApplication::factory()->count(26)->create([
            'ppi_scorecard_id' => $scorecard->id,
            'child_first_name' => 'Sample',
            'child_last_name' => 'Household',
            'barangay' => 'Test Barangay',
            'ppi_score' => 28,
        ]);
        $excluded = PpiHouseholdApplication::factory()->create([
            'ppi_scorecard_id' => $scorecard->id,
            'child_first_name' => 'Sample',
            'child_last_name' => 'Household',
            'barangay' => 'Test Barangay',
            'ppi_score' => 29,
        ]);

        $this->actingAs($director);
        $handoff = $this->post(route('ppi-applications.assessment.store', $matching->first()))->assertRedirect();
        $case = $matching->first()->fresh()->beneficiaryApplication;
        $case->update(['status' => 'approved']);

        $filters = ['q' => 'sample household', 'barangay' => 'Test Barangay', 'score' => 'at-most-28', 'to' => now('Asia/Manila')->toDateString()];
        $response = $this->get(route('ppi-applications.index', $filters))
            ->assertOk()->assertSee('Applications (26)')->assertSee('Application Status Breakdown')
            ->assertDontSee($excluded->reference);
        $this->assertSame(['approved' => 1, 'submitted' => 25], $response->viewData('statusCounts'));
        $this->assertCount(25, $response->viewData('applications'));
        $this->get(route('ppi-applications.index', $filters + ['page' => 2]))->assertOk()->assertSee('Applications (26)');
        $this->get(route('ppi-applications.index', $filters + ['status' => 'approved']))
            ->assertOk()->assertSee($matching->first()->reference)->assertSee('Applications (1)');
        $this->get($handoff->headers->get('Location'))->assertOk()->assertSee('Approved for enrollment');

        $fixtures = getenv('STAFF_UI_FIXTURES');
        if (is_string($fixtures) && $fixtures !== '') {
            TestIsolation::assertTemporaryPaths([$fixtures], sys_get_temp_dir());
            file_put_contents($fixtures.'/current-ppi-workspace.html', $response->getContent());
        }
    }

    public function test_only_the_director_can_handoff_a_passing_application_once(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $caseworker = User::factory()->create();
        $passing = PpiHouseholdApplication::factory()->create(['ppi_score' => 28, 'status' => 'submitted']);
        $screenedOut = PpiHouseholdApplication::factory()->create(['ppi_score' => 29, 'status' => 'did_not_pass_screening']);

        $this->actingAs($caseworker)->post('/ppi-applications/'.$passing->id.'/assessment')->assertForbidden();
        $this->actingAs($director)->post('/ppi-applications/'.$screenedOut->id.'/assessment')->assertConflict();
        $this->get(route('ppi-applications.index'))->assertOk()->assertSee($passing->reference)->assertDontSee($screenedOut->reference);
        foreach (['all', 'shortlist'] as $queue) {
            $this->get(route('ppi-applications.index', ['queue' => $queue]))->assertOk()
                ->assertSee($passing->reference)->assertDontSee($screenedOut->reference);
        }
        $this->get(route('ppi-applications.index', ['screening' => 'not-passed']))->assertOk()
            ->assertSee($screenedOut->reference)->assertDontSee($passing->reference);

        $destination = $this->post('/ppi-applications/'.$passing->id.'/assessment')->assertRedirect()->headers->get('Location');
        $this->post('/ppi-applications/'.$passing->id.'/assessment')->assertRedirect($destination);
        $this->get($destination)->assertOk()->assertSee($passing->reference);
        $this->assertDatabaseCount('beneficiary_applications', 1);
        $this->assertDatabaseHas('beneficiary_applications', ['status' => 'under_review', 'guardian_name' => $passing->guardian_name]);
        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_guests_caseworkers_and_unverified_directors_are_blocked(): void
    {
        $application = PpiHouseholdApplication::factory()->create();
        $caseworker = User::factory()->create();
        $unverifiedDirector = User::factory()->unverified()->create(['role' => 'project_director']);

        $this->getJson(route('ppi-applications.index'))->assertUnauthorized();
        $this->getJson(route('ppi-applications.show', $application))->assertUnauthorized();

        $this->actingAs($caseworker)->getJson(route('ppi-applications.index'))->assertForbidden();
        $this->getJson(route('ppi-applications.show', $application))->assertForbidden();
        $this->patchJson(route('ppi-applications.status.update', $application), [
            'status' => 'under_review',
        ])->assertForbidden();

        $this->actingAs($unverifiedDirector)->getJson(route('ppi-applications.index'))->assertForbidden();

        $this->assertSame(PpiApplicationStatus::Submitted, $application->fresh()->status);
    }

    public function test_director_lists_applications_with_the_lowest_score_first(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $lowest = PpiHouseholdApplication::factory()->create(['ppi_score' => 10]);
        $middle = PpiHouseholdApplication::factory()->create(['ppi_score' => 30]);
        $highest = PpiHouseholdApplication::factory()->create(['ppi_score' => 40]);
        $unscored = PpiHouseholdApplication::factory()->unscored()->create();

        $this->actingAs($director)
            ->getJson(route('ppi-applications.index'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $lowest->id)
            ->assertJsonPath('data.1.id', $middle->id)
            ->assertJsonPath('data.2.id', $highest->id)
            ->assertJsonPath('data.3.id', $unscored->id)
            ->assertJsonPath('data.0.household_members_count', 0)
            ->assertJsonPath('meta.total', 4)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_director_can_view_the_answers_and_household_members_of_an_application(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $scorecard = PpiTestScorecard::create();
        $application = PpiHouseholdApplication::factory()->create([
            'ppi_scorecard_id' => $scorecard->id,
            'ppi_score' => 55,
        ]);

        $application->members()->create([
            'name' => 'Fictional Household Member',
            'relationship' => 'Mother',
            'monthly_income' => 5000,
            'position' => 1,
        ]);

        foreach ($scorecard->questions as $question) {
            $option = $question->options->firstWhere('code', 'A');

            $application->answers()->create([
                'ppi_question_id' => $question->id,
                'ppi_answer_option_id' => $option->id,
                'points_awarded' => $option->points,
            ]);
        }

        $this->actingAs($director)
            ->getJson(route('ppi-applications.show', $application))
            ->assertOk()
            ->assertJsonPath('data.reference', $application->reference)
            ->assertJsonPath('data.ppi_score', 55)
            ->assertJsonPath('data.scorecard.version', 'test-1')
            ->assertJsonPath('data.guardian.name', $application->guardian_name)
            ->assertJsonPath('data.household_members.0.name', 'Fictional Household Member')
            ->assertJsonPath('data.answers.0.question_code', 'Q1')
            ->assertJsonPath('data.answers.0.points', 1)
            ->assertJsonPath('data.answers.9.question_code', 'Q10')
            ->assertJsonPath('data.answers.9.points', 10)
            ->assertJsonPath('data.status_history', [])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_director_moves_an_application_through_tracked_statuses(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $application = PpiHouseholdApplication::factory()->create([
            'status' => PpiApplicationStatus::Submitted,
        ]);

        $this->actingAs($director)
            ->patchJson(route('ppi-applications.status.update', $application), [
                'status' => 'under_review',
                'note' => 'Synthetic review note',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'under_review');

        $application->refresh();
        $this->assertSame(PpiApplicationStatus::UnderReview, $application->status);
        $this->assertSame($director->id, $application->reviewed_by);
        $this->assertNotNull($application->reviewed_at);
        $this->assertDatabaseHas('ppi_application_status_events', [
            'ppi_household_application_id' => $application->id,
            'from_status' => 'submitted',
            'to_status' => 'under_review',
            'actor_id' => $director->id,
            'note' => 'Synthetic review note',
        ]);

        $this->patchJson(route('ppi-applications.status.update', $application), [
            'status' => 'assessment_complete',
        ])->assertOk()->assertJsonPath('data.status', 'assessment_complete');

        $this->patchJson(route('ppi-applications.status.update', $application), [
            'status' => 'closed',
        ])->assertOk()->assertJsonPath('data.status', 'closed');

        $this->patchJson(route('ppi-applications.status.update', $application), [
            'status' => 'under_review',
        ])->assertStatus(409);

        $this->assertSame(3, $application->statusEvents()->count());

        $this->getJson(route('ppi-applications.show', $application))
            ->assertOk()
            ->assertJsonPath('data.status_history.0.to_status', 'closed')
            ->assertJsonPath('data.status_history.1.to_status', 'assessment_complete')
            ->assertJsonPath('data.status_history.2.to_status', 'under_review')
            ->assertJsonPath('data.status_history.2.actor', $director->name)
            ->assertJsonPath('data.status_history.2.note', 'Synthetic review note');
    }

    public function test_status_cannot_skip_directly_to_assessment_complete(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $application = PpiHouseholdApplication::factory()->create([
            'status' => PpiApplicationStatus::Submitted,
        ]);

        $this->actingAs($director)
            ->patchJson(route('ppi-applications.status.update', $application), [
                'status' => 'assessment_complete',
            ])
            ->assertStatus(409);

        $this->assertSame(PpiApplicationStatus::Submitted, $application->fresh()->status);
        $this->assertDatabaseCount('ppi_application_status_events', 0);
    }

    public function test_non_numeric_application_identifiers_are_not_bound(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);

        $this->actingAs($director)
            ->getJson('/ppi-applications/not-a-number')
            ->assertNotFound();
    }
}
