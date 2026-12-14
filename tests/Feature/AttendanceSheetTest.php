<?php

namespace Tests\Feature;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_closing_snapshots_absences_and_preserves_check_ins_and_corrections(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director);
        $activity = $this->activity($director);
        $checkedIn = $this->person('Present person', 'ATT-01', $director);
        $missing = $this->person('Missing person', 'ATT-02', $director);
        $inactive = $this->person('Inactive person', 'ATT-03', $director, 'inactive');
        $missing->forceFill(['nfc_uid' => '0012345678'])->save();

        $sheet = route('attendance.sheet', $activity);
        $close = route('attendance.close', $activity);
        $manual = route('activities.attendance.store', $activity);

        $this->get(route('attendance.index'))->assertOk()->assertSee('Activity folders')->assertSee($sheet);
        $this->postJson($manual, ['beneficiary_id' => $checkedIn->beneficiary_id])->assertCreated();
        $this->get($sheet)->assertOk()->assertSee('1 present')->assertSee('1 not checked in')
            ->assertDontSee($inactive->full_name);

        $this->post($close)->assertRedirect($sheet);
        $this->get($sheet)->assertOk()->assertSee('1 present')->assertSee('1 absent')
            ->assertDontSee('Open check-in workspace');
        $this->postJson($manual, ['beneficiary_id' => $missing->beneficiary_id])
            ->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');
        $this->postJson(route('activities.attendance.nfc', $activity), ['nfc_uid' => '0012345678'])
            ->assertUnprocessable()->assertJsonValidationErrors('nfc_uid');

        $change = route('attendance.sheet.update', [$activity, $missing->id]);
        $this->from($sheet)->patch($change, ['status' => 'late'])->assertSessionHasErrors('status');
        $this->from($sheet)->patch($change, ['status' => 'present'])->assertRedirect($sheet);
        $this->post($close)->assertRedirect($sheet);
        $this->assertDatabaseHas('activity_attendance_sheet_entries', [
            'program_activity_id' => $activity->id,
            'beneficiary_id' => $missing->id,
            'status' => 'present',
            'corrected_by' => $director->id,
        ]);
        $this->assertNotNull(DB::table('activity_attendance_sheet_entries')->where('beneficiary_id', $missing->id)->value('corrected_at'));
        $this->assertSame(1, ActivityAttendance::query()->count());

        $missing->update(['status' => 'inactive']);
        $this->person('New person', 'ATT-04', $director);
        $this->get($sheet)->assertOk()->assertSee('2 present')->assertSee('0 absent')->assertSee('Missing person')->assertDontSee('New person');
        $this->get($sheet.'?search=ATT-02')->assertOk()->assertSee('Missing person')->assertDontSee('Present person');
    }

    public function test_caseworkers_can_correct_only_their_visible_rows_and_cannot_close_attendance(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $activity = $this->activity($director);
        $assigned = $this->person('Assigned beneficiary', 'ATT-01', $worker);
        $unassigned = $this->person('Outside caseload', 'ATT-02', $director);
        $sheet = route('attendance.sheet', $activity);
        $close = route('attendance.close', $activity);
        $ownRow = route('attendance.sheet.update', [$activity, $assigned->id]);

        $this->actingAs($worker)->post($close)->assertForbidden();
        $this->patch($ownRow, ['status' => 'present'])->assertConflict();
        $this->actingAs($director)->post($close)->assertRedirect($sheet);

        $this->actingAs($worker)->get($sheet)->assertOk()->assertSee('1 absent')->assertSee($assigned->full_name)
            ->assertDontSee($unassigned->full_name);
        $this->patch(route('attendance.sheet.update', [$activity, $unassigned->id]), ['status' => 'present'])->assertNotFound();
        $this->from($sheet)->patch($ownRow, ['status' => 'present'])->assertRedirect($sheet);
        $this->get($sheet)->assertOk()->assertSee('1 present')->assertSee('0 absent');
    }

    public function test_monthly_grid_shows_separate_same_day_activities_and_respects_roster_visibility(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $open = $this->activity($director);
        $closed = $this->activity($director);
        $closed->update(['title' => 'Afternoon activity']);
        $nextMonth = $this->activity($director);
        $nextMonth->update(['title' => 'Next month activity', 'activity_date' => '2026-11-01']);
        $assigned = $this->person('Visible grid beneficiary', 'GRID-01', $worker);
        $outside = $this->person('Outside grid beneficiary', 'GRID-02', $director);
        $this->actingAs($director)->post(route('attendance.close', $closed))->assertRedirect();
        $this->postJson(route('activities.attendance.store', $open), [
            'beneficiary_id' => $assigned->beneficiary_id,
        ])->assertCreated();

        $response = $this->actingAs($worker)->getJson(route('attendance.index', [
            'month' => '2026-10',
            'activity_id' => $open->id,
        ]))->assertOk();
        $matrix = $response->json('matrix_html');
        $this->assertStringContainsString('Afternoon activity', $matrix);
        $this->assertStringContainsString($open->title, $matrix);
        $this->assertStringContainsString($assigned->full_name, $matrix);
        $this->assertStringContainsString('data-status="present"', $matrix);
        $this->assertStringContainsString('data-status="absent"', $matrix);
        $this->assertStringNotContainsString($outside->full_name, $matrix);
        $this->assertStringNotContainsString($nextMonth->title, $matrix);
    }

    public function test_only_a_director_can_pause_and_resume_check_in_before_finalizing(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $activity = $this->activity($director);
        $person = $this->person('Scan session beneficiary', 'ATT-01', $worker);
        $person->forceFill(['nfc_uid' => '0012345678'])->save();
        $toggle = route('attendance.scanning.update', $activity);
        $workspace = route('attendance.index', ['activity_id' => $activity->id]);
        $manual = route('activities.attendance.store', $activity);
        $nfc = route('activities.attendance.nfc', $activity);

        $this->actingAs($worker)->get($workspace)->assertOk()->assertDontSee('Close scanning');
        $this->patch($toggle, ['open' => false])->assertForbidden();
        $this->actingAs($director)->get($workspace)->assertOk()->assertSee('Close scanning');
        $this->from($workspace)->patch($toggle, ['open' => false])->assertRedirect($workspace);
        $this->get($workspace)->assertOk()->assertSee('Open scanning')->assertSee('Pending');

        $this->actingAs($worker)->postJson($manual, ['beneficiary_id' => $person->beneficiary_id])
            ->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id');
        $this->postJson($nfc, ['nfc_uid' => '0012345678'])
            ->assertUnprocessable()->assertJsonValidationErrors('nfc_uid');
        $this->assertDatabaseCount('activity_attendance_sheet_entries', 0);

        $this->actingAs($director)->from($workspace)->patch($toggle, ['open' => true])->assertRedirect($workspace);
        $this->actingAs($worker)->postJson($manual, ['beneficiary_id' => $person->beneficiary_id])->assertCreated();
        $this->actingAs($director)->post(route('attendance.close', $activity))->assertRedirect();
        $this->patch($toggle, ['open' => true])->assertConflict();
    }

    private function activity(User $creator): ProgramActivity
    {
        $activity = new ProgramActivity([
            'title' => 'Attendance Sheet Activity', 'activity_date' => '2026-10-05',
            'development_area' => 'physical', 'location' => 'Test venue', 'start_time' => '08:30',
        ]);
        $activity->created_by = $creator->id;
        $activity->save();

        return $activity;
    }

    private function person(string $name, string $id, User $owner, string $status = 'active'): Beneficiary
    {
        $person = Beneficiary::create([
            'beneficiary_id' => $id, 'full_name' => $name, 'registered_at' => '2026-01-01',
            'status' => $status,
        ]);
        $person->forceFill(['caseworker_id' => $owner->id])->save();

        return $person;
    }
}
