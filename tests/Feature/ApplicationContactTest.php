<?php

namespace Tests\Feature;

use App\Models\BeneficiaryApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Tests\Support\TestIsolation;
use Tests\TestCase;

class ApplicationContactTest extends TestCase
{
    // Mahalagang i-check ang actor at appointment retries dahil private ang contact history at dapat isang beses lang ma-confirm ang appointment.

    use RefreshDatabase;

    public function test_only_director_and_assigned_caseworker_can_record_private_contact(): void
    {
        $fixtures = getenv('STAFF_UI_FIXTURES');
        if (is_string($fixtures) && $fixtures !== '') {
            TestIsolation::assertTemporaryPaths([$fixtures], sys_get_temp_dir());
            Vite::useHotFile($this->app->storagePath('framework/testing/unused-caseworker-application.hot'));
            URL::forceRootUrl('http://rlcp-staff.test');
        }
        $application = BeneficiaryApplication::submit(['guardian_name' => 'Synthetic Guardian', 'contact_number' => '09123456789', 'barangay' => 'Sample', 'municipality' => 'Sample', 'reason' => 'Synthetic']);
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $other = User::factory()->create();
        $application->update(['assigned_caseworker_id' => $worker->id, 'status' => 'for_assessment']);
        $input = ['contact_at' => '2026-11-16T14:30', 'method' => 'phone', 'outcome' => 'reached', 'summary' => 'Synthetic summary', 'follow_up_on' => '2026-11-20', 'private_notes' => 'Synthetic private note'];
        $this->actingAs($other)->post(route('applications.contacts.store', $application), $input)->assertForbidden();
        $this->assertDatabaseCount('application_contacts', 0);
        $this->actingAs($worker)->post(route('applications.contacts.store', $application), $input)->assertRedirect();
        $this->assertDatabaseHas('application_contacts', ['beneficiary_application_id' => $application->id, 'actor_id' => $worker->id, 'method' => 'phone', 'outcome' => 'reached', 'summary' => 'Synthetic summary', 'contact_at' => '2026-11-16 06:30:00']);
        $this->assertDatabaseHas('beneficiary_application_audits', ['beneficiary_application_id' => $application->id, 'actor_id' => $worker->id, 'event' => 'contact_recorded']);
        $response = $this->get(route('applications.show', $application))->assertOk()
            ->assertSeeInOrder(['Assessment', 'Contacts & appointments', 'Record a manual contact', 'Private contact history', 'Appointment history', 'Applicant email status', 'Review history'])
            ->assertSee('Contact recorded.')
            ->assertSee('Synthetic private note')
            ->assertSee('Nov 16, 2026, 2:30 PM')
            ->assertSee('role="region" aria-labelledby="case-contact-history-title"', false);
        if (is_string($fixtures) && $fixtures !== '') {
            file_put_contents($fixtures.'/current-caseworker-application.html', $response->getContent());
        }
        $this->actingAs($director)->get(route('applications.show', $application))->assertOk()->assertSee('Synthetic private note')->assertSee('Nov 16, 2026, 2:30 PM');
        $this->actingAs($other)->get(route('applications.show', $application))->assertForbidden();
    }

    public function test_caseworker_contact_form_restores_submitted_values_after_validation_error(): void
    {
        $worker = User::factory()->create();
        $application = BeneficiaryApplication::submit([
            'guardian_name' => 'Synthetic Guardian', 'contact_number' => '09123456789', 'barangay' => 'Sample',
            'municipality' => 'Sample', 'reason' => 'Synthetic',
        ]);
        $application->update(['assigned_caseworker_id' => $worker->id]);
        $detail = route('applications.show', $application);

        $this->actingAs($worker)->from($detail)->post(route('applications.contacts.store', $application), [
            'contact_at' => '2026-11-16T14:30', 'method' => 'phone', 'outcome' => 'no_answer', 'summary' => '',
            'private_notes' => 'Unsaved note',
        ])->assertRedirect($detail)->assertSessionHasErrors('summary')
            ->assertSessionHasInput('private_notes', 'Unsaved note');

        $response = $this->get($detail)->assertOk()->assertSee('Unsaved note');
        $this->assertMatchesRegularExpression('/<option(?=[^>]*value="phone")(?=[^>]*\bselected\b)[^>]*>/', $response->getContent());
        $this->assertMatchesRegularExpression('/<option(?=[^>]*value="no_answer")(?=[^>]*\bselected\b)[^>]*>/', $response->getContent());
    }

    public function test_contact_requires_valid_method_outcome_and_date(): void
    {
        $application = BeneficiaryApplication::submit(['guardian_name' => 'Synthetic Guardian', 'contact_number' => '09123456789', 'barangay' => 'Sample', 'municipality' => 'Sample', 'reason' => 'Synthetic']);
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director)->post(route('applications.contacts.store', $application), ['contact_at' => 'bad', 'method' => 'sms', 'outcome' => 'unknown'])->assertSessionHasErrors(['contact_at', 'method', 'outcome', 'summary']);
        $this->assertDatabaseCount('application_contacts', 0);
    }

    public function test_only_authorized_staff_can_confirm_an_appointment_and_retry_does_not_duplicate_it(): void
    {
        $application = BeneficiaryApplication::submit(['guardian_name' => 'Synthetic Guardian', 'contact_number' => '09123456789', 'barangay' => 'Sample', 'municipality' => 'Sample', 'reason' => 'Synthetic']);
        $worker = User::factory()->create();
        $other = User::factory()->create();
        $application->update(['assigned_caseworker_id' => $worker->id]);
        $input = ['request_key' => (string) Str::uuid(), 'scheduled_at' => '2026-11-20T10:00', 'location_or_method' => 'Synthetic office', 'instructions' => 'Synthetic instructions', 'confirmed' => '1'];
        $this->actingAs($other)->post(route('applications.appointments.store', $application), $input)->assertForbidden();
        $this->actingAs($worker)->post(route('applications.appointments.store', $application), array_diff_key($input, ['confirmed' => true]))->assertSessionHasErrors('confirmed');
        $this->post(route('applications.appointments.store', $application), $input)->assertRedirect();
        $this->post(route('applications.appointments.store', $application), $input)->assertRedirect();
        $this->assertDatabaseCount('application_appointments', 1);
        $this->assertDatabaseHas('application_appointments', ['beneficiary_application_id' => $application->id, 'scheduled_at' => '2026-11-20 02:00:00']);
        $this->assertDatabaseHas('beneficiary_application_audits', ['beneficiary_application_id' => $application->id, 'actor_id' => $worker->id, 'event' => 'appointment_confirmed']);
        $this->assertDatabaseCount('application_emails', 0);
    }
}
