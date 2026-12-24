<?php

namespace Tests\Feature;

use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AssistanceSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $caseworker;

    private Beneficiary $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // 00:30 on January 1 in Manila, still December 31 in UTC.
        $this->travelTo(Carbon::parse('2026-12-31 16:30:00', 'UTC'));
        $this->caseworker = User::factory()->create();
        $this->person = $this->person('0101', 'A0000001');
        $this->actingAs($this->caseworker);
    }

    public function test_a_tap_and_a_manual_release_are_counted_per_type_in_the_manila_month(): void
    {
        $this->release(['nfc_uid' => 'a0:00:00:01'])->assertCreated()
            ->assertJsonPath('result', 'created')->assertJsonPath('beneficiary.name', $this->person->full_name);
        $this->release(['category' => 'education', 'item_name' => 'Notebooks', 'quantity' => 3, 'beneficiary_id' => $this->person->id])->assertCreated();
        $this->travel(1)->days();
        $this->release(['nfc_uid' => 'A0000001'])->assertCreated();

        $this->assertSame(['nfc', 'manual', 'nfc'], AssistanceTransaction::query()->orderBy('id')->pluck('source')->all());
        $this->assertSame(['Gift', 'Notebooks', 'Gift'], AssistanceTransaction::query()->orderBy('id')->pluck('item_name')->all());
        $this->assertSame(['gifts' => 2, 'education' => 1, 'healthcare' => 0, 'other' => 0], $this->row('2027-01')['counts']);
        $this->assertSame(3, $this->row('2027-01')['total']);
        $this->assertSame(0, $this->row('2026-12')['total']);
        $this->getJson(route('assistance.history', $this->person->id))->assertOk()->assertJsonCount(3)
            ->assertJsonPath('0.source', 'nfc')->assertJsonPath('0.category', 'Gift')->assertJsonPath('0.recorder', $this->caseworker->name);
    }

    public function test_the_same_type_is_recorded_once_per_manila_day_even_for_simultaneous_taps(): void
    {
        $this->release(['nfc_uid' => 'A0000001'])->assertCreated();
        $this->travelTo(Carbon::parse('2027-01-01 15:59:59', 'UTC'));
        $this->release(['nfc_uid' => 'A0000001'])->assertOk()->assertJsonPath('result', 'duplicate');
        $this->release(['beneficiary_id' => $this->person->id])->assertOk()->assertJsonPath('result', 'duplicate');
        $this->assertDatabaseCount('assistance_transactions', 1);

        // Another tap is saved after this one looked for an existing release.
        $winner = false;
        DB::listen(function (QueryExecuted $query) use (&$winner): void {
            if (! $winner && str_starts_with($query->sql, 'select * from "assistance_transactions"')) {
                $winner = true;
                DB::table('assistance_transactions')->insert([
                    'beneficiary_id' => $this->person->id, 'category' => 'healthcare', 'item_name' => 'Winner', 'quantity' => 1,
                    'released_at' => now('UTC'), 'daily_key' => $this->person->id.':healthcare:2027-01-01',
                ]);
            }
        });
        $this->release(['category' => 'healthcare', 'nfc_uid' => 'A0000001'])->assertOk()->assertJsonPath('result', 'duplicate');
        $this->assertTrue($winner);
        $this->assertSame(['Winner'], AssistanceTransaction::query()->where('category', 'healthcare')->pluck('item_name')->all());
    }

    public function test_a_release_from_before_the_daily_rule_also_blocks_a_second_one_that_day(): void
    {
        AssistanceTransaction::query()->create(['beneficiary_id' => $this->person->id, 'category' => 'gifts', 'item_name' => 'Old',
            'quantity' => 1, 'released_at' => now('UTC')]);

        $this->release(['nfc_uid' => 'A0000001'])->assertOk()->assertJsonPath('result', 'duplicate');
        $this->assertDatabaseCount('assistance_transactions', 1);
    }

    public function test_refused_releases_record_nothing(): void
    {
        $this->person('0102', 'A0000002');
        $this->person('0103', 'A0000003', ['status' => 'inactive']);
        $hidden = $this->person('0104', 'A0000004', ['caseworker_id' => User::factory()->create()->id]);

        $this->release(['nfc_uid' => 'A0000002', 'beneficiary_id' => $this->person->id])->assertJsonValidationErrors(['nfc_uid' => 'another beneficiary']);
        $this->release(['nfc_uid' => 'A0000003'])->assertJsonValidationErrors(['beneficiary_id' => 'active beneficiaries']);
        $this->release(['nfc_uid' => 'A0000004'])->assertJsonValidationErrors(['nfc_uid' => 'No beneficiary is linked']);
        $this->release(['nfc_uid' => 'not a card'])->assertJsonValidationErrors('nfc_uid');
        $this->release(['beneficiary_id' => $hidden->id])->assertNotFound();
        $this->release()->assertJsonValidationErrors('beneficiary_id');
        $this->release(['category' => null, 'nfc_uid' => 'A0000001'])->assertJsonValidationErrors(['category' => 'Choose the type']);
        $this->release(['category' => 'other', 'nfc_uid' => 'A0000001'])->assertJsonValidationErrors(['item_name' => 'Describe the assistance']);
        $this->release(['quantity' => 0, 'nfc_uid' => 'A0000001'])->assertJsonValidationErrors('quantity');
        $this->getJson(route('assistance.history', $hidden->id))->assertNotFound();
        $this->assertDatabaseCount('assistance_transactions', 0);
    }

    public function test_exports_hold_the_month_and_neutralize_formula_cells(): void
    {
        $this->release(['category' => 'other', 'item_name' => '=1+1', 'quantity' => 2, 'nfc_uid' => 'A0000001'])->assertCreated();
        $export = fn (string $format, array $more = []) => $this->get(route('assistance.export', ['month' => '2027-01', 'format' => $format] + $more));

        $lines = explode("\n", trim($export('csv')->assertOk()->streamedContent()));
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('"Released (PHT)","Beneficiary ID"', $lines[0]);
        $this->assertSame(['2027-01-01 00:30', '0101', $this->person->full_name, 'Other particulars', "'=1+1", '2', 'NFC', $this->caseworker->name], str_getcsv($lines[1], escape: ''));
        $this->assertCount(1, explode("\n", trim($export('csv', ['csv_headers' => 0])->streamedContent())));

        $export('preview')->assertOk()->assertHeader('X-Beneficiary-Count', '1')->assertHeader('X-Report-Page-Count', '1')
            ->assertSee('Monthly Assistance Report')->assertSee('January 2027')->assertSee($this->person->full_name);
        $this->assertStringStartsWith('%PDF-', $export('pdf')->assertOk()->getContent());
        $export('pdf', ['pages' => '2'])->assertUnprocessable();
    }

    public function test_the_director_can_filter_an_export_by_caseworker(): void
    {
        $other = User::factory()->create();
        $theirs = $this->person('0105', 'A0000005', ['caseworker_id' => $other->id]);
        $this->actingAs(User::factory()->create(['role' => 'project_director']));
        $this->release(['nfc_uid' => 'A0000001'])->assertCreated();
        $this->release(['nfc_uid' => 'A0000005'])->assertCreated();

        $csv = $this->get(route('assistance.export', ['month' => '2027-01', 'format' => 'csv', 'caseworker' => $other->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString($theirs->full_name, $csv);
        $this->assertStringNotContainsString($this->person->full_name, $csv);
    }

    public function test_reports_is_gone_and_the_assistance_page_opens_for_both_roles(): void
    {
        foreach ([$this->caseworker, User::factory()->create(['role' => 'project_director'])] as $user) {
            $this->actingAs($user)->get('/reports')->assertNotFound();
            $this->get(route('assistance.index'))->assertOk()->assertSee('data-assistance-sheet', false);
            $this->get(route('dashboard'))->assertOk()->assertSee(route('assistance.index'), false);
        }
    }

    public function test_staff_pages_carry_one_splash_screen_and_public_pages_none(): void
    {
        $this->actingAs($this->caseworker);
        foreach (['assistance.index', 'dashboard'] as $page) {
            $this->assertSame(1, substr_count($this->get(route($page))->assertOk()->getContent(), 'id="rlc-splash"'));
        }
        $this->get('/about')->assertOk()->assertDontSee('id="rlc-splash"', false);
    }

    public function test_saved_messages_become_toasts_but_an_undo_stays_in_the_page(): void
    {
        $director = User::factory()->create(['role' => 'project_director']);
        $page = fn (array $session): string => (string) preg_replace('/\s+/', ' ', $this->actingAs($director)
            ->withSession($session)->get(route('beneficiaries.index'))->assertOk()->assertSee('Saved message.')->getContent());

        $this->assertMatchesRegularExpression('/role="status" data-rlc-toast ?><span>Saved message\./', $page(['success' => 'Saved message.']));
        $this->assertMatchesRegularExpression('/role="status" ?><span>Saved message\./', $page(['success' => 'Saved message.', 'archived_beneficiary_id' => $this->person->id]));
    }

    public function test_exports_are_rate_limited_per_user(): void
    {
        $url = route('assistance.export', ['month' => '2027-01', 'format' => 'csv']);
        foreach (range(1, 10) as $unused) {
            $this->get($url)->assertOk();
        }
        $this->get($url)->assertTooManyRequests();
        $this->actingAs(User::factory()->create())->get($url)->assertOk();
    }

    /** @param  array<string, mixed>  $data */
    private function release(array $data = []): TestResponse
    {
        return $this->postJson(route('assistance.release'), $data + ['category' => 'gifts', 'quantity' => 1]);
    }

    /** @return array<string, mixed> */
    private function row(string $month): array
    {
        return collect($this->getJson(route('assistance.index', ['month' => $month]))->assertOk()->json('rows'))
            ->firstWhere('id', $this->person->id);
    }

    /** @param  array<string, mixed>  $data */
    private function person(string $id, string $uid, array $data = []): Beneficiary
    {
        return Beneficiary::forceCreate($data + [
            'beneficiary_id' => $id, 'full_name' => 'Sample Person '.$id, 'nfc_uid' => $uid,
            'registered_at' => '2026-10-01', 'status' => 'active', 'caseworker_id' => $this->caseworker->id,
        ]);
    }
}
