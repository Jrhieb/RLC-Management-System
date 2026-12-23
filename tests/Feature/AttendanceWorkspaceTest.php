<?php

namespace Tests\Feature;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Models\User;
use App\Policies\ProgramActivityPolicy;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AttendanceWorkspaceTest extends TestCase
{
    // Kailangang magkasundo ang manual at NFC entry sa activity context para sa tamang event mapunta ang attendance.

    use RefreshDatabase;

    private int $beneficiaryNumber = 0;

    protected function beforeRefreshingDatabase(): void
    {
        if (! $this->app->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.driver') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Attendance tests require the isolated SQLite :memory: test database.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_workspace_requires_an_explicit_activity_and_keeps_activity_management(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $activity = $this->activity();

        $this->get(route('attendance.index'))->assertOk()->assertSee('data-reui-wla', false)
            ->assertSee('data-attendance-url="/attendance"', false)->assertDontSee('data-reui-attendance ', false);
        $this->get(route('attendance.index', ['activity_id' => $activity->id]))
            ->assertRedirect(route('activities.show', $activity));
        $this->get(route('activities.show', $activity))
            ->assertOk()->assertViewHas('activity', fn ($selected) => $selected->is($activity))
            ->assertSee('Check-in open')->assertSee('Search by name or beneficiary ID')->assertSee('Retry phone NFC')->assertSee('data-uid-fields disabled', false)
            ->assertSee('Mute scan sounds')->assertSee('data-scan-mute', false)
            ->assertSee('name="nfc_uid" inputmode="none"', false)
            ->assertSee('data-scan-announcement role="status" aria-live="polite"', false)
            ->assertSee('data-scan-error-announcement role="alert" aria-live="assertive"', false);
        $this->get(route('activities.show', $activity))->assertOk()->assertSee('Manage Activities');
        $this->get(route('activities.index'))->assertOk();
        $this->get(route('activities.create'))->assertOk();
        $this->get(route('activities.edit', $activity))->assertOk();
        $this->getJson(route('attendance.index', ['activity_id' => 999999]))->assertUnprocessable();
    }

    public function test_activity_workflow_is_persisted_and_delete_preserves_attendance(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $activity = $this->activity();
        $protected = $this->activity();
        $this->attendance($protected, $this->beneficiary([]), 'nfc', $director);

        $this->actingAs($worker)->patchJson(route('activities.calendar.status', $activity), [
            'workflow_status' => 'in_review',
        ])->assertOk();
        $this->patchJson(route('activities.calendar.status', $activity), [
            'workflow_status' => 'unknown',
        ])->assertUnprocessable();
        $this->deleteJson(route('activities.calendar.destroy', $activity))->assertForbidden();

        $this->actingAs($director)->getJson(route('activities.calendar.index', [
            'from' => '2026-10-01', 'to' => '2026-10-31',
        ]))->assertOk()
            ->assertJsonFragment(['id' => $activity->id, 'status' => 'in_review'])
            ->assertJsonFragment(['id' => $protected->id, 'hasAttendance' => true]);
        $this->deleteJson(route('activities.calendar.destroy', $protected))->assertConflict();
        $this->deleteJson(route('activities.calendar.destroy', $activity))->assertOk();
        $this->assertModelExists($protected);
        $this->assertModelMissing($activity);
    }

    public function test_three_week_grid_filters_by_assignment_and_includes_the_end_of_the_month(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $other = User::factory()->create(['role' => 'caseworker']);
        $early = $this->activity();
        $late = $this->activity();
        $late->update(['activity_date' => '2026-10-31']);
        $girl = $this->beneficiary(['full_name' => 'Zoe Reyes', 'sex' => 'female']);
        $girl->forceFill(['caseworker_id' => $worker->id])->save();
        $this->beneficiary(['full_name' => 'Ana Reyes', 'sex' => 'female'])->forceFill(['caseworker_id' => $worker->id])->save();
        $this->beneficiary(['full_name' => 'Ben Reyes', 'sex' => 'male'])->forceFill(['caseworker_id' => $other->id])->save();
        $this->attendance($early, $girl, 'nfc', $director);

        $filters = ['format' => 'grid', 'month' => '2026-10', 'caseworker' => $worker->id, 'sort' => 'desc'];
        $this->actingAs($director)->getJson(route('attendance.index', $filters))
            ->assertOk()->assertJsonPath('columns.0.id', $early->id)->assertJsonCount(1, 'columns')
            ->assertJsonPath('hasNextWeeks', true)->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.group', 'Girls')->assertJsonPath('rows.0.name', 'Zoe Reyes')
            ->assertJsonPath('rows.0.statuses.'.$early->id, 'present');
        $this->getJson(route('attendance.index', $filters + ['week_page' => 2]))
            ->assertOk()->assertJsonPath('columns.0.id', $late->id)->assertJsonPath('hasNextWeeks', false);
        $filters['caseworker'] = $other->id;
        $this->actingAs($worker)->getJson(route('attendance.index', $filters))
            ->assertOk()->assertJsonPath('canFilterCaseworkers', false)->assertJsonCount(2, 'rows')
            ->assertJsonMissing(['name' => 'Ben Reyes']);
    }

    public function test_wla_uses_registry_permissions_and_updates_identity_without_losing_leading_zeros(): void
    {
        $worker = User::factory()->create(['role' => 'caseworker']);
        $other = User::factory()->create(['role' => 'caseworker']);
        $allowed = $this->beneficiary();
        $allowed->forceFill(['caseworker_id' => $worker->id])->save();
        $restricted = $this->beneficiary();
        $restricted->forceFill(['caseworker_id' => $other->id])->save();

        $this->get(route('wla'))->assertRedirect(route('login'));
        $this->actingAs($worker)->get(route('wla'))->assertRedirect(route('attendance.index'));
        $this->get(route('attendance.index'))->assertOk()->assertSee('data-reui-wla', false);
        $this->getJson(route('wla', ['month' => '2026-10']))->assertOk()
            ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $allowed->id);

        $identity = [
            'expected_name' => $allowed->full_name, 'expected_reference' => $allowed->beneficiary_id,
            'full_name' => 'Updated beneficiary', 'beneficiary_id' => $restricted->beneficiary_id,
        ];
        $this->patchJson(route('wla.identity', $restricted), $identity)->assertForbidden();
        $this->patchJson(route('wla.identity', $allowed), $identity)->assertUnprocessable()
            ->assertJsonValidationErrors('beneficiary_id');
        $identity['beneficiary_id'] = '00042';
        $this->patchJson(route('wla.identity', $allowed), $identity)->assertOk()->assertJsonPath('reference', '00042');
        $this->patchJson(route('wla.identity', $allowed), $identity)->assertConflict();
        $this->assertSame('Updated beneficiary', $allowed->refresh()->full_name);
        $this->assertSame('00042', $allowed->beneficiary_id);
    }

    public function test_wla_director_can_edit_archived_identity_without_restoring_the_record(): void
    {
        $this->travelTo(Carbon::parse('2026-10-06 02:00:00', 'UTC'));
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $person = $this->beneficiary();
        $person->forceFill(['caseworker_id' => $worker->id])->save();
        $this->attendance($this->activity(), $person, 'manual', $director);
        $person->delete();
        $payload = [
            'expected_name' => $person->full_name,
            'expected_reference' => $person->beneficiary_id,
            'full_name' => 'Corrected historical name',
            'beneficiary_id' => '00042',
        ];

        $this->actingAs($worker)->patchJson(route('wla.identity', $person), $payload)->assertForbidden();
        $this->actingAs($director)->getJson(route('wla', ['month' => '2026-10']))
            ->assertOk()->assertJsonPath('rows.0.canUpdate', true)->assertJsonPath('rows.0.active', false);
        $this->patchJson(route('wla.identity', $person), $payload)->assertOk()->assertJsonPath('reference', '00042');
        $this->assertSoftDeleted($person);

        $person->forceFill(['retention_disposed_at' => now()])->save();
        $this->patchJson(route('wla.identity', $person), $payload)->assertForbidden();
    }

    public function test_wla_daily_session_records_nfc_and_manual_attendance_for_today(): void
    {
        $this->travelTo(Carbon::parse('2026-10-04 17:00:00', 'UTC'));
        $director = User::factory()->create(['role' => 'project_director']);
        $otherActivity = $this->activity();
        $manual = $this->beneficiary(['beneficiary_id' => '00042']);
        $scanned = $this->beneficiary();
        $unmarked = $this->beneficiary();

        $this->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertUnauthorized();
        $this->actingAs($director)->postJson(route('wla.session'), ['date' => '2026-10-06'])
            ->assertUnprocessable()->assertJsonValidationErrors('date');

        $session = $this->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertOk()->json('id');
        $this->assertNotEquals($otherActivity->id, $session);
        $this->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertOk()->assertJsonPath('id', $session);
        $this->assertDatabaseCount('program_activities', 2);

        $this->postJson(route('activities.attendance.store', $session), ['beneficiary_id' => '00042'])->assertCreated();
        $this->postJson(route('activities.attendance.nfc', $session), [
            'nfc_uid' => $scanned->nfc_uid, 'scan_method' => 'reader',
        ])->assertCreated();
        $this->assertDatabaseHas('activity_attendances', [
            'program_activity_id' => $session, 'beneficiary_id' => $manual->id, 'source' => 'manual',
        ]);
        $this->getJson(route('wla', ['month' => '2026-10']))->assertOk()
            ->assertJsonPath('dailyPresent.5', 2)
            ->assertJsonFragment(['id' => $session, 'wla' => true]);

        $this->postJson(route('wla.finalize', $session))->assertOk();
        $this->getJson(route('wla', ['month' => '2026-10']))->assertOk()
            ->assertJsonPath('dailyAbsent.5', 1);
        $this->assertDatabaseHas('activity_attendance_sheet_entries', [
            'program_activity_id' => $session, 'beneficiary_id' => $unmarked->id, 'status' => 'absent',
        ]);
    }

    public function test_wla_can_edit_past_dates_without_an_existing_daily_session(): void
    {
        $this->travelTo(Carbon::parse('2026-10-06 02:00:00', 'UTC'));
        $director = User::factory()->create(['role' => 'project_director']);
        $first = $this->beneficiary();
        $second = $this->beneficiary();
        $activity = $this->activity();
        $this->attendance($activity, $first, 'manual', $director);
        $this->attendance($activity, $second, 'manual', $director);
        $this->actingAs($director);

        $session = $this->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertOk()->json('id');
        $url = route('wla.mark', [$session, $first->id]);
        $this->patchJson($url, ['expected' => 'pending', 'status' => 'absent'])->assertOk();
        $sheet = $this->getJson(route('wla', ['month' => '2026-10']))->assertOk()
            ->assertJsonPath('dailyPresent.5', 1)->assertJsonPath('dailyAbsent.5', 1);
        $row = collect($sheet->json('rows'))->firstWhere('id', $first->id);

        $this->patchJson($url, ['expected' => 'absent', 'status' => 'pending', 'status_version' => $row['versions'][$session]])->assertOk();
        $this->getJson(route('wla', ['month' => '2026-10']))->assertOk()
            ->assertJsonPath('dailyPresent.5', 1)->assertJsonPath('dailyAbsent.5', 0);
    }

    public function test_wla_card_lookup_and_live_check_ins_respect_beneficiary_scope(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 02:00:00', 'UTC'));
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $visible = $this->beneficiary(['beneficiary_id' => '00123']);
        $visible->forceFill(['caseworker_id' => $worker->id, 'nfc_uid' => 'AABBCCDD'])->save();
        $hidden = $this->beneficiary();
        $hidden->forceFill(['caseworker_id' => User::factory()->create(['role' => 'caseworker'])->id, 'nfc_uid' => '11223344'])->save();

        $this->getJson(route('wla.check-ins'))->assertUnauthorized();
        $this->actingAs($worker)->getJson(route('wla.check-ins'))->assertExactJson([]);
        $this->postJson(route('wla.card-lookup'), ['uid' => 'aa:bb:cc:dd'])->assertOk()->assertExactJson([
            'person' => ['id' => $visible->id, 'name' => $visible->full_name, 'reference' => '00123'],
        ]);
        $this->postJson(route('wla.card-lookup'), ['uid' => '11223344'])->assertOk()->assertExactJson(['person' => null]);
        $this->postJson(route('wla.card-lookup'), ['uid' => 'AABB'])->assertUnprocessable();
        $this->assertDatabaseCount('activity_attendances', 0);
        $this->assertDatabaseCount('program_activities', 0);

        $session = $this->actingAs($director)->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertOk()->json('id');
        $scan = ['nfc_uid' => 'AABBCCDD', 'scan_method' => 'reader'];
        $timestamp = $this->postJson(route('activities.attendance.nfc', $session), $scan)
            ->assertCreated()->assertJsonPath('beneficiary.id', $visible->id)->json('checked_in_at_iso');
        $this->travel(1)->minute();
        $this->postJson(route('activities.attendance.store', $session), ['beneficiary_id' => $hidden->beneficiary_id])->assertCreated();
        $this->postJson(route('activities.attendance.nfc', $session), $scan)
            ->assertOk()->assertJsonPath('checked_in_at_iso', $timestamp);
        $this->getJson(route('wla.check-ins'))->assertJsonCount(2)
            ->assertJsonPath('0.id', $hidden->id)->assertJsonPath('0.source', 'manual')
            ->assertJsonPath('1.id', $visible->id)->assertJsonPath('1.source', 'nfc_test');
        $this->actingAs($worker)->getJson(route('wla.check-ins'))->assertJsonCount(1)
            ->assertJsonPath('0.id', $visible->id)->assertJsonPath('0.time', $timestamp);
    }

    public function test_wla_export_uses_the_selected_roster_and_ignores_live_search(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 02:00:00', 'UTC'));
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $other = User::factory()->create(['role' => 'caseworker']);
        $person = $this->beneficiary(['beneficiary_id' => '00123', 'full_name' => '=1+2']);
        $person->forceFill(['caseworker_id' => $worker->id])->save();
        $hidden = $this->beneficiary(['full_name' => 'Other caseload person']);
        $hidden->forceFill(['caseworker_id' => $other->id])->save();
        $this->actingAs($director);

        $session = $this->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertOk()->json('id');
        $this->patchJson(route('wla.mark', [$session, $person->id]), ['expected' => 'pending', 'status' => 'present'])->assertOk();

        $filters = ['month' => '2026-10', 'caseworker' => $worker->id, 'search' => 'no match'];
        $this->get(route('wla.export', $filters + ['format' => 'preview']))->assertOk()
            ->assertHeader('X-Beneficiary-Count', '1')->assertSee('October 2026')
            ->assertSee('00123')->assertSee('✓')->assertDontSee('Other caseload person')->assertDontSee('window.print()', false);
        $csv = $this->get(route('wla.export', $filters + ['format' => 'csv']))->assertOk()
            ->assertDownload('wla-attendance-2026-10.csv')->streamedContent();
        $this->assertStringContainsString("00123,'=1+2", $csv);
        $this->assertStringContainsString('Daily present total', $csv);
        $this->assertStringNotContainsString('Other caseload person', $csv);
        $withoutHeaders = $this->get(route('wla.export', $filters + ['format' => 'csv', 'csv_headers' => '0']))
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Beneficiary ID', $withoutHeaders);
        $this->assertStringContainsString("00123,'=1+2", $withoutHeaders);
        $this->get(route('wla.export', $filters + ['format' => 'pdf']))->assertOk()->assertDownload('wla-attendance-2026-10.pdf');
        $this->get(route('wla.export', $filters + ['format' => 'print']))->assertOk()->assertSee('window.print()', false);
        $empty = ['month' => '2025-01', 'caseworker' => $worker->id];
        $this->get(route('wla.export', $empty + ['format' => 'preview']))->assertOk()
            ->assertHeader('X-Beneficiary-Count', '0')->assertSee('January 2025')->assertDontSee('00123');
        $this->get(route('wla.export', $empty + ['format' => 'print']))->assertOk()->assertSee($worker->name)->assertDontSee('00123');
        $blankCsv = $this->get(route('wla.export', $empty + ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($worker->name, $blankCsv);
        $this->assertStringNotContainsString('00123', $blankCsv);
        $this->actingAs($other)->get(route('wla.export', $filters + ['format' => 'csv']))->assertForbidden();
    }

    public function test_wla_export_applies_page_and_layout_options(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        for ($index = 0; $index < 21; $index++) {
            $this->beneficiary();
        }
        $filters = ['month' => '2026-10', 'headers' => '1', 'margins' => 'narrow', 'backgrounds' => '0'];
        $this->actingAs($director)->get(route('wla.export', $filters + ['format' => 'preview', 'pages' => '2']))
            ->assertOk()->assertHeader('X-Report-Page-Count', '2')
            ->assertSee('Page 2 of 2')->assertDontSee('Page 1 of 2')
            ->assertSee('margin: 5mm', false);
        $this->get(route('wla.export', $filters + ['format' => 'preview', 'pages' => '3']))->assertUnprocessable();
        $this->get(route('wla.export', $filters + ['format' => 'print', 'paper' => 'letter', 'color' => 'grayscale', 'scale' => '90']))
            ->assertOk()->assertSee('size: letter landscape', false)->assertSee('zoom: 90%', false)
            ->assertSee('background-color: #353535', false);

        $pdf = $this->get(route('wla.export', $filters + ['format' => 'pdf', 'per_sheet' => '2']))
            ->assertOk()->assertDownload('wla-attendance-2026-10.pdf');
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $pdf->getContent()));
    }

    public function test_wla_grid_edits_survive_finalization_and_preserve_the_check_in(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 02:00:00', 'UTC'));
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $person = $this->beneficiary();
        $person->forceFill(['caseworker_id' => $worker->id])->save();
        $this->actingAs($director);
        $session = $this->postJson(route('wla.session'), ['date' => '2026-10-05'])->assertOk()->json('id');
        $url = route('wla.mark', [$session, $person->id]);
        $this->patchJson($url, ['expected' => 'pending', 'status' => 'present'])->assertOk();
        $sheet = $this->getJson(route('wla', ['month' => '2026-10']))->assertOk()
            ->assertJsonPath('rows.0.caseworkerId', $worker->id)
            ->assertJsonPath('caseworkers.0.id', $worker->id)->assertJsonPath('dailyPresent.5', 1);
        $version = $sheet->json('rows.0.versions.'.$session);
        $this->patchJson($url, ['expected' => 'pending', 'status' => 'present'])->assertConflict();
        $this->patchJson($url, ['expected' => 'present', 'status' => 'absent', 'status_version' => $version])->assertOk();
        $this->getJson(route('wla', ['month' => '2026-10']))->assertJsonPath('dailyAbsent.5', 1);

        $stamp = $this->postJson(route('activities.attendance.store', $session), ['beneficiary_id' => $person->beneficiary_id])
            ->assertCreated()->json('checked_in_at_iso');
        $this->getJson(route('wla.check-ins'))->assertJsonPath('0.time', $stamp);
        $version = $this->getJson(route('wla', ['month' => '2026-10']))->json('rows.0.versions.'.$session);
        $this->patchJson($url, ['expected' => 'present', 'status' => 'pending', 'status_version' => $version])->assertOk();
        $this->postJson(route('wla.finalize', $session))->assertOk();
        $sheet = $this->getJson(route('wla', ['month' => '2026-10']))->assertJsonPath('rows.0.cells.5', '');
        $this->patchJson($url, ['expected' => 'pending', 'status' => 'present', 'status_version' => $sheet->json('rows.0.versions.'.$session)])->assertOk();
        $this->getJson(route('wla.check-ins'))->assertJsonPath('0.time', $stamp);
    }

    public function test_wla_scans_and_finalizes_only_eligible_absences_for_the_selected_session(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $activity = $this->activity();
        $anotherSession = $this->activity();
        $present = $this->beneficiary();
        $absent = $this->beneficiary();
        $later = $this->beneficiary(['registered_at' => '2026-10-06']);
        $inactive = $this->beneficiary(['status' => 'inactive']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $this->actingAs($worker)->postJson(route('wla.finalize', $activity))->assertForbidden();
        $this->actingAs($director);

        $scan = route('activities.attendance.nfc', $activity);
        foreach ([201, 200] as $status) {
            $this->postJson($scan, ['nfc_uid' => $present->nfc_uid, 'scan_method' => 'reader'])->assertStatus($status);
        }
        $this->assertDatabaseCount('activity_attendances', 1);
        $this->assertDatabaseCount('activity_attendance_sheet_entries', 0);
        $this->getJson(route('wla', ['month' => '2026-10']))->assertJsonPath('rows.0.cells.5', 'P');

        foreach ([1, 2] as $attempt) {
            $this->postJson(route('wla.finalize', $activity))->assertOk()->assertJsonPath('closed', true);
        }
        $this->assertDatabaseHas('activity_attendance_sheet_entries', ['program_activity_id' => $activity->id, 'beneficiary_id' => $present->id, 'status' => 'present']);
        $this->assertDatabaseHas('activity_attendance_sheet_entries', ['program_activity_id' => $activity->id, 'beneficiary_id' => $absent->id, 'status' => 'absent']);
        foreach ([$later, $inactive] as $excluded) {
            $this->assertDatabaseMissing('activity_attendance_sheet_entries', ['program_activity_id' => $activity->id, 'beneficiary_id' => $excluded->id]);
        }
        $this->assertNull($anotherSession->refresh()->attendance_closed_at);
        $this->postJson($scan, ['nfc_uid' => $absent->nfc_uid, 'scan_method' => 'reader'])->assertUnprocessable();

        $report = $this->get(route('attendance.index', [
            'report' => 'print', 'month' => '2026-10', 'activity_id' => $activity->id,
        ]))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($report->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertSame('1', $xpath->evaluate('string(//tfoot/tr[1]/td[5])'));
        $this->assertSame('1', $xpath->evaluate('string(//tfoot/tr[2]/td[5])'));
    }

    public function test_monthly_report_uses_visible_beneficiaries_and_explicit_daily_marks(): void
    {
        $worker = User::factory()->create(['role' => 'caseworker']);
        $other = User::factory()->create(['role' => 'caseworker']);
        $first = $this->activity();
        $first->forceFill(['activity_date' => '2026-02-28', 'attendance_closed_at' => now()])->save();
        $second = $this->activity();
        $second->forceFill(['activity_date' => '2026-02-28', 'attendance_closed_at' => now()])->save();

        foreach (['Attended' => ['absent', 'present'], 'Absent' => ['absent', 'absent'], 'Pending' => ['absent', 'pending']] as $name => [$firstMark, $secondMark]) {
            $person = $this->beneficiary(['full_name' => $name]);
            $person->forceFill(['caseworker_id' => $worker->id])->save();
            DB::table('activity_attendance_sheet_entries')->insert([
                ['program_activity_id' => $first->id, 'beneficiary_id' => $person->id, 'status' => $firstMark],
                ['program_activity_id' => $second->id, 'beneficiary_id' => $person->id, 'status' => $secondMark],
            ]);
        }
        $this->beneficiary(['full_name' => 'Outside assignment'])->forceFill(['caseworker_id' => $other->id])->save();

        $response = $this->actingAs($worker)->get(route('attendance.index', [
            'report' => 'print', 'month' => '2026-02', 'caseworker' => $other->id, 'roster_page' => 2,
        ]))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('February 2026')->assertDontSee('Outside assignment');

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        foreach (['Attended' => 'P', 'Absent' => 'A', 'Pending' => ''] as $name => $mark) {
            $this->assertSame($mark, $xpath->evaluate('string(//tbody/tr[td[3]="'.$name.'"]/td[31])'));
        }
        $this->assertSame('1', $xpath->evaluate('string(//tfoot/tr[1]/td[28])'));
        $this->assertSame('1', $xpath->evaluate('string(//tfoot/tr[2]/td[28])'));
    }

    public function test_monthly_pdf_download_paginates_a_full_month_roster_in_landscape(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        for ($index = 0; $index < 21; $index++) {
            $this->beneficiary();
        }
        $response = $this->actingAs($director)->get(route('attendance.index', [
            'report' => 'pdf', 'month' => '2026-10',
        ]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('monthly-attendance-2026-10.pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));
        $this->assertMatchesRegularExpression('/\/MediaBox\s*\[0(?:\.\d+)?\s+0(?:\.\d+)?\s+84\d\.\d+\s+59\d\.\d+\]/', $response->getContent());
    }

    public function test_roster_appears_from_registration_week_into_future_months_without_activities(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $this->actingAs($director);
        $person = $this->beneficiary(['registered_at' => '2027-01-07']);
        $person->forceFill(['caseworker_id' => $worker->id])->save();
        $this->beneficiary(['registered_at' => '2027-01-07'])->delete();
        $grid = ['format' => 'grid', 'month' => '2027-01'];

        $this->getJson(route('attendance.index', $grid + ['week_start' => '2027-01-01']))
            ->assertOk()->assertJsonCount(0, 'columns')->assertJsonCount(0, 'rows');
        $this->getJson(route('attendance.index', $grid + ['week_start' => '2027-01-03']))
            ->assertOk()->assertJsonCount(0, 'columns')->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.id', $person->id)->assertJsonPath('rows.0.registeredOn', '2027-01-07')
            ->assertJsonPath('rows.0.statuses', []);
        $this->getJson(route('attendance.index', $grid + ['week_start' => '2027-01-04']))->assertUnprocessable();

        $person->update(['status' => 'inactive']);
        $this->actingAs($worker)->getJson(route('attendance.index', [
            'format' => 'grid', 'month' => '2027-02', 'week_start' => '2027-02-01',
        ]))->assertOk()->assertJsonCount(0, 'columns')->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.id', $person->id)->assertJsonPath('rows.0.active', false);
        $this->get(route('attendance.index', ['month' => '2027-02']))->assertOk()
            ->assertSee('data-reui-wla', false);
    }

    public function test_activities_created_on_the_same_date_have_separate_attendance_columns(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director);
        $this->get(route('activities.show', $this->activity()))->assertOk()
            ->assertSee('data-activity-create-url', false);

        foreach (['Reading session', 'Art session'] as $title) {
            $this->postJson(route('activities.calendar.store'), [
                'title' => $title,
                'activity_date' => '2026-12-08',
                'development_area' => 'cognitive',
            ])->assertCreated();
        }

        $this->getJson(route('attendance.index', ['month' => '2026-12', 'format' => 'grid']))
            ->assertOk()->assertJsonCount(2, 'columns')
            ->assertJsonPath('columns.0.title', 'Reading session')
            ->assertJsonPath('columns.1.title', 'Art session')
            ->assertJsonPath('columns.0.date', '2026-12-08')
            ->assertJsonPath('columns.1.date', '2026-12-08');
    }

    public function test_calendar_preserves_attendance_when_edits_are_rejected_and_directors_archive_an_occurrence(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create(['role' => 'caseworker']);
        $payload = [
            'title' => 'Weekly reading', 'activity_date' => '2026-10-05', 'start_time' => '09:00',
            'end_time' => '10:00', 'development_area' => 'cognitive', 'location' => 'Library',
        ];
        $this->actingAs($director)->postJson(route('activities.calendar.store'), $payload + [
            'frequency' => 'weekly', 'occurrences' => 3,
        ])->assertCreated();
        $series = ProgramActivity::query()->orderBy('activity_date')->get();
        $this->assertCount(3, $series);
        $this->assertSame('2026-10-19', $series->last()->activity_date->toDateString());
        $range = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $this->getJson(route('activities.calendar.index', $range))->assertOk()
            ->assertJsonCount(3, 'activities')->assertJsonPath('activities.0.location', 'Library')
            ->assertJsonPath('activities.0.endTime', '10:00');

        $second = $series[1];
        $this->attendance($second, $this->beneficiary(), 'manual', $director);
        $this->patchJson(route('activities.calendar.update', $series->first()), array_replace($payload, [
            'activity_date' => '2026-10-06', 'scope' => 'future',
        ]))->assertUnprocessable();
        $this->assertSame('2026-10-05', $series->first()->fresh()->activity_date->toDateString());
        $this->assertSame(1, $second->attendances()->count());

        $this->actingAs($worker)->patchJson(route('activities.calendar.archive', $second), ['archived' => true])->assertForbidden();
        $this->actingAs($director)->patchJson(route('activities.calendar.archive', $second), ['archived' => true])->assertOk();
        $this->getJson(route('activities.calendar.index', $range + ['archived' => 1]))->assertOk()
            ->assertJsonPath('activities.0.id', $second->id);
        $this->patchJson(route('activities.calendar.archive', $second), ['archived' => false])->assertOk();
        $this->assertSame(1, $second->attendances()->count());
    }

    public function test_records_payload_feeds_the_grid_and_the_page_mount(): void
    {
        $user = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($user);
        $activity = $this->activity();
        $this->attendance($activity, $this->beneficiary(['full_name' => 'Grid Person']), 'nfc', $user);

        $this->getJson(route('attendance.index', ['activity_id' => $activity->id]))->assertOk()
            ->assertJsonPath('records.meta.total', 1)
            ->assertJsonPath('records.rows.0.beneficiary_name', 'Grid Person')
            ->assertJsonPath('records.rows.0.source_label', 'NFC')
            ->assertJsonPath('records.rows.0.number', 1);

        $this->get(route('activities.show', $activity))->assertOk()
            ->assertSee('data-reui-attendance-records', false)
            ->assertSee('Grid Person');
    }

    public function test_roster_grid_pages_ten_beneficiaries_per_page(): void
    {
        $user = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($user);
        $activity = $this->activity();
        for ($index = 0; $index < 11; $index++) {
            $this->beneficiary();
        }

        $this->getJson(route('attendance.index', ['activity_id' => $activity->id, 'format' => 'grid', 'month' => '2026-10']))
            ->assertOk()->assertJsonPath('pages', 2)->assertJsonCount(10, 'rows');
    }

    public function test_counts_are_real_and_independent_of_search_and_other_activities(): void
    {
        $user = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($user);
        $activity = $this->activity();
        foreach (['manual', 'nfc_test', 'nfc'] as $source) {
            $this->attendance($activity, $this->beneficiary(['full_name' => 'Selected '.$source]), $source, $user);
        }
        $this->attendance($this->activity(), $this->beneficiary(['full_name' => 'Other activity']), 'nfc', $user);

        $response = $this->getJson(route('attendance.index', ['activity_id' => $activity->id, 'search' => 'Selected manual']));
        $response->assertOk()->assertJsonPath('activity_id', $activity->id)
            ->assertJsonPath('counts', ['total' => 3, 'manual' => 1, 'test_uid' => 1, 'nfc' => 1]);
        $this->assertStringContainsString('Selected manual', $response->json('records_html'));
        $this->assertStringNotContainsString('Selected nfc', $response->json('records_html'));
        $this->assertStringNotContainsString('Other activity', $response->json('records_html'));
    }

    public function test_records_and_csv_share_search_scope_pagination_history_and_pht(): void
    {
        $user = User::factory()->create(['role' => 'project_director', 'name' => 'Test Recorder']);
        $this->actingAs($user);
        $activity = $this->activity();
        for ($i = 0; $i < 12; $i++) {
            $beneficiary = $this->beneficiary(['full_name' => sprintf('Matching Person %02d', $i)]);
            $this->attendance($activity, $beneficiary, 'nfc_test', $user);
            if ($i === 11) {
                $beneficiary->delete();
            }
        }
        $this->attendance($activity, $this->beneficiary(['full_name' => 'Excluded person']), 'manual', $user);
        $this->attendance($this->activity(), $this->beneficiary(['full_name' => 'Matching other activity']), 'manual', $user);

        $response = $this->get(route('activities.show', ['activity' => $activity, 'search' => ' Matching ']));
        $response->assertOk()->assertViewHas('attendances', fn ($rows) => $rows->count() === 10 && $rows->total() === 12)
            ->assertSee('Archived')->assertSee('Test Recorder')->assertSee('Oct 05, 2026 - 8:30 AM')
            ->assertSee('Test UID')->assertDontSee('Excluded person');
        $this->assertFalse($response->viewData('attendances')->contains(
            fn ($row) => $row->beneficiary?->full_name === 'Matching other activity'
        ));
        $this->get(route('activities.show', ['activity' => $activity, 'search' => 'Matching', 'page' => 2]))
            ->assertOk()->assertViewHas('attendances', fn ($rows) => $rows->count() === 2 && $rows->total() === 12);

        $export = $this->get(route('activities.attendance.export', ['activity' => $activity, 'search' => 'Matching']));
        $export->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $export->streamedContent();
        $this->assertSame(12, substr_count($csv, 'Matching Person'));
        $this->assertStringContainsString('2026-10-05 08:30:00', $csv);
        $this->assertStringContainsString('Test Recorder', $csv);
        $this->assertStringNotContainsString('Excluded person', $csv);
        $this->assertStringNotContainsString('Matching other activity', $csv);
        $record = Beneficiary::withTrashed()->where('full_name', 'Matching Person 11')->firstOrFail();
        $this->getJson(route('attendance.index', ['activity_id' => $activity->id, 'search' => $record->beneficiary_id]))
            ->assertOk()->assertJsonPath('counts.total', 13);
    }

    #[DataProvider('normalizedUids')]
    public function test_test_uids_normalize_and_retain_the_test_source(string $stored, string $input): void
    {
        $user = User::factory()->create(['role' => 'caseworker']);
        $this->actingAs($user);
        $activity = $this->activity();
        $beneficiary = $this->beneficiary();
        $beneficiary->forceFill(['nfc_uid' => $stored])->save();

        $this->postJson(route('activities.attendance.nfc', $activity), ['nfc_uid' => $input, 'source' => 'nfc'])
            ->assertCreated()->assertJsonPath('result', 'created')->assertJsonPath('message', 'Checked in successfully')
            ->assertJsonPath('beneficiary.beneficiary_id', $beneficiary->beneficiary_id)
            ->assertJsonPath('activity.id', $activity->id)->assertJsonPath('source', 'nfc_test');
        $this->assertDatabaseHas('activity_attendances', [
            'program_activity_id' => $activity->id, 'beneficiary_id' => $beneficiary->id,
            'source' => 'nfc_test', 'recorded_by' => $user->id,
        ]);
    }

    public function test_phone_scan_records_nfc_attendance_and_returns_the_profile_once(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'project_director']));
        $activity = $this->activity();
        $beneficiary = $this->beneficiary();
        $beneficiary->forceFill(['nfc_uid' => '04AABBCCDDEEFF'])->save();
        $url = route('activities.attendance.nfc', $activity);
        $scan = ['nfc_uid' => '04:aa:bb:cc:dd:ee:ff', 'scan_method' => 'phone'];

        $this->postJson($url, $scan)->assertCreated()
            ->assertJsonPath('source', 'nfc')
            ->assertJsonPath('beneficiary.profile_url', route('beneficiaries.show', $beneficiary));

        $this->postJson($url, $scan)->assertOk()
            ->assertJsonPath('result', 'duplicate')
            ->assertJsonPath('source', 'nfc');

        $this->assertDatabaseCount('activity_attendances', 1);
    }

    public function test_duplicate_uid_requests_return_confirmation_without_replacing_the_original_record(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'project_director']));
        $activity = $this->activity();
        $beneficiary = $this->beneficiary();
        $url = route('activities.attendance.nfc', $activity);
        $this->postJson($url, ['nfc_uid' => $beneficiary->nfc_uid])->assertCreated();
        $original = ActivityAttendance::sole()->getRawOriginal();
        $caseworker = User::factory()->create(['role' => 'caseworker']);
        $beneficiary->forceFill(['caseworker_id' => $caseworker->id])->save();
        $this->actingAs($caseworker);
        $this->travel(5)->minutes();
        $this->postJson($url, ['nfc_uid' => $beneficiary->nfc_uid])->assertOk()
            ->assertJsonPath('result', 'duplicate')->assertJsonPath('message', 'Already checked in');
        $this->assertDatabaseCount('activity_attendances', 1);
        $this->assertSame($original, ActivityAttendance::sole()->getRawOriginal());
    }

    #[DataProvider('firstSources')]
    public function test_manual_and_uid_requests_share_duplicate_protection(string $firstSource): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $activity = $this->activity();
        $beneficiary = $this->beneficiary();
        $manual = route('activities.attendance.store', $activity);
        $uid = route('activities.attendance.nfc', $activity);
        $manualData = ['beneficiary_id' => ' '.$beneficiary->beneficiary_id.' '];
        $uidData = ['nfc_uid' => $beneficiary->nfc_uid];
        $this->postJson($firstSource === 'manual' ? $manual : $uid, $firstSource === 'manual' ? $manualData : $uidData)
            ->assertCreated();
        $this->postJson($firstSource === 'manual' ? $uid : $manual, $firstSource === 'manual' ? $uidData : $manualData)
            ->assertOk()->assertJsonPath('result', 'duplicate')->assertJsonPath('source', $firstSource);
        $this->assertDatabaseCount('activity_attendances', 1);
        $this->assertSame($firstSource, ActivityAttendance::sole()->source);
    }

    #[DataProvider('invalidUids')]
    public function test_invalid_uids_do_not_create_attendance(mixed $uid): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $this->postJson(route('activities.attendance.nfc', $this->activity()), ['nfc_uid' => $uid])
            ->assertUnprocessable()->assertJsonValidationErrors('nfc_uid')->assertJsonMissingPath('beneficiary');
        $this->assertDatabaseCount('activity_attendances', 0);
    }

    public function test_unknown_uid_is_rejected_without_profile_data(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $this->postJson(route('activities.attendance.nfc', $this->activity()), ['nfc_uid' => 'ABCDEF12'])
            ->assertUnprocessable()->assertJsonValidationErrors('nfc_uid')->assertJsonMissingPath('beneficiary');
        $this->assertDatabaseCount('activity_attendances', 0);
    }

    #[DataProvider('registeredDecimalCards')]
    public function test_registered_decimal_cards_work_for_lookup_and_attendance(string $uid, bool $lookup): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $beneficiary = $this->beneficiary();
        $beneficiary->forceFill(['nfc_uid' => null])->save();
        $this->putJson(route('beneficiaries.nfc.update', $beneficiary), ['nfc_uid' => $uid])
            ->assertOk()->assertJsonPath('status', 'registered');
        $this->assertSame($uid, $beneficiary->fresh()->nfc_uid);

        if ($lookup) {
            $this->postJson(route('nfc.lookup'), ['nfc_uid' => $uid])
                ->assertRedirect(route('beneficiaries.show', $beneficiary));
            $this->assertDatabaseCount('activity_attendances', 0);
        } else {
            $this->postJson(route('activities.attendance.nfc', $this->activity()), ['nfc_uid' => $uid])
                ->assertCreated()->assertJsonPath('source', 'nfc_test')
                ->assertJsonPath('beneficiary.beneficiary_id', $beneficiary->beneficiary_id);
            $this->assertDatabaseCount('activity_attendances', 1);
        }
    }

    public static function registeredDecimalCards(): array
    {
        return [
            'leading zeros lookup' => ['0027947780', true],
            'leading zeros check-in' => ['0027947780', false],
            'all zeros lookup' => ['0000000000', true],
            'all zeros check-in' => ['0000000000', false],
        ];
    }

    #[DataProvider('unavailableBeneficiaries')]
    public function test_inactive_and_archived_beneficiaries_cannot_use_either_check_in(string $status, bool $archived): void
    {
        $this->actingAs(User::factory()->create(['role' => 'project_director']));
        $activity = $this->activity();
        $beneficiary = $this->beneficiary(['status' => $status]);
        if ($archived) {
            $beneficiary->delete();
        }
        $this->postJson(route('activities.attendance.nfc', $activity), ['nfc_uid' => $beneficiary->nfc_uid])
            ->assertUnprocessable()->assertJsonValidationErrors('nfc_uid')->assertJsonMissingPath('beneficiary');
        $this->postJson(route('activities.attendance.store', $activity), ['beneficiary_id' => $beneficiary->beneficiary_id])
            ->assertUnprocessable()->assertJsonValidationErrors('beneficiary_id')->assertJsonMissingPath('beneficiary');
        $this->assertDatabaseCount('activity_attendances', 0);
    }

    #[DataProvider('permissionCases')]
    public function test_auth_verified_and_role_permissions_apply_to_workspace_and_writes(?string $role, bool $verified, int $status): void
    {
        if ($role) {
            $this->actingAs(User::factory()->create([
                'role' => $role, 'email_verified_at' => $verified ? now() : null,
            ]));
        }
        $activity = $this->activity();
        $beneficiary = $this->beneficiary();
        $this->getJson(route('attendance.index', ['activity_id' => $activity->id]))->assertStatus($status);
        $this->getJson(route('activities.attendance.export', $activity))->assertStatus($status);
        $this->postJson(route('activities.attendance.nfc', $activity), ['nfc_uid' => $beneficiary->nfc_uid])->assertStatus($status);
        $this->postJson(route('activities.attendance.store', $activity), ['beneficiary_id' => $beneficiary->beneficiary_id])->assertStatus($status);
        $this->assertDatabaseCount('activity_attendances', 0);
    }

    public function test_record_attendance_permission_is_checked_for_the_selected_activity(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $denied = $this->activity();
        $allowed = $this->activity();
        $beneficiary = $this->beneficiary();
        $policy = new class($denied->id) extends ProgramActivityPolicy
        {
            public function __construct(private int $deniedId) {}

            public function recordAttendance(User $user, ProgramActivity $activity): bool
            {
                return $activity->id !== $this->deniedId && parent::recordAttendance($user, $activity);
            }
        };
        $this->app->instance(ProgramActivityPolicy::class, $policy);
        Gate::policy(ProgramActivity::class, ProgramActivityPolicy::class);
        $this->get(route('activities.show', $denied))->assertOk()->assertDontSee('data-uid-form', false);
        $this->postJson(route('activities.attendance.nfc', $denied), ['nfc_uid' => $beneficiary->nfc_uid])->assertForbidden();
        $this->postJson(route('activities.attendance.store', $denied), ['beneficiary_id' => $beneficiary->beneficiary_id])->assertForbidden();
        $this->postJson(route('activities.attendance.nfc', $allowed), ['nfc_uid' => $beneficiary->nfc_uid])->assertCreated();
        $this->assertDatabaseCount('activity_attendances', 1);
    }

    public function test_card_response_only_contains_required_profile_information_and_protected_photo_url(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $beneficiary = $this->beneficiary([
            'photo_path' => 'beneficiary-photos/attendance-test.jpg',
            'guardian_name' => 'Private guardian', 'address' => 'Private address',
        ]);
        Storage::disk('local')->put($beneficiary->photo_path, 'test photo');
        $photoUrl = route('beneficiaries.photo', $beneficiary);
        $response = $this->postJson(route('activities.attendance.nfc', $this->activity()), ['nfc_uid' => $beneficiary->nfc_uid]);
        $response->assertCreated()->assertJsonPath('beneficiary.photo_url', $photoUrl)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['full_name', 'beneficiary_id', 'status', 'photo_url'], array_keys($response->json('beneficiary')));
        foreach (['Private guardian', 'Private address', $beneficiary->photo_path, $beneficiary->nfc_uid] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        $this->get($photoUrl)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get($photoUrl)->assertRedirect(route('login'));
    }

    public function test_csrf_is_still_required_outside_the_testing_bypass(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $activity = $this->activity();
        $beneficiary = $this->beneficiary();
        // The database guard has already run; only disable Laravel's CSRF test bypass.
        $this->app['env'] = 'csrf-check';
        $this->postJson(route('activities.attendance.nfc', $activity), ['nfc_uid' => $beneficiary->nfc_uid])->assertStatus(419);
        $this->postJson(route('activities.attendance.store', $activity), ['beneficiary_id' => $beneficiary->beneficiary_id])->assertStatus(419);
        $this->assertDatabaseCount('activity_attendances', 0);
        $this->app['env'] = 'testing';
    }

    public function test_non_javascript_form_fallbacks_remain_available(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'caseworker']));
        $activity = $this->activity();
        $manual = $this->beneficiary();
        $uid = $this->beneficiary();
        $this->post(route('activities.attendance.store', $activity), ['beneficiary_id' => $manual->beneficiary_id])
            ->assertRedirect(route('activities.show', $activity))->assertSessionHas('success');
        $this->post(route('activities.attendance.nfc', $activity), ['nfc_uid' => $uid->nfc_uid])
            ->assertRedirect(route('activities.show', $activity))->assertSessionHas('success');
        $this->assertDatabaseCount('activity_attendances', 2);
    }

    public static function normalizedUids(): array
    {
        return [
            ['04A1B2C3', ' 04:a1-b2 c3 '],
            ['04A1B2C3D4E5F6', '04:a1:b2:c3:d4:e5:f6'],
            ['04A1B2C3D4E5F6070809', '04-a1-b2-c3-d4-e5-f6-07-08-09'],
        ];
    }

    public static function firstSources(): array
    {
        return [['manual'], ['nfc_test']];
    }

    public static function invalidUids(): array
    {
        return [[null], [''], [[]], [12345678], ['GGHHIIJJ'], ['1234567'], ['123456789'], [str_repeat('A', 65)], ['04/A1/B2/C3']];
    }

    public static function unavailableBeneficiaries(): array
    {
        return [['inactive', false], ['active', true], ['inactive', true]];
    }

    public static function permissionCases(): array
    {
        return [[null, true, 401], ['admin', true, 403], ['caseworker', false, 403], ['project_director', false, 403]];
    }

    private function activity(): ProgramActivity
    {
        $activity = new ProgramActivity([
            'title' => 'Test activity', 'activity_date' => '2026-10-05',
            'development_area' => 'physical', 'location' => 'Test venue', 'start_time' => '08:30',
        ]);
        $activity->created_by = User::factory()->create(['role' => 'caseworker'])->id;
        $activity->save();

        return $activity;
    }

    private function beneficiary(array $attributes = []): Beneficiary
    {
        $number = ++$this->beneficiaryNumber;
        $beneficiary = Beneficiary::create($attributes + [
            'beneficiary_id' => sprintf('ATT-%03d', $number), 'full_name' => 'Attendance person '.$number,
            'registered_at' => '2026-01-01', 'status' => 'active',
        ]);
        // Successful Caseworker check-ins use explicitly owned test fixtures.
        if (auth()->user()?->isCaseworker()) {
            $beneficiary->forceFill(['caseworker_id' => auth()->id()])->save();
        }
        $beneficiary->forceFill(['nfc_uid' => strtoupper(str_pad(dechex($number), 8, '0', STR_PAD_LEFT))])->save();

        return $beneficiary;
    }

    private function attendance(ProgramActivity $activity, Beneficiary $beneficiary, string $source, User $recorder): ActivityAttendance
    {
        return ActivityAttendance::create([
            'program_activity_id' => $activity->id, 'beneficiary_id' => $beneficiary->id,
            'source' => $source, 'recorded_by' => $recorder->id, 'checked_in_at' => '2026-10-05 00:30:00',
        ]);
    }
}
