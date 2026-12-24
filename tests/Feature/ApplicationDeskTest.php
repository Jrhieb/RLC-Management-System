<?php

namespace Tests\Feature;

use App\Models\AccountNotification;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\ProgramActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PpiTestScorecard;
use Tests\TestCase;

class ApplicationDeskTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $worker;

    private PpiHouseholdApplication $household;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->director = User::factory()->create(['role' => 'project_director']);
        $this->worker = User::factory()->create();
        $this->household = PpiHouseholdApplication::factory()->create([
            'ppi_scorecard_id' => PpiTestScorecard::create()->id, 'reference' => 'PH0437-0300', 'contact_number' => '+63 917 000-4567',
        ]);
    }

    public function test_director_assigns_from_the_sheet_and_undo_takes_back_the_assignment_and_notice(): void
    {
        $row = $this->actingAs($this->director)->getJson(route('program-application'))->assertOk()
            ->assertJsonPath('caseworkers.0.id', $this->worker->id)->assertJsonPath('caseworkers.0.assigned', 0)->json('rows.0');

        $undo = $this->postJson($row['assignUrl'], ['caseworker_id' => $this->worker->id])->assertOk()->json('undo');
        $case = $this->household->fresh()->beneficiaryApplication;
        $this->assertSame([$this->worker->id, 'for_assessment'], [$case->assigned_caseworker_id, $case->status]);
        $this->assertSame(1, AccountNotification::query()->where('recipient_id', $this->worker->id)->count());

        $this->postJson($undo)->assertOk();
        $case->refresh();
        $this->assertSame([null, 'under_review'], [$case->assigned_caseworker_id, $case->status]);
        $this->assertSame(0, AccountNotification::query()->where('recipient_id', $this->worker->id)->count());
        $this->assertDatabaseHas('beneficiary_application_audits', ['beneficiary_application_id' => $case->id, 'event' => 'assigned']);
        $this->assertDatabaseHas('beneficiary_application_audits', ['beneficiary_application_id' => $case->id, 'event' => 'change_undone']);
        $this->postJson($undo)->assertConflict();
    }

    public function test_caseworkers_see_no_assignment_controls(): void
    {
        $this->assign();

        $this->actingAs($this->worker)->getJson(route('program-application'))->assertOk()
            ->assertJsonPath('caseworkers', [])->assertJsonPath('rows.0.assignUrl', null);
    }

    public function test_caseworker_can_undo_sending_an_application_for_approval(): void
    {
        $case = $this->assign();
        $undo = $this->change($case, 'for_approval')->assertOk()->json('undo');
        $this->assertSame('for_decision', $case->fresh()->status);

        $this->postJson($undo)->assertOk();

        $this->assertSame('for_assessment', $case->fresh()->status);
        $this->assertDatabaseMissing('account_notifications', ['recipient_id' => $this->director->id, 'kind' => AccountNotification::APPLICATION_REVIEW]);
    }

    public function test_undo_restores_the_retention_dates_of_needs_information(): void
    {
        $case = $this->assign();
        $before = $case->fresh()->only(['status', 'retention_classification', 'retention_due_at', 'caseworker_review_status', 'information_needed']);

        $this->postJson($this->change($case, 'needs_information')->json('undo'))->assertOk();

        $this->assertEquals($before, $case->fresh()->only(array_keys($before)));
    }

    public function test_undo_is_refused_after_a_minute_after_a_newer_change_and_for_another_person(): void
    {
        $case = $this->assign();
        $undo = $this->change($case, 'for_approval')->json('undo');
        $this->travel(61)->seconds();
        $this->postJson($undo)->assertConflict();
        $this->travelBack();

        $case->refresh()->forceFill(['status' => 'for_assessment'])->save();
        $undo = $this->change($case, 'for_approval')->json('undo');
        $this->actingAs($this->director)->postJson($undo)->assertConflict();

        $case->refresh()->forceFill(['status' => 'for_assessment'])->save();
        $undo = $this->change($case, 'for_approval')->json('undo');
        $kept = session('application_undo');
        $this->actingAs($this->director)->patchJson(route('applications.status', $case), ['status' => 'needs_information'])->assertOk()->assertJsonPath('undo', null);
        $this->withSession(['application_undo' => $kept])->actingAs($this->worker)->postJson($undo)->assertConflict();
        $this->assertSame('needs_information', $case->fresh()->status);
    }

    public function test_status_counts_cover_every_application_and_filter_the_sheet(): void
    {
        $this->assign();
        PpiHouseholdApplication::factory()->count(2)->create(['ppi_scorecard_id' => $this->household->ppi_scorecard_id]);

        $all = $this->actingAs($this->director)->getJson(route('program-application'))->assertOk()->assertJsonPath('total', 3);
        $this->assertSame(['submitted' => 2, 'in_review' => 1], collect($all->json('counts'))->pluck('count', 'value')->all());
        $this->getJson(route('program-application', ['status' => 'submitted']))->assertJsonPath('total', 2)
            ->assertJsonPath('rows.0.status.stage', 'submitted')->assertJsonCount(2, 'counts');
        $this->getJson(route('program-application', ['status' => 'approved']))->assertJsonPath('total', 0);
        $this->getJson(route('program-application', ['status' => 'unknown']))->assertUnprocessable();
    }

    public function test_the_old_applications_page_opens_the_new_one(): void
    {
        $this->actingAs($this->director)->get(route('applications.index'))->assertRedirect(route('program-application'));
        $this->get(route('applications.index', ['queue' => 'assessment']))->assertRedirect(route('program-application', ['status' => 'for_approval']));
        $this->get(route('applications.index', ['queue' => 'unassigned']))->assertOk();
        $this->actingAs($this->worker)->get(route('applications.index'))->assertForbidden();
    }

    public function test_a_family_sees_only_the_status_and_dates(): void
    {
        $this->get(route('application-status.show'))->assertOk()->assertSee('Check your application');

        $this->lookUp('ph0437-0300', '4567')->assertOk()->assertSee('Submitted')->assertSee('PH0437-0300')
            ->assertDontSee($this->household->child_last_name)->assertDontSee($this->household->guardian_name)
            ->assertHeader('Cache-Control', 'no-store, private');

        $case = $this->assign();
        $this->lookUp('PH0437-0300', '4567')->assertSee('In review');
        $case->forceFill(['status' => 'declined'])->save();
        $this->lookUp('PH0437-0300', '4567')->assertSee('Review finished')->assertDontSee('Declined');
    }

    /** @return array<string, array{string, string}> */
    public static function wrongDetails(): array
    {
        return ['other digits' => ['PH0437-0300', '1111'], 'other reference' => ['PH0437-9999', '4567']];
    }

    #[DataProvider('wrongDetails')]
    public function test_wrong_details_get_one_answer_and_lock_the_reference(string $reference, string $digits): void
    {
        foreach (range(1, 5) as $try) {
            $this->lookUp($reference, $digits, '10.0.0.'.$try)->assertSessionHasErrors(['reference' => 'No application matches those details. Check both and try again.']);
        }

        $this->lookUp($reference, '4567', '10.0.1.1')->assertSessionHasErrors('reference')->assertRedirect();
        $this->assertStringContainsString('Too many tries', session('errors')->first('reference'));
        $this->travel(16)->minutes();
        $this->lookUp('PH0437-0300', '4567', '10.0.1.2')->assertOk();
    }

    public function test_past_activities_are_listed_and_completed_together_with_undo(): void
    {
        $this->travelTo('2026-12-24 10:00:00');
        $past = $this->activity('2026-11-02');
        $other = $this->activity('2026-12-20');
        $this->activity('2026-12-24');
        $this->activity('2026-12-01', ['workflow_status' => 'complete']);
        $archived = $this->activity('2026-12-02', ['archived_at' => now()]);
        $list = fn (): TestResponse => $this->getJson(route('activities.calendar.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk();

        $this->actingAs($this->worker);
        $this->assertSame([$other->id, $past->id], array_column($list()->json('overdue'), 'id'));
        $this->patchJson(route('activities.calendar.statuses'), ['ids' => [$past->id, $other->id, $archived->id], 'workflow_status' => 'complete'])
            ->assertOk()->assertJsonCount(2, 'changed');
        $list()->assertJsonPath('overdue', []);
        $this->assertSame('to_do', $archived->fresh()->workflow_status);

        $this->patchJson(route('activities.calendar.statuses'), ['ids' => [$past->id], 'workflow_status' => 'to_do'])->assertOk();
        $list()->assertJsonCount(1, 'overdue');
        $this->patchJson(route('activities.calendar.statuses'), ['ids' => [$past->id], 'workflow_status' => 'in_review'])->assertUnprocessable();
    }

    public function test_the_no_access_page_offers_a_way_back(): void
    {
        $this->actingAs($this->worker)->from(route('dashboard'))->get(route('account-requests.index'))->assertForbidden()
            ->assertSee('You can’t open this page')->assertSee(route('dashboard'))->assertSee('Go back');
    }

    public function test_add_beneficiary_opens_on_the_step_with_the_error(): void
    {
        $this->actingAs($this->director)->from(route('beneficiaries.create'))->followingRedirects()
            ->post(route('beneficiaries.store'), ['beneficiary_id' => '0400', 'full_name' => 'Sample Child', 'registered_at' => '2026-12-24', 'guardian_contact' => str_repeat('9', 31)])
            ->assertOk()->assertSee('data-form-steps', false)->assertSee('data-step-errors="[&quot;guardian_contact&quot;]"', false);
    }

    private function assign(): BeneficiaryApplication
    {
        $this->actingAs($this->director)->postJson(route('ppi-applications.assign', $this->household), ['caseworker_id' => $this->worker->id])->assertOk();

        return $this->household->fresh()->beneficiaryApplication;
    }

    private function change(BeneficiaryApplication $case, string $status): TestResponse
    {
        return $this->actingAs($this->worker)->patchJson(route('applications.status', $case), ['status' => $status]);
    }

    private function lookUp(string $reference, string $digits, string $ip = '10.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from(route('application-status.show'))
            ->post(route('application-status.check'), ['reference' => $reference, 'contact_last4' => $digits]);
    }

    /** @param array<string, mixed> $extra */
    private function activity(string $date, array $extra = []): ProgramActivity
    {
        return ProgramActivity::query()->forceCreate($extra + ['title' => 'Activity '.$date, 'activity_date' => $date, 'development_area' => 'physical', 'created_by' => $this->director->id]);
    }
}
