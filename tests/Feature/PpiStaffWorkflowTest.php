<?php

namespace Tests\Feature;

use App\Models\PpiHouseholdApplication;
use App\Models\User;
use App\Services\PpiApplicationStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PpiTestScorecard;
use Tests\TestCase;

class PpiStaffWorkflowTest extends TestCase
{
    // Magkahiwalay ang original at verified screening answers para ma-review pa rin ang initial submission bago enrollment.

    use RefreshDatabase;

    public function test_assigned_worker_can_save_draft_and_submit_verified_answers_without_changing_original_score(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $scorecard = PpiTestScorecard::create();
        $ppi = PpiHouseholdApplication::factory()->create(['ppi_scorecard_id' => $scorecard->id, 'ppi_score' => 12]);
        $ppi->forceFill(['guardian_relationship' => 'Parent', 'guardian_consented_at' => now()])->save();
        $this->actingAs($director)->post(route('intake-rounds.store'), ['name' => 'Home visits', 'allocation' => 1])->assertSessionHasNoErrors();
        $round = DB::table('ppi_intake_rounds')->value('id');
        $this->get(route('ppi-applications.index', ['queue' => 'shortlist']))->assertOk()->assertSee($ppi->reference);
        $detail = route('ppi-applications.show', $ppi);
        $assign = route('ppi-applications.assign', $ppi);
        $this->get($detail)->assertOk()->assertSee('Assign to caseworker')->assertSee($worker->name);
        $this->actingAs($worker)->post($assign, ['caseworker_id' => $worker->id])->assertForbidden();
        $filteredList = route('ppi-applications.index', ['queue' => 'shortlist', 'q' => $ppi->reference]);
        $this->actingAs($director)->get($filteredList)->assertOk()
            ->assertSee('Assign caseworker for '.$ppi->reference)
            ->assertSee('Options for '.$ppi->reference)
            ->assertSee('View application')
            ->assertSee('Move to');
        $this->from($filteredList)->post($assign, ['caseworker_id' => $worker->id, 'from_list' => '1'])
            ->assertRedirect($filteredList)->assertSessionHas('status', 'Caseworker assigned.');
        $this->get($filteredList)->assertOk()->assertSee($worker->name);
        $this->post($assign, ['caseworker_id' => $worker->id])->assertRedirect($detail);
        $case = $ppi->fresh()->beneficiaryApplication;
        $this->assertSame('under_review', $case->status);
        $this->assertSame($worker->id, $case->assigned_caseworker_id);
        $this->assertDatabaseCount('account_notifications', 1);
        $this->actingAs($worker)->getJson(route('account.notifications.index'))
            ->assertJsonFragment(['title' => 'Application assigned']);
        $this->get(route('applications.assigned'))->assertOk()->assertSee($ppi->reference);
        $this->post(route('applications.assess', $case), [
            'findings' => 'Visited family', 'recommendation' => 'Consider for orientation', 'answers' => PpiTestScorecard::answers($scorecard, 'B'),
        ])->assertConflict();
        $this->actingAs($director);
        $this->post(route('intake-rounds.shortlist'), ['selected' => [$ppi->id], 'round_id' => $round])->assertSessionHasNoErrors();
        $this->assertSame('for_assessment', $case->fresh()->status);
        $this->get(route('ppi-applications.index', ['queue' => 'unassigned']))->assertOk()->assertDontSee($ppi->reference);
        $this->actingAs($worker)->get(route('applications.assigned', ['queue' => 'scheduling']))->assertOk()->assertSee($ppi->reference);
        $this->post(route('applications.appointments.store', $case), ['request_key' => (string) Str::uuid(),
            'scheduled_at' => now('Asia/Manila')->endOfDay()->format('Y-m-d\TH:i'), 'location_or_method' => 'Home visit',
            'instructions' => 'Meet the assigned worker', 'confirmed' => '1'])->assertSessionHasNoErrors();
        $this->get(route('applications.assigned', ['queue' => 'today']))->assertOk()->assertSee($ppi->reference)->assertDontSee($ppi->contact_number);
        $this->actingAs(User::factory()->create())->get(route('applications.assigned', ['queue' => 'today']))->assertOk()->assertDontSee($ppi->reference);
        $data = ['findings' => 'Visited family', 'recommendation' => 'Consider for orientation', 'answers' => PpiTestScorecard::answers($scorecard, 'B')];
        $this->actingAs(User::factory()->create())->post(route('applications.assess', $case), $data)->assertForbidden();
        $this->actingAs($worker)->post(route('applications.assess', $case), ['draft' => 1, 'findings' => 'Started'])->assertRedirect();
        $this->assertSame('Started', $case->fresh()->assessment_findings);
        $this->assertSame('for_assessment', $case->fresh()->status);
        $this->post(route('applications.assess', $case), $data)->assertRedirect();
        $this->assertSame('for_decision', $case->fresh()->status);
        $this->assertSame(0, $case->fresh()->verified_ppi_score);
        $this->assertSame(12, $ppi->fresh()->ppi_score);
        $this->actingAs($director)->post(route('applications.ppi-decision', $case), ['decision' => 'return', 'note' => 'Clarify residency'])->assertSessionHasNoErrors();
        $this->actingAs($worker)->get(route('applications.assigned', ['queue' => 'follow-up']))->assertOk()->assertSee($ppi->reference);
        $this->post(route('applications.assess', $case), $data)->assertSessionHasNoErrors();
        $this->actingAs($director)->post(route('applications.ppi-decision', $case), ['decision' => 'orientation'])->assertSessionHasNoErrors();
        $this->post(route('applications.orientation-consent', $case), ['consent' => 'consented'])->assertSessionHasNoErrors();
        $this->post(route('intake-rounds.finalize', $round), ['selected' => [$case->id]])->assertSessionHasErrors('selected');
        $verification = route('ppi-applications.guardian-verification.store', $ppi);
        $evidence = ['status' => 'verified', 'method' => 'home_visit', 'evidence' => 'parent_birth_certificate_and_id', 'contact_confirmed' => '1'];
        $this->actingAs(User::factory()->create())->post($verification, $evidence)->assertForbidden();
        $this->actingAs($worker)->post($verification, ['method' => 'phone'] + $evidence)->assertSessionHasErrors('guardian_verification');
        $this->post($verification, $evidence)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ppi_guardian_verifications', ['ppi_household_application_id' => $ppi->id, 'verifier_id' => $worker->id, 'status' => 'verified']);
        $this->actingAs($director);
        $registry = route('beneficiaries.index', ['intake_round' => $round]);
        $this->post(route('intake-rounds.finalize', $round), ['selected' => [$case->id]])->assertRedirect($registry)->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame('enrolled', $case->status);
        $this->assertDatabaseHas('beneficiaries', ['id' => $case->beneficiary_id, 'caseworker_id' => $worker->id]);
        $this->get($registry)->assertOk()->assertSee(route('beneficiaries.show', $case->beneficiary_id));
        $this->assertDatabaseCount('beneficiaries', 1);

    }

    public function test_final_list_requires_consent_allocation_and_verified_average_before_enrollment(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director)->post(route('intake-rounds.store'), ['name' => 'June intake', 'allocation' => 2])->assertRedirect();
        $round = DB::table('ppi_intake_rounds')->value('id');
        $cases = collect([30, 26, 29, 8])->map(function (int $score) use ($director) {
            $ppi = PpiHouseholdApplication::factory()->create(['ppi_score' => 20, 'child_date_of_birth' => now()->subYears(20)]);
            $case = app(PpiApplicationStatusService::class)->beginAssessment($ppi, $director);
            $case->update(['status' => 'for_decision', 'verified_ppi_score' => $score]);

            return $case;
        });
        $shortlist = route('intake-rounds.shortlist');
        $original = $cases->map(fn ($case) => $case->ppiApplication->id);
        $this->post($shortlist, ['round_id' => $round, 'selected' => $original->all()])->assertSessionHasErrors('selected');
        $high = PpiHouseholdApplication::factory()->create(['ppi_score' => 35]);
        $this->post($shortlist, ['round_id' => $round, 'selected' => [$high->id]])->assertSessionHasErrors('selected');
        $this->post($shortlist, ['round_id' => $round, 'selected' => $original->take(3)->all()])->assertSessionHasNoErrors();
        foreach ($cases->take(3) as $case) {
            $this->post(route('applications.ppi-decision', $case), ['decision' => 'orientation'])->assertSessionHasNoErrors();
        }
        $finalize = route('intake-rounds.finalize', $round);
        $roundUrl = route('intake-rounds.index', ['round' => $round]);
        $this->get($roundUrl)->assertOk()
            ->assertSee('id="round-'.$round.'"', false)
            ->assertSee('Orientation consent pending.');
        $this->post($finalize, ['selected' => [$cases[1]->id]])->assertSessionHasErrors('selected');
        foreach ($cases->take(3) as $case) {
            $this->post(route('applications.orientation-consent', $case), ['consent' => 'consented'])->assertSessionHasNoErrors();
        }
        $this->get($roundUrl)->assertOk()
            ->assertSee('Include in final list')
            ->assertSee('Will be enrolled')
            ->assertSee('Will be closed');
        $this->post($finalize, ['selected' => $cases->take(3)->pluck('id')->all()])->assertSessionHasErrors('selected');
        $this->post($finalize, ['selected' => [$cases[0]->id, $cases[2]->id]])->assertSessionHasErrors('selected');
        $this->post($finalize, ['selected' => [$cases[0]->id, $cases[1]->id]])->assertSessionHasNoErrors();
        $this->post(route('intake-rounds.store'), ['name' => 'July intake', 'allocation' => 1])->assertRedirect();
        $this->get($roundUrl)->assertOk()->assertSee('28.00')->assertDontSee('July intake');
        $this->assertSame('enrolled', $cases[0]->fresh()->status);
        $this->assertSame('closed', $cases[2]->fresh()->status);
        $closed = $cases[2]->ppiApplication;
        $this->get(route('ppi-applications.index', ['q' => $closed->reference]))->assertOk()
            ->assertSee('Assign caseworker for '.$closed->reference)
            ->assertSee('Options for '.$closed->reference)
            ->assertDontSee('Move to');
        $this->post(route('ppi-applications.assign', $closed), ['caseworker_id' => User::factory()->create()->id])
            ->assertConflict();
        $this->assertDatabaseHas('beneficiary_applications', ['id' => $cases[0]->id, 'retention_classification' => 'approved', 'retention_due_at' => null]);
        $this->assertDatabaseHas('beneficiary_applications', ['id' => $cases[2]->id, 'retention_classification' => 'declined']);
        $this->assertNotNull($cases[2]->fresh()->retention_due_at);
        $this->assertDatabaseCount('beneficiaries', 2);
        $this->post($finalize, ['selected' => [$cases[1]->id]])->assertConflict();
        $this->assertDatabaseCount('beneficiaries', 2);
    }

    public function test_retention_requires_assigned_review_and_separate_director_authorization(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $reviewer = User::factory()->create();
        $ppi = PpiHouseholdApplication::factory()->create();
        $case = app(PpiApplicationStatusService::class)->beginAssessment($ppi, $director);
        $case->forceFill(['retention_classification' => 'declined', 'retention_due_at' => now()->subDay()])->save();

        $this->artisan('retention:flag-due')->assertSuccessful();
        $this->artisan('retention:flag-due')->assertSuccessful();
        $this->assertDatabaseCount('retention_reviews', 1);
        $review = DB::table('retention_reviews')->value('id');
        $url = route('retention.update', $review);

        $this->actingAs($reviewer)->get(route('retention.index'))->assertOk()->assertSee('No retention reviews');
        $this->post($url, ['action' => 'review'])->assertForbidden();
        $this->actingAs($director)->post($url, ['action' => 'assign', 'reviewer_id' => $reviewer->id])->assertRedirect();
        $this->post($url, ['action' => 'approve'])->assertConflict();
        $this->actingAs($reviewer)->get(route('retention.index'))->assertOk()->assertSee('Recommend disposal');
        $this->post($url, ['action' => 'review'])->assertRedirect();
        $this->actingAs($director)->post($url, ['action' => 'hold', 'reason' => 'Record dispute',
            'lawful_purpose' => 'Preserve requested review evidence', 'next_review_at' => today()->addMonth()->toDateString()])->assertRedirect();
        $this->post($url, ['action' => 'approve'])->assertConflict();
        $this->post($url, ['action' => 'release_hold'])->assertRedirect();
        $this->actingAs($reviewer)->post($url, ['action' => 'review'])->assertRedirect();
        $this->actingAs($director)->post($url, ['action' => 'approve'])->assertRedirect();

        $this->assertDatabaseHas('retention_reviews', ['id' => $review, 'status' => 'authorized', 'approver_id' => $director->id]);
        $this->assertDatabaseHas('retention_events', ['retention_review_id' => $review, 'actor_id' => $reviewer->id, 'event' => 'review']);
        $this->assertDatabaseHas('beneficiary_applications', ['id' => $case->id]);
    }
}
