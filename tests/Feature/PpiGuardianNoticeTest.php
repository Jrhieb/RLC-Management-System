<?php

namespace Tests\Feature;

use App\Jobs\DeliverPpiGuardianNotice;
use App\Mail\ApplicationNoticeMail;
use App\Models\BeneficiaryApplication;
use App\Models\PpiGuardianNotice;
use App\Models\PpiHouseholdApplication;
use App\Models\User;
use App\Services\PpiGuardianResultDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PpiGuardianNoticeTest extends TestCase
{
    // Bawat delivery channel may sariling outcome, kaya failed channel lang ang dapat ma-retry.

    use RefreshDatabase;

    public function test_only_current_appointment_is_sent_on_each_selected_channel(): void
    {
        Queue::fake();
        config(['ppi.office_contact' => '02 8123 4567', 'mail.mailers.brevo.key' => 'test', 'services.brevo.sms_enabled' => true,
            'services.brevo.sms_key' => 'test', 'services.brevo.sms_sender' => 'RLCP', 'services.brevo.sms_country_codes' => ['63'],
            'services.brevo.sms_daily_limit' => 20]);
        Http::fake(['*/transactionalSMS/send' => Http::response(['messageId' => 123], 201)]);
        $worker = User::factory()->create();
        $case = BeneficiaryApplication::submit(['guardian_name' => 'Test', 'contact_number' => '09171234567', 'barangay' => 'Test', 'municipality' => 'Test', 'reason' => 'Test']);
        $case->update(['assigned_caseworker_id' => $worker->id, 'status' => 'for_assessment']);
        $ppi = PpiHouseholdApplication::factory()->create(['beneficiary_application_id' => $case->id, 'contact_preference' => 'both',
            'contact_number' => '09171234567', 'email' => 'example@example.test']);
        $url = route('applications.appointments.store', $case);
        $data = ['request_key' => (string) Str::uuid(), 'scheduled_at' => now('Asia/Manila')->addDays(2)->format('Y-m-d').'T10:00',
            'location_or_method' => 'Office', 'instructions' => 'Private scheduling instructions', 'confirmed' => 1];
        $this->actingAs(User::factory()->create())->post($url, $data)->assertForbidden();
        $this->actingAs($worker)->post($url, $data)->assertRedirect();
        $first = DB::table('application_appointments')->sole();
        $this->post($url, ['action' => 'reschedule', 'appointment_id' => $first->id, 'request_key' => (string) Str::uuid()] + $data)->assertRedirect();
        $current = DB::table('application_appointments')->whereNull('cancelled_at')->sole();
        $cancellation = ['action' => 'cancel', 'confirmed' => 1, 'request_key' => (string) Str::uuid(), 'appointment_id' => $current->id];
        $this->post($url, $cancellation)->assertRedirect();
        $this->post($url, $cancellation)->assertRedirect();
        Queue::assertPushed(DeliverPpiGuardianNotice::class, 6);
        $delivery = app(PpiGuardianResultDelivery::class);
        foreach ($ppi->guardianNotices as $notice) {
            $delivery->deliver($notice->id);
            $delivery->deliver($notice->id);
        }
        $this->assertSame(4, PpiGuardianNotice::where('status', 'superseded')->count());
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_contains($request['content'], 'cancelled')
            && str_contains($request['content'], '10:00 AM PHT') && str_contains($request['content'], '02 8123 4567')
            && str_contains($request['content'], $ppi->reference) && ! str_contains($request['content'], 'Private scheduling instructions'));
        Mail::assertSentCount(1);
        Mail::assertSent(ApplicationNoticeMail::class, fn ($mail): bool => $mail->reference === $ppi->reference);
    }

    public function test_retry_requeues_only_the_failed_channel_after_provider_rejection(): void
    {
        Queue::fake();
        config(['services.brevo.sms_enabled' => true, 'services.brevo.sms_key' => 'test', 'services.brevo.sms_sender' => 'RLCP',
            'services.brevo.sms_country_codes' => ['63'], 'services.brevo.sms_daily_limit' => 20]);
        Http::fake(['*/transactionalSMS/send' => Http::sequence()->push([], 422)->push(['messageId' => 12], 201)]);
        $ppi = PpiHouseholdApplication::factory()->create(['contact_preference' => 'sms', 'contact_number' => '09171234567']);
        $delivery = app(PpiGuardianResultDelivery::class);
        $delivery->record($ppi, 'receipt');
        $notice = $ppi->guardianNotices()->sole();
        $delivery->deliver($notice->id);
        $this->assertSame('failed', $notice->refresh()->status);
        $url = route('ppi-notices.update', [$ppi, $notice]);
        $this->actingAs(User::factory()->create(['role' => 'project_director']))->post($url)->assertRedirect();
        $this->post($url)->assertConflict();
        $delivery->deliver($notice->id);
        $this->assertSame('accepted', $notice->refresh()->status);
        $this->post($url)->assertConflict();
        Http::assertSentCount(2);
        Mail::assertNothingOutgoing();
    }

    public function test_rolled_back_receipt_creates_no_job_and_committed_receipt_is_durable(): void
    {
        config(['ppi.notice_queue_connection' => 'database']);
        $ppi = PpiHouseholdApplication::factory()->create(['contact_preference' => 'email']);
        $delivery = app(PpiGuardianResultDelivery::class);
        DB::beginTransaction();
        $delivery->record($ppi, 'receipt');
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('ppi_guardian_notices', 0);
        $this->assertDatabaseCount('jobs', 0);

        DB::transaction(function () use ($delivery, $ppi): void {
            $delivery->record($ppi, 'receipt');
            $delivery->record($ppi, 'receipt');
            $this->assertDatabaseCount('jobs', 0);
        });
        $this->assertDatabaseCount('ppi_guardian_notices', 1);
        $this->assertDatabaseCount('jobs', 1);
        Mail::assertNothingOutgoing();
    }

    public function test_staging_receipt_reaches_any_valid_email_when_enabled(): void
    {
        config([
            'ppi.intake.render_service' => 'rlc-staging',
            'ppi.intake.staging_recipients' => [],
            'ppi.intake.staging_allow_any_email' => true,
            'mail.mailers.brevo.key' => 'synthetic-key',
            'mail.from.address' => 'sender@example.test',
        ]);
        $ppi = PpiHouseholdApplication::factory()->create(['contact_preference' => 'email', 'email' => 'anyone@example.test']);

        DB::transaction(fn () => app(PpiGuardianResultDelivery::class)->record($ppi, 'receipt'));
        app(PpiGuardianResultDelivery::class)->deliver(PpiGuardianNotice::query()->sole()->id);

        Mail::assertSent(ApplicationNoticeMail::class, fn (ApplicationNoticeMail $mail): bool => $mail->hasTo('anyone@example.test'));
        $this->assertNotSame('failed', PpiGuardianNotice::query()->sole()->status);
    }

    public function test_phone_follow_up_is_actionable_without_an_electronic_delivery(): void
    {
        Queue::fake();
        $ppi = PpiHouseholdApplication::factory()->create(['contact_preference' => 'phone']);
        app(PpiGuardianResultDelivery::class)->record($ppi, 'receipt');
        $notice = $ppi->guardianNotices()->sole();
        $this->assertSame('call_needed', $notice->status);
        $url = route('ppi-notices.update', [$ppi, $notice]);
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director)->post($url)->assertRedirect();
        $this->assertDatabaseHas('ppi_guardian_notices', ['id' => $notice->id, 'status' => 'completed', 'completed_by' => $director->id]);
        Queue::assertNothingPushed();
    }
}
