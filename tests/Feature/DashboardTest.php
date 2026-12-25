<?php

namespace Tests\Feature;

use App\Models\ActivityAttendance;
use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;
use App\Models\ProgramActivity;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    // Ikinukumpara ang dashboard counts sa linked queues para tugma ang summary sa makikitang records ng staff.

    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_dashboard_attendance_table_preserves_manila_day_boundaries(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2027-01-01 08:00:00', 'Asia/Manila'));
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director);
        $activity = ProgramActivity::forceCreate([
            'title' => 'Attendance chart activity', 'activity_date' => '2027-01-01',
            'development_area' => 'physical', 'created_by' => $director->id,
        ]);

        foreach ([
            '2026-12-25 15:59:59', '2026-12-25 16:00:00', '2026-12-31 15:59:59',
            '2026-12-31 16:00:00', '2027-01-01 15:59:59', '2027-01-01 16:00:00',
        ] as $index => $checkedInAt) {
            $beneficiary = Beneficiary::forceCreate([
                'beneficiary_id' => 'CHART-'.$index, 'full_name' => 'Chart Fixture '.$index,
                'registered_at' => '2026-12-01', 'status' => 'active',
            ]);
            ActivityAttendance::forceCreate([
                'program_activity_id' => $activity->id, 'beneficiary_id' => $beneficiary->id,
                'checked_in_at' => $checkedInAt, 'source' => 'manual',
            ]);
        }

        $chartQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$chartQueries): void {
            if (str_contains($query->sql, 'activity_attendances') && str_contains($query->sql, 'checked_in_at')) {
                $chartQueries++;
            }
        });

        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('attendanceRows', fn ($rows) => $rows->pluck('beneficiary.full_name')->all() === ['Chart Fixture 4', 'Chart Fixture 3', 'Chart Fixture 2', 'Chart Fixture 1'])
            ->assertSee('Chart Fixture 4');
        $this->assertSame(3, $chartQueries);
        $this->get(route('dashboard', ['week' => '1']))->assertOk()
            ->assertViewHas('weekOffset', 1)
            ->assertSee('January 2027 schedule')
            ->assertSee('datetime="2027-01-04"', false)
            ->assertSee('aria-current="date"', false);
    }

    public function test_schedule_calendar_shows_monthly_activities_and_inline_previews(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-13 09:00', 'Asia/Manila'));
        $director = User::factory()->create(['role' => 'project_director']);
        $activities = [
            ['December follow-up', '2026-12-28', '09:00:00'],
            ['December workshop', '2026-12-28', '14:00:00'],
            ['January session', '2027-01-05', '10:00:00'],
        ];
        foreach ($activities as [$title, $date, $time]) {
            ProgramActivity::forceCreate([
                'title' => $title, 'activity_date' => $date, 'start_time' => $time,
                'development_area' => 'physical', 'location' => 'Community hall',
                'description' => 'Bring your program materials.', 'created_by' => $director->id,
            ]);
        }

        $this->actingAs($director)->get(route('dashboard', ['tab' => 'pending']))
            ->assertOk()
            ->assertViewHas('calendarActivities', fn ($dates) => $dates->keys()->all() === ['2026-12-28'])
            ->assertSee('datetime="2026-12-31"', false)
            ->assertSee('Monday, December 28, 2026, 2 activities')
            ->assertSeeInOrder(['December follow-up', 'December workshop'])
            ->assertSee('Bring your program materials.')
            ->assertDontSee('January session');

        $this->get(route('dashboard', ['month' => '2027-01', 'tab' => 'pending']))
            ->assertOk()
            ->assertViewHas('calendarActivities', fn ($dates) => $dates->keys()->all() === ['2027-01-05'])
            ->assertSee('January session')
            ->assertDontSee('December workshop');
    }

    public function test_staff_dashboard_reuses_cached_totals_until_they_expire(): void
    {
        $this->withoutVite();
        config(['cache.default' => 'database', 'cache.serializable_classes' => false]);
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director);
        $this->get(route('dashboard'))->assertOk()->assertViewHas('activitiesCount', 0);

        ProgramActivity::forceCreate([
            'title' => 'New activity', 'activity_date' => '2027-01-01',
            'development_area' => 'physical', 'created_by' => $director->id,
        ]);

        $this->get(route('dashboard'))->assertOk()->assertViewHas('activitiesCount', 0);
        $this->travel(31)->seconds();
        $this->get(route('dashboard'))->assertOk()->assertViewHas('activitiesCount', 1);
    }

    public function test_director_dashboard_queue_counts_match_the_linked_lists(): void
    {
        $this->withoutVite();
        $director = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($director);
        $this->post(route('intake-rounds.store'), ['name' => 'Dashboard intake', 'allocation' => 5])->assertRedirect();
        $roundId = DB::table('ppi_intake_rounds')->value('id');
        PpiHouseholdApplication::factory()->create(['ppi_score' => 15]);
        $assignedNext = $this->application('under_review', ['ppi_intake_round_id' => $roundId]);
        PpiHouseholdApplication::factory()->create(['beneficiary_application_id' => $assignedNext->id, 'ppi_score' => 18]);
        array_map($this->application(...), ['for_decision', 'orientation', 'waitlisted']);

        $dashboard = $this->get(route('dashboard', ['tab' => 'pending']))->assertOk()->assertSee('Ready to shortlist')
            ->assertSee('Needs assignment')->assertSee('Assessments to review');
        foreach ($dashboard->viewData('workQueues') as $queue) {
            $sheet = $queue['label'] === 'Assessments to review';
            $this->assertSame($sheet ? 3 : 1, $queue['count']);
            $this->assertSame($queue['count'], $sheet
                ? $this->getJson($queue['url'])->assertOk()->json('total')
                : $this->get($queue['url'])->assertOk()->viewData('applications')->total());
        }
    }

    public function test_caseworker_dashboard_scopes_queues_and_orders_overdue_then_upcoming_follow_ups(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2027-01-08 10:00', 'Asia/Manila'));
        $worker = User::factory()->create();
        $otherWorker = User::factory()->create();
        $assigned = ['assigned_caseworker_id' => $worker->id];
        $unscheduled = $this->application('for_assessment', $assigned);
        $upcoming = $this->application('for_assessment', $assigned);
        $otherCase = $this->application('for_assessment', ['assigned_caseworker_id' => $otherWorker->id]);
        DB::table('application_appointments')->insert([
            'beneficiary_application_id' => $upcoming->id,
            'request_key' => (string) Str::uuid(),
            'scheduled_at' => now()->addDays(2),
            'location_or_method' => 'Home visit',
            'instructions' => 'Call before arrival',
        ]);
        foreach ([$unscheduled, $otherCase] as $case) {
            DB::table('application_contacts')->insert([
                'beneficiary_application_id' => $case->id,
                'contact_at' => now()->subDays(4),
                'method' => 'phone',
                'outcome' => 'reached',
                'summary' => 'Schedule a follow-up',
                'follow_up_on' => '2027-01-07',
            ]);
        }

        $dashboard = $this->actingAs($worker)->get(route('dashboard', ['tab' => 'pending']))->assertOk()
            ->assertSee('Visits to schedule')->assertSee('Assessments to complete')->assertSee('Overdue')
            ->assertViewHas('followUps', fn ($cases) => $cases->pluck('id')->all() === [$unscheduled->id, $upcoming->id]);
        foreach ($dashboard->viewData('workQueues') as $queue) {
            $this->assertSame(1, $queue['count']);
            $this->assertSame(1, $this->get($queue['url'])->assertOk()->viewData('applications')->total());
        }
    }

    public function test_dashboard_filters_activities_and_scopes_caseworker_check_ins(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2027-03-30 12:00', 'Asia/Manila'));
        $director = User::factory()->create(['role' => 'project_director']);
        $worker = User::factory()->create();
        $activity = ProgramActivity::forceCreate([
            'title' => 'March check-in', 'activity_date' => '2027-03-30',
            'development_area' => 'physical', 'created_by' => $director->id,
        ]);
        foreach (['2027-02-28' => 'Previous month activity', '2027-04-01' => 'Upcoming session'] as $date => $title) {
            ProgramActivity::forceCreate([
                'title' => $title, 'activity_date' => $date,
                'development_area' => 'spiritual', 'created_by' => $director->id,
            ]);
        }
        foreach ([$worker->id, null] as $index => $assignment) {
            $beneficiary = Beneficiary::forceCreate([
                'beneficiary_id' => 'DASH-'.$index, 'full_name' => 'Dashboard Fixture '.$index,
                'registered_at' => '2027-01-01', 'status' => 'active', 'caseworker_id' => $assignment,
            ]);
            ActivityAttendance::forceCreate([
                'program_activity_id' => $activity->id, 'beneficiary_id' => $beneficiary->id,
                'checked_in_at' => '2027-03-29 16:00:00', 'source' => 'manual',
            ]);
            AssistanceTransaction::forceCreate([
                'beneficiary_id' => $beneficiary->id, 'category' => 'education', 'item_name' => 'Supplies',
                'quantity' => 3, 'released_at' => '2027-03-29 16:00:00', 'recorded_by' => $director->id,
            ]);
        }

        $this->actingAs($director)->get(route('dashboard', ['range' => 3, 'area' => 'physical']))->assertOk()
            ->assertViewHas('activitiesThisMonth', 1)
            ->assertViewHas('previousActivities', 1)
            ->assertViewHas('assistanceDistribution', fn ($counts) => $counts->all() === ['education' => 2])
            ->assertViewHas('participation', fn ($months) => array_column($months, 'count') === [0, 0, 2])
            ->assertViewHas('dashboardActivities', fn ($activities) => $activities->pluck('attendances_count')->all() === [2]);

        $this->actingAs($worker)->get(route('dashboard', ['range' => 3, 'area' => 'physical']))->assertOk()
            ->assertViewHas('assistanceDistribution', fn ($counts) => $counts->all() === ['education' => 1])
            ->assertViewHas('participation', fn ($months) => array_column($months, 'count') === [0, 0, 1])
            ->assertViewHas('dashboardActivities', fn ($activities) => $activities->pluck('attendances_count')->all() === [1]);

        $this->get(route('dashboard', ['tab' => 'upcoming', 'range' => 'invalid', 'area' => 'spiritual']))->assertOk()
            ->assertViewHas('dashboardFilters', ['range' => 6, 'tab' => 'upcoming', 'area' => 'spiritual', 'week' => 0])
            ->assertSee('Upcoming session');
        $this->get(route('dashboard', ['tab' => 'upcoming', 'area' => 'physical']))->assertOk()
            ->assertSee('No activities match this filter.')
            ->assertSee('Clear filters');
    }

    public function test_dashboard_activity_validation_reopens_the_creation_modal(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($user)->from(route('dashboard'))->post(route('activities.store'), [
            '_activity_modal' => '1',
            'title' => 'Activity in progress',
        ])->assertRedirect(route('dashboard'))->assertSessionHasErrors(['activity_date', 'development_area']);

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('data-reopen-activity="true"', false)
            ->assertSee('value="Activity in progress"', false);
    }

    public function test_activities_list_opens_the_add_activity_modal_after_validation_errors(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['role' => 'project_director']);
        $this->actingAs($user)->get(route('activities.index'))->assertOk()
            ->assertSee('id="activities-add-title"', false)
            ->assertSee('data-flux-modal-overflow', false)
            ->assertDontSee('data-reopen-list-activity', false);

        $this->from(route('activities.index'))->post(route('activities.store'), [
            '_activity_modal' => '1',
            'title' => 'Activity in progress',
        ])->assertRedirect(route('activities.index'))->assertSessionHasErrors(['activity_date', 'development_area']);

        $this->get(route('activities.index'))->assertOk()
            ->assertSee('data-reopen-list-activity="true"', false)
            ->assertSee('value="Activity in progress"', false);
    }

    private function application(string $status, array $attributes = []): BeneficiaryApplication
    {
        return BeneficiaryApplication::create($attributes + [
            'reference' => (string) Str::uuid(),
            'guardian_name' => fake()->name(),
            'contact_number' => '09001234567',
            'barangay' => 'Sample barangay',
            'municipality' => 'Sample municipality',
            'reason' => 'Education assistance',
            'status' => $status,
        ]);
    }
}
