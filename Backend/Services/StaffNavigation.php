<?php

namespace App\Services;

use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\ProgramActivity;
use App\Models\User;

final class StaffNavigation
{
    /**
     * Sections in the top bar's profile menu, limited to what this account may open.
     * Overview and Attendance are left out because they have their own icons in the bar.
     *
     * @return list<array{label: string, url: string, current: bool}>
     */
    public static function links(User $user): array
    {
        if (! $user->canAccessStaff()) {
            return [self::link(__('Account status'), 'account.status')];
        }

        $reviewsAccounts = $user->can('reviewAccountRequests', User::class);
        $viewsActivities = $user->can('viewAny', ProgramActivity::class);
        $viewsRegistry = $user->can('viewAny', Beneficiary::class);

        return array_values(array_filter([
            self::link(__('Applications'), 'program-application', 'applications.*', 'ppi-applications.*', 'intake-rounds.*'),
            self::link(__('Beneficiary Registry'), 'beneficiaries.index', 'beneficiaries.*'),
            $user->can('viewMyCaseload', Beneficiary::class) ? self::link(__('My Caseload'), 'my-caseload.folders', 'my-caseload.*') : null,
            $reviewsAccounts ? self::link(__('Account Requests'), 'account-requests.index', 'account-requests.*') : null,
            $user->can('viewAny', BeneficiaryApplication::class) ? self::link(__('Deployment Event'), 'deployment-event') : null,
            $viewsActivities ? self::link(__('Activities'), 'activities.index', 'activities.*') : null,
            self::link(__('Notifications'), 'notifications.index'),
            $viewsRegistry ? self::link(__('NFC Lookup'), 'nfc.index', 'nfc.*') : null,
            $reviewsAccounts ? self::link(__('Policy drafts'), 'launch-review.privacy', 'launch-review.*') : null,
            self::link(__('Records Retention'), 'retention.index', 'retention.*'),
            self::link(__('Display and Accessibility'), 'appearance.edit'),
        ]));
    }

    /**
     * The views that share the applications and beneficiaries workspace. The first one opens by default.
     *
     * @return array<string, array{label: string, url: string}>
     */
    public static function workspaceTabs(User $user): array
    {
        if ($user->isProjectDirector()) {
            return [
                'applications' => ['label' => __('Applications'), 'url' => route('program-application', absolute: false)],
                'records' => ['label' => __('Beneficiary Registry'), 'url' => route('beneficiaries.index', absolute: false)],
                'assignments' => ['label' => __('Caseworker Assignments'), 'url' => route('beneficiaries.index', ['tab' => 'caseloads'], absolute: false)],
            ];
        }

        return [
            'caseload' => ['label' => __('My Caseload'), 'url' => route('my-caseload.folders', absolute: false)],
            'applications' => ['label' => __('Assigned Applications'), 'url' => route('program-application', absolute: false)],
            'records' => ['label' => __('Beneficiary Records'), 'url' => route('my-caseload.index', absolute: false)],
        ];
    }

    /**
     * The views that share the attendance section. Every staff role may open all of them.
     *
     * @return list<array{label: string, url: string}>
     */
    public static function activityTabs(): array
    {
        return [
            ['label' => __('Attendance'), 'url' => route('attendance.index', absolute: false)],
            ['label' => __('Activities'), 'url' => route('activities.index', absolute: false)],
            ['label' => __('Assistance'), 'url' => route('assistance.index', absolute: false)],
        ];
    }

    /** @return array{label: string, url: string, current: bool} */
    private static function link(string $label, string $route, string ...$currentRoutes): array
    {
        return ['label' => $label, 'url' => route($route), 'current' => request()->routeIs($route, ...$currentRoutes)];
    }
}
