<?php

namespace Tests\Feature;

use App\Models\AccountNotification;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\User;
use App\Services\PpiApplicationReferenceGenerator;
use App\Services\StaffNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\PpiTestScorecard;
use Tests\TestCase;

class ApplicationApprovalFlowTest extends TestCase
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
            'ppi_scorecard_id' => PpiTestScorecard::create()->id, 'reference' => 'PH0437-0300',
        ]);
    }

    public function test_references_count_up_and_skip_numbers_used_as_beneficiary_ids(): void
    {
        $this->beneficiary('0301');
        $this->beneficiary('0302')->delete();
        $references = app(PpiApplicationReferenceGenerator::class);

        $this->assertSame(['PH0437-0300', 'PH0437-0303', 'PH0437-0304'], [$references->generate(), $references->generate(), $references->generate()]);

        DB::table('application_reference_counters')->update(['next_number' => 10000]);
        $this->expectException(\RuntimeException::class);
        $references->generate();
    }

    public function test_migration_numbers_old_applications_by_submission_date_and_keeps_the_old_reference(): void
    {
        $migration = require database_path('migrations/2026_12_23_090000_number_ppi_application_references.php');
        $migration->down();
        $later = $this->household;
        $earlier = PpiHouseholdApplication::factory()->create(['ppi_scorecard_id' => $later->ppi_scorecard_id]);
        DB::table('ppi_household_applications')->where('id', $later->id)->update(['reference' => 'PPI-2026-LATER', 'submitted_at' => now()]);
        DB::table('ppi_household_applications')->where('id', $earlier->id)->update(['reference' => 'PPI-2026-EARLY', 'submitted_at' => now()->subDay()]);
        $this->beneficiary('0300');

        $migration->up();

        $this->assertSame(['PH0437-0301', 'PPI-2026-EARLY'], [$earlier->fresh()->reference, $earlier->fresh()->legacy_reference]);
        $this->assertSame('PH0437-0302', $later->fresh()->reference);
        $this->assertSame('PH0437-0303', app(PpiApplicationReferenceGenerator::class)->generate());
        $this->actingAs($this->director)->getJson(route('program-application', ['q' => 'PPI-2026-EARLY']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.applicationReference', 'PH0437-0301');
    }

    public function test_caseworker_sends_for_approval_and_director_approval_creates_the_beneficiary(): void
    {
        $case = $this->assignedCase();
        $this->assertSame('for_assessment', $case->status);

        $this->change($this->worker, $case, 'for_approval')->assertOk()->assertJsonPath('stage', 'for_approval');
        $this->assertDatabaseHas('account_notifications', ['recipient_id' => $this->director->id, 'kind' => AccountNotification::APPLICATION_REVIEW]);
        $this->actingAs($this->worker)->getJson(route('program-application'))->assertJsonPath('rows.0.status.label', 'For approval')
            ->assertJsonPath('rows.0.status.options', []);
        $this->change($this->worker, $case, 'in_review')->assertConflict();

        $this->actingAs($this->director)->getJson(route('program-application'))
            ->assertJsonPath('rows.0.status.options.0.action', 'Approve')->assertJsonCount(2, 'rows.0.status.warnings');
        $this->change($this->director, $case, 'approved')->assertOk();
        $this->change($this->director, $case, 'approved')->assertConflict();

        $beneficiary = Beneficiary::query()->sole();
        $this->assertSame('0300', $beneficiary->beneficiary_id);
        $this->assertSame($this->worker->id, $beneficiary->caseworker_id);
        $this->assertSame('enrolled', $case->fresh()->status);
        $this->assertDatabaseHas('beneficiary_application_audits', ['beneficiary_application_id' => $case->id, 'actor_id' => $this->director->id, 'event' => 'director_approved']);
        $this->actingAs($this->worker)->getJson(route('account.notifications.index'))->assertJsonFragment(['title' => 'Application approved']);
        $this->getJson(route('program-application'))->assertJsonPath('rows.0.status.label', 'Approved');
    }

    public function test_director_can_return_or_decline_and_the_caseworker_is_told(): void
    {
        $case = $this->assignedCase();
        $this->change($this->worker, $case, 'for_approval')->assertOk();
        $this->change($this->director, $case, 'needs_information', 'Birth certificate')->assertOk();
        $this->assertSame(['needs_information', 'Birth certificate'], [$case->fresh()->status, $case->fresh()->information_needed]);
        $this->actingAs($this->worker)->getJson(route('account.notifications.index'))->assertJsonFragment(['title' => 'Application returned']);

        $this->change($this->worker, $case, 'for_approval')->assertOk();
        $this->change($this->director, $case, 'declined')->assertOk();
        $this->assertSame('declined', $case->fresh()->status);
        $this->assertSame(0, Beneficiary::query()->count());
        $this->actingAs($this->worker)->getJson(route('account.notifications.index'))->assertJsonFragment(['title' => 'Application declined']);
    }

    public function test_only_the_assigned_caseworker_moves_a_case_and_only_a_director_decides(): void
    {
        $case = $this->assignedCase();
        $this->change(User::factory()->create(), $case, 'for_approval')->assertForbidden();
        $this->change($this->worker, $case, 'approved')->assertConflict();
        $this->change($this->director, $case, 'approved')->assertConflict();
        $this->change($this->worker, $case, 'enrolled')->assertUnprocessable();
        $this->assertSame('for_assessment', $case->fresh()->status);
    }

    public function test_approval_stops_when_the_beneficiary_id_was_taken_in_the_meantime(): void
    {
        $case = $this->assignedCase();
        $this->change($this->worker, $case, 'for_approval')->assertOk();
        $this->beneficiary('0300');
        $this->change($this->director, $case, 'approved')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('for_decision', $case->fresh()->status);
    }

    public function test_attendance_and_activities_share_a_switcher_for_both_roles(): void
    {
        $this->assertSame(['Attendance', 'Activities', 'Assistance'], array_column(StaffNavigation::activityTabs(), 'label'));
        foreach ([$this->director, $this->worker] as $user) {
            foreach (StaffNavigation::activityTabs() as $tab) {
                $this->actingAs($user)->get($tab['url'])->assertOk()
                    ->assertSee('data-workspace-tabs="'.e(json_encode(StaffNavigation::activityTabs(), JSON_UNESCAPED_SLASHES)).'"', false);
            }
        }
    }

    public function test_each_role_gets_its_own_three_views(): void
    {
        $this->assertSame(['Applications', 'Beneficiary Registry', 'Caseworker Assignments'], array_column(StaffNavigation::workspaceTabs($this->director), 'label'));
        $this->assertSame(['My Caseload', 'Assigned Applications', 'Beneficiary Records'], array_column(StaffNavigation::workspaceTabs($this->worker), 'label'));
        $this->actingAs($this->director)->get(route('beneficiaries.index', ['tab' => 'caseloads']))->assertOk()
            ->assertSeeInOrder(['data-caseload-tab', 'aria-current="page"', 'Caseworker Assignments'], false);
        foreach (['my-caseload.folders', 'my-caseload.index', 'beneficiaries.index'] as $route) {
            $this->actingAs($this->worker)->get(route($route))->assertOk()->assertSee('Assigned Applications')
                ->assertSee('Beneficiary Records')->assertDontSee('Caseworker Assignments')->assertDontSee('Add Beneficiary');
        }
    }

    private function assignedCase(): BeneficiaryApplication
    {
        $this->actingAs($this->director)->post(route('ppi-applications.assign', $this->household), ['caseworker_id' => $this->worker->id])->assertSessionHasNoErrors();

        return $this->household->fresh()->beneficiaryApplication;
    }

    private function change(User $user, BeneficiaryApplication $case, string $status, ?string $note = null): TestResponse
    {
        return $this->actingAs($user)->patchJson(route('applications.status', $case), ['status' => $status, 'note' => $note]);
    }

    private function beneficiary(string $id): Beneficiary
    {
        $beneficiary = new Beneficiary(['beneficiary_id' => $id, 'full_name' => 'Sample '.$id, 'status' => 'active', 'registered_at' => today()]);
        $beneficiary->save();

        return $beneficiary;
    }
}
