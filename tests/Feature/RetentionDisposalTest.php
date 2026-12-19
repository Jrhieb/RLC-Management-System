<?php

namespace Tests\Feature;

use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\ProgramActivity;
use App\Models\User;
use App\Services\PpiApplicationStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RetentionDisposalTest extends TestCase
{
    use RefreshDatabase;

    public function test_withdrawal_and_meaningful_contact_reset_only_the_appropriate_clock(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        [$ppi, $case] = $this->application($director);
        $case->update(['status' => 'needs_information', 'assigned_caseworker_id' => $worker->id,
            'last_meaningful_applicant_activity_at' => now()->subMonth(), 'retention_classification' => 'incomplete',
            'retention_due_at' => now()->addMonths(2)]);

        $withdraw = route('applications.withdraw', $case);
        $this->actingAs(User::factory()->create())->post($withdraw, ['reason' => 'Requested by guardian'])->assertForbidden();
        $this->actingAs($worker)->post($withdraw)->assertSessionHasErrors('reason');
        $log = ['contact_at' => now('Asia/Manila')->format('Y-m-d\TH:i'), 'method' => 'phone', 'summary' => 'Synthetic contact'];
        $this->post(route('applications.contacts.store', $case), $log + ['outcome' => 'no_answer'])->assertSessionHasNoErrors();
        $this->assertSame(now()->addMonths(2)->toDateTimeString(), $case->fresh()->retention_due_at);
        $this->post(route('applications.contacts.store', $case), $log + ['outcome' => 'reached'])->assertSessionHasNoErrors();
        $this->assertSame(now()->addMonths(3)->toDateTimeString(), $case->fresh()->retention_due_at);

        $this->post($withdraw, ['reason' => 'Requested by guardian'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('beneficiary_applications', ['id' => $case->id, 'status' => 'closed',
            'retention_classification' => 'withdrawn', 'withdrawn_at' => now(), 'retention_due_at' => now()->addMonths(3)]);
        $this->assertDatabaseHas('beneficiary_application_audits', ['beneficiary_application_id' => $case->id, 'event' => 'withdrawn']);
        $this->assertSame('closed', $ppi->fresh()->status->value);
        $this->post($withdraw, ['reason' => 'Repeated request'])->assertConflict();
    }

    public function test_approved_disposal_scrubs_the_profile_and_preserves_reporting_totals(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('beneficiary-photos/test.jpg', 'synthetic photo');
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        [$ppi, $case] = $this->application($director);
        $beneficiary = Beneficiary::create([
            'beneficiary_id' => 'TEST-PERSON', 'full_name' => 'Synthetic name', 'registered_at' => now()->subYears(3)->toDateString(),
            'birthdate' => '2014-01-01', 'photo_path' => 'beneficiary-photos/test.jpg', 'address' => 'Synthetic address',
        ]);
        $beneficiary->forceFill(['nfc_uid' => '00012345'])->save();
        $case->update(['status' => 'enrolled', 'beneficiary_id' => $beneficiary->id]);
        $exit = route('applications.program-exit', $case);
        $old = now()->subYears(2)->toDateString();
        $new = now()->subYear()->subDay()->toDateString();
        $this->actingAs($worker)->post($exit, ['official_exit_date' => $old, 'reason' => 'Initial'])->assertForbidden();
        $this->actingAs($director)->post($exit, ['official_exit_date' => $old])->assertSessionHasErrors('reason');
        $this->post($exit, ['official_exit_date' => $old, 'reason' => 'Initial'])->assertSessionHasNoErrors();
        $review = $this->authorizeReview($case, $worker, $director);
        $this->post($exit, ['official_exit_date' => $new, 'reason' => 'Corrected date'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('retention_exit_events', ['beneficiary_id' => $beneficiary->id,
            'old_date' => $old, 'new_date' => $new, 'reason' => 'Corrected date', 'actor_id' => $director->id]);
        $this->assertDatabaseHas('retention_reviews', ['id' => $review, 'status' => 'assigned', 'approver_id' => null]);
        $this->assertSame(substr($case->fresh()->retention_due_at, 0, 10), now()->subDay()->toDateString());

        $activity = new ProgramActivity(['title' => 'Test activity', 'activity_date' => today()->toDateString(),
            'development_area' => 'physical', 'location' => 'Test venue', 'start_time' => '08:30']);
        $activity->created_by = $worker->id;
        $activity->save();
        DB::table('activity_attendances')->insert(['program_activity_id' => $activity->id, 'beneficiary_id' => $beneficiary->id, 'checked_in_at' => now()]);
        DB::table('assistance_transactions')->insert(['beneficiary_id' => $beneficiary->id, 'category' => 'food',
            'item_name' => 'Synthetic private text', 'notes' => 'Synthetic private note', 'quantity' => 4, 'released_at' => now()]);

        $url = route('retention.execute', $review);
        $this->post($url, ['confirm' => '1'])->assertConflict();
        $this->actingAs($worker)->post(route('retention.update', $review), ['action' => 'review'])->assertRedirect();
        $this->actingAs($director)->post(route('retention.update', $review), ['action' => 'approve'])->assertRedirect();
        $this->post($url, ['confirm' => '1'])->assertRedirect();
        $this->post($url, ['confirm' => '1'])->assertRedirect();
        $this->assertDatabaseMissing('beneficiary_applications', ['id' => $case->id]);
        $this->assertDatabaseMissing('ppi_household_applications', ['id' => $ppi->id]);
        $this->assertDatabaseHas('beneficiaries', ['id' => $beneficiary->id, 'full_name' => 'Anonymized beneficiary',
            'address' => null, 'birthdate' => null, 'nfc_uid' => null, 'photo_path' => null]);
        $this->assertDatabaseHas('activity_attendances', ['beneficiary_id' => $beneficiary->id]);
        $this->assertDatabaseHas('assistance_transactions', ['beneficiary_id' => $beneficiary->id, 'quantity' => 4, 'item_name' => 'Redacted', 'notes' => null]);
        Storage::disk('local')->assertMissing('beneficiary-photos/test.jpg');
        $this->assertDatabaseHas('retention_disposal_receipts', ['application_reference' => $case->reference,
            'classification' => 'approved', 'method' => 'anonymize', 'reviewer_id' => $worker->id, 'approver_id' => $director->id]);
        $this->assertDatabaseCount('retention_disposal_receipts', 1);
        $this->post($exit, ['official_exit_date' => $old, 'reason' => 'Too late'])->assertNotFound();
    }

    public function test_orientation_decline_is_withdrawal_before_round_finalization(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        [$ppi, $case] = $this->application($director);
        $this->actingAs($director)->post(route('intake-rounds.store'), ['name' => 'Retention test', 'allocation' => 1])->assertRedirect();
        $case->update(['status' => 'orientation', 'ppi_intake_round_id' => DB::table('ppi_intake_rounds')->value('id')]);

        $this->post(route('applications.orientation-consent', $case), ['consent' => 'declined'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('beneficiary_applications', ['id' => $case->id, 'status' => 'closed', 'retention_classification' => 'withdrawn']);
        $this->assertNotNull($case->fresh()->withdrawn_at);
        $this->assertSame(now()->addMonthsNoOverflow(3)->toDateString(), substr($case->fresh()->retention_due_at, 0, 10));
        $this->assertSame('closed', $ppi->fresh()->status->value);
    }

    #[DataProvider('deletionClassifications')]
    public function test_authorized_disposal_deletes_linked_personal_data_and_can_replay(string $classification, string $status): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        [$ppi, $case] = $this->application($director);
        $case->update(['status' => $status, 'retention_classification' => $classification,
            'retention_due_at' => now()->subDay(), 'withdrawn_at' => $classification === 'withdrawn' ? now()->subMonths(4) : null]);
        $snapshot = (array) DB::table('beneficiary_applications')->find($case->id);
        $ppiSnapshot = (array) DB::table('ppi_household_applications')->find($ppi->id);
        $notice = ['ppi_household_application_id' => $ppi->id, 'event_key' => 'demo', 'kind' => 'result', 'channel' => 'email', 'status' => 'pending'];
        DB::table('ppi_guardian_notices')->insert($notice);
        $review = $this->authorizeReview($case, $worker, $director);
        $url = route('retention.execute', $review);
        $this->actingAs($worker)->post($url, ['confirm' => '1'])->assertForbidden();
        $this->actingAs($director)->post($url)->assertSessionHasErrors('confirm');
        $this->post(route('retention.update', $review), ['action' => 'hold', 'reason' => 'Pending review',
            'lawful_purpose' => 'Resolve retention dispute', 'next_review_at' => today()->addDay()->toDateString()])->assertRedirect();
        $this->post($url, ['confirm' => '1'])->assertConflict();
        $this->post(route('retention.update', $review), ['action' => 'release_hold'])->assertRedirect();
        $this->actingAs($worker)->post(route('retention.update', $review), ['action' => 'review'])->assertRedirect();
        $this->actingAs($director)->post(route('retention.update', $review), ['action' => 'approve'])->assertRedirect();
        $this->post($url, ['confirm' => '1'])->assertRedirect();
        $this->assertDatabaseMissing('ppi_guardian_notices', $notice);
        $this->assertDatabaseMissing('ppi_household_applications', ['id' => $ppi->id]);

        $receipt = (array) DB::table('retention_disposal_receipts')->first();
        $path = tempnam(sys_get_temp_dir(), 'rlcp-ledger-');
        config(['database.connections.retention_ledger' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '']]);
        try {
            $ledger = DB::connection('retention_ledger');
            $ledger->statement(DB::selectOne("select sql from sqlite_master where name = 'retention_disposal_receipts'")->sql);
            $ledger->table('retention_disposal_receipts')->insert($receipt);

            DB::table('retention_disposal_receipts')->delete();
            DB::table('beneficiary_applications')->insert($snapshot);
            DB::table('ppi_household_applications')->insert($ppiSnapshot);
            $this->artisan('retention:reapply-disposals', ['source' => 'retention_ledger'])->assertFailed();
            $arguments = ['source' => 'retention_ledger', '--force' => true];
            $this->artisan('retention:reapply-disposals', $arguments)->assertSuccessful();
            $this->artisan('retention:reapply-disposals', $arguments)->assertSuccessful();
        } finally {
            DB::purge('retention_ledger');
            unlink($path);
        }
        $this->assertDatabaseMissing('beneficiary_applications', ['id' => $case->id]);
        $this->assertDatabaseMissing('ppi_household_applications', ['id' => $ppi->id]);
        $this->assertDatabaseCount('retention_disposal_receipts', 1);
        $this->artisan('retention:reapply-disposals', ['source' => config('database.default'), '--force' => true])->assertFailed();
    }

    public static function deletionClassifications(): array
    {
        return [['declined', 'declined'], ['withdrawn', 'closed'], ['incomplete', 'needs_information']];
    }

    public function test_independent_ledger_replication_retries_without_duplicates_or_personal_data(): void
    {
        $this->exerciseLedgerReplication(simulateFailure: false);
    }

    public function test_failed_ledger_write_returns_failure_and_keeps_the_local_receipt_for_repair(): void
    {
        $this->exerciseLedgerReplication(simulateFailure: true);
    }

    private function exerciseLedgerReplication(bool $simulateFailure): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        [$ppi, $case] = $this->application($director);
        $case->update(['status' => 'declined', 'retention_classification' => 'declined', 'retention_due_at' => now()->subDay()]);
        $review = $this->authorizeReview($case, $worker, $director);
        $url = route('retention.execute', $review);
        $path = tempnam(sys_get_temp_dir(), 'rlcp-receipt-');
        $connection = ['driver' => 'sqlite', 'database' => $path, 'prefix' => ''];
        config([
            'database.connections.retention_ledger' => $connection,
            'database.connections.retention_ledger_writer' => $connection,
        ]);
        try {
            $ledger = DB::connection('retention_ledger');
            $ledger->statement(DB::selectOne("select sql from sqlite_master where name = 'retention_disposal_receipts'")->sql);
            $ledger->statement('CREATE UNIQUE INDEX ledger_application_reference_unique ON retention_disposal_receipts (application_reference)');
            if ($simulateFailure) {
                $ledger->unprepared("CREATE TRIGGER fail_receipt BEFORE INSERT ON retention_disposal_receipts BEGIN SELECT RAISE(ABORT, 'Test failure'); END");
                $this->post($url, ['confirm' => '1'])->assertStatus(503);
                $this->assertDatabaseHas('retention_disposal_receipts', ['application_reference' => $case->reference]);
                $this->assertDatabaseMissing('ppi_household_applications', ['id' => $ppi->id]);
                $this->artisan('retention:verify-ledger')->expectsOutputToContain('Unverified: 1')->assertFailed();
                $this->artisan('retention:verify-ledger', ['--repair' => true])->assertFailed();
                $ledger->unprepared('DROP TRIGGER fail_receipt');
                $this->artisan('retention:verify-ledger', ['--repair' => true])->assertSuccessful();
            }

            $this->post($url, ['confirm' => '1'])->assertRedirect();
            $this->post($url, ['confirm' => '1'])->assertRedirect();
            $this->artisan('retention:verify-ledger')->expectsOutputToContain('Unverified: 0')->assertSuccessful();
            $this->assertSame(1, $ledger->table('retention_disposal_receipts')->count());
            $replica = (array) $ledger->table('retention_disposal_receipts')->first();
            $this->assertSame([
                'id', 'review_id', 'application_id', 'application_reference', 'beneficiary_id', 'classification', 'method',
                'reviewer_id', 'approver_id', 'executed_at',
            ], array_keys($replica));
            $this->assertSame($case->reference, $replica['application_reference']);
            $this->assertStringNotContainsString($case->guardian_name, json_encode($replica, JSON_THROW_ON_ERROR));
        } finally {
            DB::purge('retention_ledger_writer');
            DB::purge('retention_ledger');
            unlink($path);
        }
    }

    public function test_purge_expires_communication_logs_and_keeps_receipts_for_three_years(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        [$ppi, $case] = $this->application($director);
        foreach (['expired' => now()->subYear()->subDay(), 'recent' => now()->subMonths(11)] as $key => $when) {
            DB::table('ppi_guardian_notices')->insert([
                'ppi_household_application_id' => $ppi->id, 'event_key' => $key,
                'kind' => 'result', 'channel' => 'email', 'status' => 'sent', 'created_at' => $when,
            ]);
            DB::table('application_emails')->insert([
                'beneficiary_application_id' => $case->id, 'event_key' => $key, 'event_type' => 'result',
                'subject' => 'Synthetic subject', 'applicant_message' => 'Synthetic text', 'created_at' => $when,
            ]);
            DB::table('beneficiary_application_audits')->insert([
                'beneficiary_application_id' => $case->id, 'event' => $key, 'status' => 'under_review', 'created_at' => $when,
            ]);
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => $key,
                'payload' => '{}', 'exception' => 'Synthetic error', 'failed_at' => $when,
            ]);
        }
        DB::table('retention_disposal_receipts')->insert([
            'review_id' => 123, 'application_id' => 123, 'application_reference' => $case->reference,
            'classification' => 'declined', 'method' => 'delete', 'reviewer_id' => 2, 'approver_id' => 3,
            'executed_at' => now()->subYears(2),
        ]);

        $this->artisan('retention:purge-logs')->assertSuccessful();
        foreach (['ppi_guardian_notices', 'application_emails'] as $table) {
            $this->assertDatabaseMissing($table, ['event_key' => 'expired']);
            $this->assertDatabaseHas($table, ['event_key' => 'recent']);
        }
        $this->assertDatabaseMissing('beneficiary_application_audits', ['event' => 'expired']);
        $this->assertDatabaseHas('beneficiary_application_audits', ['event' => 'recent']);
        $this->assertDatabaseMissing('failed_jobs', ['queue' => 'expired']);
        $this->assertDatabaseHas('failed_jobs', ['queue' => 'recent']);
        $this->assertDatabaseHas('beneficiary_applications', ['id' => $case->id]);
        $this->assertDatabaseCount('retention_disposal_receipts', 1);
        $this->travel(2)->years();
        $this->artisan('retention:purge-logs')->assertSuccessful();
        $this->assertDatabaseCount('retention_disposal_receipts', 0);
    }

    private function application(User $director): array
    {
        $ppi = PpiHouseholdApplication::factory()->create();

        return [$ppi, app(PpiApplicationStatusService::class)->beginAssessment($ppi, $director)];
    }

    private function authorizeReview(BeneficiaryApplication $case, User $worker, User $director): int
    {
        $this->artisan('retention:flag-due')->assertSuccessful();
        $review = DB::table('retention_reviews')->where('beneficiary_application_id', $case->id)->value('id');
        $url = route('retention.update', $review);
        $this->actingAs($director)->post($url, ['action' => 'assign', 'reviewer_id' => $worker->id])->assertRedirect();
        $this->actingAs($worker)->post($url, ['action' => 'review'])->assertRedirect();
        $this->actingAs($director)->post($url, ['action' => 'approve'])->assertRedirect();

        return $review;
    }
}
