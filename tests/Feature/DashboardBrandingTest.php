<?php

namespace Tests\Feature;

use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Models\User;
use App\Services\StaffNavigation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\TestIsolation;
use Tests\TestCase;

class DashboardBrandingTest extends TestCase
{
    // Ang dashboard shell ang shared entry point, kaya sakop dito ang branding at controls na ginagamit across staff pages.

    protected function setUp(): void
    {
        parent::setUp();
        // Presentation only: even the isolated memory database must not be queried.
        DB::connection()->beforeExecuting(function (): void {
            throw new RuntimeException('Dashboard branding fixtures must never query records.');
        });
        Queue::fake();
        Vite::useHotFile($this->app->storagePath('framework/testing/unused-dashboard.hot'));
        URL::forceRootUrl('http://rlcp-staff.test');
        $this->travelTo(Carbon::parse('2031-04-21 10:00:00', 'Asia/Manila'));
    }

    #[DataProvider('roles')]
    public function test_existing_dashboards_render_with_synthetic_data_and_original_controls(string $role, string $view, int $cards): void
    {
        $user = new User;
        $user->setRawAttributes([
            'id' => 9001, 'name' => 'Synthetic '.($role === 'project_director' ? 'Director' : 'Caseworker'),
            'email' => 'staff@example.test', 'role' => $role, 'approval_status' => 'approved',
            'email_verified_at' => now(),
        ]);
        $this->actingAs($user);
        $people = collect(['active', 'inactive'])->map(function ($status, $index) use ($user) {
            $person = new Beneficiary;
            $person->setRawAttributes([
                'id' => 9100 + $index, 'full_name' => 'Synthetic Person '.($index + 1),
                'beneficiary_id' => 'QA-00'.($index + 1), 'status' => $status,
                'caseworker_id' => $user->id, 'photo_path' => null, 'deleted_at' => null,
            ]);

            return $person;
        });
        $activity = new ProgramActivity;
        $activity->setRawAttributes([
            'id' => 9200, 'title' => 'Synthetic activity for layout review', 'activity_date' => '2031-04-23',
            'start_time' => '09:00', 'location' => 'Test location', 'development_area' => 'spiritual', 'attendances_count' => 3,
        ]);
        $calendarActivity = new ProgramActivity;
        $calendarActivity->setRawAttributes([
            'id' => 9201, 'title' => 'Synthetic calendar preview', 'activity_date' => '2031-04-28',
            'start_time' => '14:00', 'location' => 'Calendar test location', 'description' => 'Calendar test details',
        ]);
        $data = [
            'activeBeneficiariesCount' => 7, 'activitiesCount' => 4, 'attendanceCount' => 11,
            'pendingApplicationsCount' => 2,
            'activitiesThisMonth' => 4, 'previousActivities' => 3, 'previousAssistance' => 2,
            'assistanceDistribution' => collect(['education' => 2, 'healthcare' => 1]),
            'participation' => [['label' => 'Feb 2031', 'count' => 2], ['label' => 'Mar 2031', 'count' => 5], ['label' => 'Apr 2031', 'count' => 8]],
            'dashboardFilters' => ['tab' => 'recent', 'range' => 3, 'area' => null, 'week' => 0],
            'dashboardActivities' => collect([$activity]),
            'calendarMonth' => $activity->activity_date->copy()->startOfMonth(),
            'calendarActivities' => collect(['2031-04-23' => collect([$activity]), '2031-04-28' => collect([$calendarActivity])]),
            'areas' => ['spiritual' => 'Spiritual'],
            'assistanceReleasesCount' => 3, 'todaysActivities' => collect([$activity]),
            'isCaseworker' => $role === 'caseworker', 'today' => now('Asia/Manila'), 'weekOffset' => 0,
            'attendanceRows' => collect(), 'followUps' => collect(), 'newApplications' => collect(),
            'workQueues' => [
                ['label' => 'Ready to shortlist', 'count' => 2, 'url' => '/ppi-applications?queue=shortlist', 'icon' => 'document'],
            ],
            'upcomingActivities' => collect([$activity]), 'caseloadCounts' => ['total' => 2, 'active' => 1, 'inactive' => 1],
            'caseloadPreview' => $people,
            'attendanceTrend' => collect([1, 2, 0, 4, 2, 1, 1])->map(fn ($count, $index) => [
                'label' => now('Asia/Manila')->subDays(6 - $index)->format('D'),
                'date' => now('Asia/Manila')->subDays(6 - $index)->format('M d'), 'count' => $count,
            ]),
        ];
        // Substitute only this test application's route action. The real route,
        // authentication middleware, views and policies are retained; no controller runs.
        Route::getRoutes()->getByName('dashboard')->uses(fn () => view($view, $data));
        $response = $this->get(route('dashboard'))->assertOk()
            ->assertSee($user->name)->assertSee('dashboard-beneficiary-search')
            ->assertSee('rlc-notification-panel')->assertSee('data-reui-dashboard-navigation', false)
            ->assertDontSee('id="staff-sidebar"', false)
            ->assertSee('data-application-url="'.($user->isProjectDirector() ? '/application' : '/my-caseload/folders').'"', false)
            ->assertSee('data-attendance-url="/attendance"', false)
            ->assertSee('Records Retention')->assertSee('Display and Accessibility')
            ->assertSee('Today’s Activities')->assertSee('Synthetic activity for layout review')
            ->assertSee('<h1>Dashboard</h1>', false)
            ->assertSeeInOrder(['Dashboard', 'Active Beneficiaries', 'Activities This Month', 'Assistance Released This Month', 'Pending Applications', 'Program Participation', 'Assistance Distribution', 'Recent Activities', 'Schedule Calendar', 'Attendance Overview']);
        $html = $response->getContent();
        $this->assertSame($cards, substr_count($html, 'class="rlc-wire-stat rlc-staff-metric"'));
        $this->assertSame($role === 'caseworker', str_contains($html, 'data-caseload-dashboard'));
        $response->assertSee(route('program-application'));
        $this->assertSame($role === 'caseworker', str_contains($html, 'My Caseload'));
        $this->assertSame($role === 'project_director'
            ? ['Applications', 'Beneficiary Registry', 'Account Requests', 'Deployment Event', 'Activities', 'Notifications', 'NFC Lookup', 'Policy drafts', 'Records Retention', 'Display and Accessibility']
            : ['Applications', 'Beneficiary Registry', 'My Caseload', 'Activities', 'Notifications', 'NFC Lookup', 'Records Retention', 'Display and Accessibility'],
            array_column(StaffNavigation::links($user), 'label'));
        if ($role === 'project_director') {
            $response->assertSee(route('account-requests.index', absolute: false))
                ->assertSee('No attendance check-ins in the last 7 days.');
        } else {
            $response->assertSee('Refresh caseload')->assertSee('data-caseload-preview-version')
                ->assertSee('Synthetic Person 1')->assertSee('Synthetic Person 2');
        }
        $this->exportFixture($role, $html);
        $this->exportFixture('caseload-preview', view('dashboard.partials.caseload-preview', $data)->render());
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
    }

    #[DataProvider('sharedPages')]
    public function test_shared_layout_preserves_appearance_controls_and_unrelated_page_markup(string $name, string $template): void
    {
        $user = new User;
        $user->setRawAttributes([
            'id' => 9001, 'name' => 'Synthetic Director', 'email' => 'staff@example.test',
            'role' => 'project_director', 'approval_status' => 'approved', 'email_verified_at' => now(),
        ]);
        $this->actingAs($user);
        $routeName = $name === 'appearance' ? 'appearance.edit' : 'dashboard';
        Route::getRoutes()->getByName($routeName)->uses(fn () => Blade::render($template));
        $response = $this->get(route($routeName))->assertOk();
        $response->assertSee('data-reui-dashboard-navigation', false)->assertSee('rlc-notification-panel')->assertSee('dashboard-beneficiary-search');
        if ($routeName !== 'dashboard') {
            $response->assertSee('data-current-page=""', false)->assertDontSee('id="staff-sidebar"', false);
        }
        $this->exportFixture($name, $response->getContent());
        Queue::assertNothingPushed();
        Mail::assertNothingOutgoing();
    }

    public function test_personal_folder_page_renders_both_destinations(): void
    {
        $worker = new User;
        $worker->setRawAttributes([
            'id' => 9002, 'name' => 'Synthetic Caseworker', 'email' => 'caseworker@example.test',
            'role' => 'caseworker', 'approval_status' => 'approved', 'email_verified_at' => now(),
        ]);
        Route::getRoutes()->getByName('my-caseload.folders')->uses(
            fn () => view('beneficiaries.my-caseload-folders', ['beneficiaryCount' => 2, 'applicationCount' => 0]),
        );
        $response = $this->actingAs($worker)->get(route('my-caseload.folders'))->assertOk()
            ->assertSee('Assigned Beneficiaries')->assertSee('Assigned Applications');
        $this->exportFixture('caseworker-folders', $response->getContent());
    }

    public static function sharedPages(): array
    {
        return [
            ['appearance', '<x-layouts::app title="Appearance">@include("livewire.settings.appearance")</x-layouts::app>'],
            ['module-probe', '<x-layouts::app title="Scope probe"><div class="rlc-dashboard rlc-registry rlc-registry-index" data-style-probe><section class="rlc-panel"><h2>Unrelated module style probe</h2><a class="rlc-button rlc-button-primary" href="/dashboard">Existing action</a></section></div></x-layouts::app>'],
        ];
    }

    public static function roles(): array
    {
        return [['project_director', 'dashboard', 4], ['caseworker', 'dashboard.caseworker', 4]];
    }

    private function exportFixture(string $name, string $html): void
    {
        $directory = getenv('STAFF_UI_FIXTURES');
        if (! is_string($directory) || $directory === '') {
            return;
        }
        TestIsolation::assertTemporaryPaths([$directory], sys_get_temp_dir());
        $stage = getenv('STAFF_UI_STAGE') === 'baseline' ? 'baseline' : 'current';
        file_put_contents($directory.'/'.$stage.'-'.$name.'.html', $html);
    }
}
