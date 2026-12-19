<?php

namespace Tests\Feature;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NfcCardLinkTest extends TestCase
{
    use RefreshDatabase;

    private const UID = '0027947780';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_tap_is_sent_to_login_first(): void
    {
        $this->beneficiary(self::UID);

        $this->get(route('nfc.card', self::UID))->assertRedirect(route('login'));
    }

    public function test_staff_tap_opens_the_profile_and_shows_only_todays_activities(): void
    {
        $caseworker = $this->authorize();
        $beneficiary = $this->beneficiary(self::UID, $caseworker);
        $today = $this->activity('Today community session', now()->toDateString());
        $this->activity('Last week session', now()->subWeek()->toDateString());

        $this->get(route('nfc.card', self::UID))
            ->assertRedirect(route('beneficiaries.show', $beneficiary))
            ->assertSessionHas('nfc_card_uid', self::UID);

        $this->get(route('beneficiaries.show', $beneficiary))
            ->assertOk()
            ->assertSee('Record attendance')
            ->assertSee('Today community session')
            ->assertDontSee('Last week session')
            ->assertSee(route('activities.attendance.nfc', $today), false);
    }

    public function test_profile_without_a_card_tap_has_no_attendance_panel(): void
    {
        $caseworker = $this->authorize();
        $beneficiary = $this->beneficiary(self::UID, $caseworker);
        $this->activity('Today community session', now()->toDateString());

        $this->get(route('beneficiaries.show', $beneficiary))
            ->assertOk()
            ->assertDontSee('card-attendance-title', false);
    }

    public function test_unlinked_profile_does_not_open_the_card_attendance_panel(): void
    {
        $caseworker = $this->authorize();
        $beneficiary = $this->beneficiary(self::UID, $caseworker);
        $beneficiary->forceFill(['nfc_uid' => null])->save();
        $this->activity('Today community session', now()->toDateString());

        $this->get(route('beneficiaries.show', $beneficiary))
            ->assertOk()
            ->assertDontSee('card-attendance-title', false)
            ->assertDontSeeText('Today community session');
    }

    public function test_invalid_unknown_and_inactive_cards_are_rejected(): void
    {
        $caseworker = $this->authorize();
        $this->beneficiary(self::UID, $caseworker);
        $inactive = $this->beneficiary('04A1B2C3', $caseworker);
        $inactive->forceFill(['status' => 'inactive'])->save();

        $this->get(route('nfc.card', 'NOT-A-UID'))->assertSessionHasErrors('nfc_uid');
        $this->get(route('nfc.card', '0000000000'))->assertSessionHasErrors('nfc_uid');
        $this->get(route('nfc.card', '04A1B2C3'))->assertSessionHasErrors('nfc_uid');
        $this->assertDatabaseCount('activity_attendances', 0);
    }

    public function test_caseworker_cannot_open_a_beneficiary_assigned_to_someone_else(): void
    {
        $this->authorize();
        $this->beneficiary(self::UID, User::factory()->create(['role' => 'caseworker']));

        $this->get(route('nfc.card', self::UID))->assertSessionHasErrors('nfc_uid');
    }

    public function test_recording_from_the_panel_stores_the_phone_nfc_source(): void
    {
        $caseworker = $this->authorize();
        $beneficiary = $this->beneficiary(self::UID, $caseworker);
        $activity = $this->activity('Today community session', now()->toDateString());

        $this->post(route('activities.attendance.nfc', $activity), [
            'nfc_uid' => self::UID,
            'scan_method' => 'phone',
        ])->assertRedirect(route('activities.show', $activity));

        $this->assertSame('nfc', ActivityAttendance::query()->sole()->source);
        $this->assertSame($beneficiary->id, ActivityAttendance::query()->sole()->beneficiary_id);
    }

    private function authorize(): User
    {
        $caseworker = User::factory()->create(['role' => 'caseworker']);
        $this->actingAs($caseworker);

        return $caseworker;
    }

    private function beneficiary(string $uid, ?User $caseworker = null): Beneficiary
    {
        static $number = 0;
        $beneficiary = Beneficiary::create([
            'beneficiary_id' => sprintf('CARD-TEST-%03d', ++$number), 'full_name' => 'Card Test Beneficiary '.$number,
            'registered_at' => '2026-10-07', 'status' => 'active',
        ]);
        $beneficiary->forceFill(['nfc_uid' => $uid, 'caseworker_id' => $caseworker?->id])->save();

        return $beneficiary;
    }

    private function activity(string $title, string $date): ProgramActivity
    {
        $activity = new ProgramActivity([
            'title' => $title, 'activity_date' => $date,
            'development_area' => 'physical', 'location' => 'Test venue', 'start_time' => '08:30',
        ]);
        $activity->created_by = User::factory()->create(['role' => 'caseworker'])->id;
        $activity->save();

        return $activity;
    }
}
