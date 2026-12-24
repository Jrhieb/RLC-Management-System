<?php

/**
 * Ito ang HTTP entry point ng RLCP. Named routes ang nag-uugnay sa pages at actions, habang middleware at policies ang nagche-check kung sino ang puwedeng magpatuloy.
 */

use App\Http\Controllers\AccountNotificationController;
use App\Http\Controllers\AccountRequestController;
use App\Http\Controllers\AccountStatusController;
use App\Http\Controllers\ActivityAttendanceController;
use App\Http\Controllers\ActivityAttendanceExportController;
use App\Http\Controllers\ActivityCalendarController;
use App\Http\Controllers\ApplicationContactController;
use App\Http\Controllers\ApplicationEmailController;
use App\Http\Controllers\ApplicationStatusCheckController;
use App\Http\Controllers\AssistanceTransactionController;
use App\Http\Controllers\AttendanceSheetController;
use App\Http\Controllers\Auth\StaffEmailChallengeController;
use App\Http\Controllers\BeneficiaryApplicationController;
use App\Http\Controllers\BeneficiaryBulkArchiveController;
use App\Http\Controllers\BeneficiaryBulkRestoreController;
use App\Http\Controllers\BeneficiaryCaseworkerAssignmentController;
use App\Http\Controllers\BeneficiaryController;
use App\Http\Controllers\BeneficiaryNfcController;
use App\Http\Controllers\BeneficiarySearchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardNotificationController;
use App\Http\Controllers\MyCaseloadController;
use App\Http\Controllers\NfcAttendanceController;
use App\Http\Controllers\NfcLookupController;
use App\Http\Controllers\PhoneVerificationController;
use App\Http\Controllers\PpiApplicationController;
use App\Http\Controllers\PpiGuardianNoticeController;
use App\Http\Controllers\PpiSelectionController;
use App\Http\Controllers\ProgramActivityController;
use App\Http\Controllers\PublicApplicationController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RetentionReviewController;
use App\Http\Middleware\EnsurePpiIntakeReady;
use App\Http\Middleware\EnsureStaffAccess;
use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\User;
use App\Services\BeneficiaryProfilePhoto;
use Illuminate\Support\Facades\Route;

// Puwedeng buksan ng guest ang public site. May hiwalay na throttle at readiness check sa application submission.
Route::view('/', 'public.home')->name('home');
Route::view('/sitemap', 'public.sitemap')->name('sitemap');
Route::get('/sitemap.xml', fn () => response()->view('public.sitemap-xml', [
    'urls' => [route('home'), route('about'), route('sitemap')],
], 200, ['Content-Type' => 'application/xml; charset=UTF-8']))->name('sitemap.xml');
Route::get('/robots.txt', fn () => response()->view('public.robots', [], 200, [
    'Content-Type' => 'text/plain; charset=UTF-8',
]))->name('robots');
Route::view('/about', 'public.about')->name('about');
Route::view('/contact', 'public.contact')->name('public.contact');
Route::view('/programs', 'public.programs')->name('programs');
Route::view('/community/activities', 'public.activities')->name('public.activities.index');
Route::get('/application', [PpiApplicationController::class, 'application'])->block(30, 30)->name('program-application');
Route::get('/application/status', [ApplicationStatusCheckController::class, 'show'])->name('application-status.show');
Route::post('/application/status', [ApplicationStatusCheckController::class, 'check'])->middleware('throttle:10,1')->name('application-status.check');
Route::post('/application', [PublicApplicationController::class, 'store'])->middleware('throttle:5,1')->name('public-application.store');
Route::post('/ppi-applications', [PpiApplicationController::class, 'store'])
    ->middleware(['throttle:5,1', EnsurePpiIntakeReady::class])
    ->block(30, 30)
    ->name('ppi-applications.store');

// Guest-only ang registration flow dahil para ito sa taong wala pang signed-in session.
Route::middleware('guest')->group(function () {
    Route::get('staff/sign-in-code', [StaffEmailChallengeController::class, 'show'])->name('staff-email.challenge');
    Route::post('staff/sign-in-code', [StaffEmailChallengeController::class, 'verify'])
        ->middleware('throttle:15,1')->block(30, 5)->name('staff-email.verify');
    Route::post('staff/sign-in-code/resend', [StaffEmailChallengeController::class, 'resend'])
        ->middleware('throttle:10,1')->block(30, 5)->name('staff-email.resend');
    Route::get('register', [RegistrationController::class, 'show'])->name('register');
    Route::get('register/policy/{policy}', fn (string $policy) => view('livewire.auth.registration-policy', ['policy' => $policy]))
        ->whereIn('policy', ['privacy', 'terms'])->name('registration.policy');
    Route::get('register/code', [RegistrationController::class, 'showCode'])->name('registration.code');
    Route::post('register/code', [RegistrationController::class, 'verifyCode'])
        ->middleware('throttle:10,1')->name('registration.code.verify');
    Route::post('register', [RegistrationController::class, 'requestLink'])
        ->middleware('throttle:registration-email')->name('registration.request');
    Route::get('register/verify/{token}', [RegistrationController::class, 'verify'])
        ->middleware('throttle:60,1')->name('registration.verify');
    Route::get('register/complete', [RegistrationController::class, 'showComplete'])->name('registration.complete');
    Route::post('register/complete', [RegistrationController::class, 'complete'])
        ->middleware('throttle:10,1')->name('registration.complete.store');
    Route::get('register/awaiting-approval', [RegistrationController::class, 'awaitingApproval'])->name('registration.awaiting-approval');
});

Route::get('account/status', AccountStatusController::class)->middleware('auth')->name('account.status');

Route::middleware(['auth', 'verified', 'throttle:30,1'])->prefix('account/phone')->name('account.phone.')->group(function (): void {
    Route::get('/', [PhoneVerificationController::class, 'show'])->name('show');
    Route::post('/', [PhoneVerificationController::class, 'save'])->name('save');
    Route::post('send', [PhoneVerificationController::class, 'send'])->name('send');
    Route::post('verify', [PhoneVerificationController::class, 'verify'])->name('verify');
});

Route::middleware(['auth', 'throttle:120,1'])->prefix('account/notifications')->name('account.notifications.')->group(function () {
    Route::get('/', [AccountNotificationController::class, 'index'])->name('index');
    Route::get('unread-count', [AccountNotificationController::class, 'count'])->name('count');
    Route::post('read-all', [AccountNotificationController::class, 'readAll'])->name('read-all');
    Route::post('{notification}/read', [AccountNotificationController::class, 'read'])->where('notification', '[0-9a-fA-F-]{36}|ppi-[0-9]+')->name('read');
});

// Bago makarating sa staff routes, kailangang authenticated, verified, at may staff access ang account.
Route::middleware(['auth', 'verified', EnsureStaffAccess::class])->group(function () {
    Route::get('launch-review/privacy', fn () => response()
        ->view('public.launch-policy-review', ['policy' => 'privacy'])
        ->header('Cache-Control', 'private, no-store'))
        ->can('reviewAccountRequests', User::class)->name('launch-review.privacy');
    Route::get('launch-review/terms', fn () => response()
        ->view('public.launch-policy-review', ['policy' => 'terms'])
        ->header('Cache-Control', 'private, no-store'))
        ->can('reviewAccountRequests', User::class)->name('launch-review.terms');
    Route::get('retention-reviews', [RetentionReviewController::class, 'index'])->name('retention.index');
    Route::post('retention-reviews/{review}', [RetentionReviewController::class, 'update'])->whereNumber('review')->name('retention.update');
    Route::post('retention-reviews/{review}/execute', [RetentionReviewController::class, 'execute'])->whereNumber('review')->name('retention.execute');
    Route::post('applications/{application}/withdraw', [RetentionReviewController::class, 'withdraw'])->name('applications.withdraw');
    Route::post('applications/{application}/program-exit', [RetentionReviewController::class, 'recordExit'])->name('applications.program-exit');
    Route::post('ppi-applications/{ppi}/withdraw', [RetentionReviewController::class, 'withdrawPpi'])->whereNumber('ppi')->name('ppi-applications.withdraw');
    Route::view('notifications', 'notifications')->name('notifications.index');
    Route::view('deployment-event', 'deployment-event')->can('viewAny', BeneficiaryApplication::class)->name('deployment-event');
    Route::post('intake-rounds/shortlist', [PpiSelectionController::class, 'shortlist'])->name('intake-rounds.shortlist');
    Route::get('intake-rounds', [PpiSelectionController::class, 'index'])->name('intake-rounds.index');
    Route::post('intake-rounds', [PpiSelectionController::class, 'store'])->name('intake-rounds.store');
    Route::post('intake-rounds/{round}/finalize', [PpiSelectionController::class, 'finalize'])->whereNumber('round')->name('intake-rounds.finalize');
    Route::post('applications/{application}/ppi-decision', [PpiSelectionController::class, 'review'])->name('applications.ppi-decision');
    Route::post('applications/{application}/orientation-consent', [PpiSelectionController::class, 'consent'])->name('applications.orientation-consent');
    Route::get('applications', [BeneficiaryApplicationController::class, 'index'])->name('applications.index');
    Route::get('assigned-applications', [BeneficiaryApplicationController::class, 'assigned'])->name('applications.assigned');
    Route::get('applications/{application}', [BeneficiaryApplicationController::class, 'show'])->name('applications.show');
    Route::post('applications/{application}/assign', [BeneficiaryApplicationController::class, 'assign'])->name('applications.assign');
    Route::post('applications/{application}/assess', [BeneficiaryApplicationController::class, 'assess'])->name('applications.assess');
    Route::post('applications/{application}/review', [BeneficiaryApplicationController::class, 'review'])->name('applications.review');
    Route::patch('applications/{application}/status', [BeneficiaryApplicationController::class, 'updateStatus'])->name('applications.status');
    Route::post('applications/{application}/undo', [BeneficiaryApplicationController::class, 'undo'])->name('applications.undo');
    Route::post('applications/{application}/information', [BeneficiaryApplicationController::class, 'requestInformation'])->name('applications.information');
    Route::post('applications/{application}/decision', [BeneficiaryApplicationController::class, 'decide'])->name('applications.decide');
    Route::get('applications/{application}/enrollment', [BeneficiaryController::class, 'create'])->name('applications.enrollment.create');
    Route::post('applications/{application}/enrollment', [BeneficiaryController::class, 'store'])->name('applications.enrollment.store');
    Route::post('applications/{application}/contacts', [ApplicationContactController::class, 'store'])->name('applications.contacts.store');
    Route::post('ppi-applications/{application}/notices/{notice}', PpiGuardianNoticeController::class)->name('ppi-notices.update');
    Route::post('applications/{application}/appointments', [ApplicationEmailController::class, 'appointment'])->name('applications.appointments.store');
    Route::post('applications/{application}/emails/{email}/retry', [ApplicationEmailController::class, 'retry'])->name('applications.emails.retry');
    Route::post('applications/{application}/emails/{email}/receipt', [ApplicationEmailController::class, 'confirmReceipt'])->name('applications.emails.receipt');

    // Hiwalay ang staff review ng PPI records sa public submission para malinaw ang access boundary.
    Route::prefix('ppi-applications')->name('ppi-applications.')->group(function (): void {
        Route::get('/', [PpiApplicationController::class, 'index'])->name('index');
        Route::post('{application}/assign', [BeneficiaryApplicationController::class, 'assignPpi'])
            ->whereNumber('application')->name('assign');
        Route::get('{application}', [PpiApplicationController::class, 'show'])
            ->whereNumber('application')->name('show');
        Route::patch('{application}/status', [PpiApplicationController::class, 'updateStatus'])
            ->whereNumber('application')->name('status.update');
        Route::post('{application}/guardian-verification', [PpiApplicationController::class, 'verifyGuardian'])
            ->whereNumber('application')->name('guardian-verification.store');
        Route::post('{application}/assessment', [PpiApplicationController::class, 'beginAssessment'])
            ->whereNumber('application')->name('assessment.store');
    });

    Route::get('account-requests', [AccountRequestController::class, 'index'])
        ->can('reviewAccountRequests', User::class)->name('account-requests.index');
    Route::post('account-requests/{user}/review', [AccountRequestController::class, 'review'])
        ->can('reviewAccountRequests', User::class)->name('account-requests.review');

    Route::post('beneficiaries/assign-caseworker', BeneficiaryCaseworkerAssignmentController::class)
        ->name('beneficiaries.assign-caseworker');

    Route::post('beneficiaries/bulk-restore', BeneficiaryBulkRestoreController::class)
        ->name('beneficiaries.bulk-restore');
    Route::get('beneficiaries/archived/{beneficiary}/photo', [BeneficiaryBulkRestoreController::class, 'photo'])
        ->whereNumber('beneficiary')
        ->name('beneficiaries.archived-photo');

    Route::post('beneficiaries/bulk-archive', BeneficiaryBulkArchiveController::class)
        ->name('beneficiaries.bulk-archive');
    Route::get('assistance', [AssistanceTransactionController::class, 'index'])->name('assistance.index');
    Route::post('assistance/releases', [AssistanceTransactionController::class, 'release'])->name('assistance.release');
    Route::get('assistance/export', [AssistanceTransactionController::class, 'export'])
        ->middleware('throttle:exports')->name('assistance.export');
    Route::get('assistance/beneficiaries/{beneficiaryId}/history', [AssistanceTransactionController::class, 'history'])
        ->whereNumber('beneficiaryId')->name('assistance.history');

    Route::get('nfc', [NfcLookupController::class, 'index'])
        ->name('nfc.index');

    Route::post('nfc/lookup', [NfcLookupController::class, 'lookup'])
        ->name('nfc.lookup');

    Route::get('nfc/card/{uid}', [NfcLookupController::class, 'show'])
        ->name('nfc.card');

    Route::get('dashboard/beneficiary-suggestions', BeneficiarySearchController::class)
        ->middleware('throttle:120,1')
        ->name('beneficiaries.suggestions');

    Route::get('dashboard/notifications', DashboardNotificationController::class)
        ->middleware('throttle:60,1')->name('dashboard.notifications');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('dashboard/caseload', [DashboardController::class, 'caseload'])
        ->middleware('throttle:30,1')->name('dashboard.caseload');
    Route::get('my-caseload', [MyCaseloadController::class, 'index'])->name('my-caseload.index');
    Route::get('my-caseload/folders', [MyCaseloadController::class, 'folders'])->name('my-caseload.folders');

    Route::get('attendance', [ProgramActivityController::class, 'attendance'])
        ->name('attendance.index');
    Route::get('wla', [ProgramActivityController::class, 'wla'])->name('wla');
    Route::get('wla/export', [ProgramActivityController::class, 'wlaExport'])->name('wla.export');
    Route::post('wla/session', [ProgramActivityController::class, 'wlaSession'])->name('wla.session');
    Route::get('wla/check-ins', [AttendanceSheetController::class, 'wlaCheckIns'])->name('wla.check-ins');
    Route::post('wla/card-lookup', [AttendanceSheetController::class, 'wlaCardLookup'])->name('wla.card-lookup');
    Route::patch('wla/beneficiaries/{beneficiary}/identity', [BeneficiaryController::class, 'updateIdentity'])
        ->withTrashed()->name('wla.identity');
    Route::post('wla/activities/{activity}/finalize', [AttendanceSheetController::class, 'finalizeWla'])->name('wla.finalize');
    Route::patch('wla/activities/{activity}/beneficiaries/{beneficiaryId}', [AttendanceSheetController::class, 'wlaMark'])
        ->whereNumber('beneficiaryId')->name('wla.mark');
    Route::get('attendance/beneficiaries/{beneficiaryId}/history', [AttendanceSheetController::class, 'history'])
        ->whereNumber('beneficiaryId')->name('attendance.beneficiary.history');
    Route::get('attendance/{activity}/details', [AttendanceSheetController::class, 'details'])->name('attendance.activity.details');
    Route::patch('attendance/{activity}/details', [AttendanceSheetController::class, 'rename'])->name('attendance.activity.rename');
    Route::get('attendance/{activity}/sheet', [AttendanceSheetController::class, 'show'])->name('attendance.sheet');
    Route::post('attendance/{activity}/close', [AttendanceSheetController::class, 'close'])->name('attendance.close');
    Route::patch('attendance/{activity}/scanning', [AttendanceSheetController::class, 'updateScanning'])->name('attendance.scanning.update');
    Route::patch('attendance/{activity}/sheet/{beneficiaryId}', [AttendanceSheetController::class, 'update'])
        ->whereNumber('beneficiaryId')->name('attendance.sheet.update');

    Route::get('activities', [ProgramActivityController::class, 'index'])
        ->name('activities.index');

    Route::get('activities/calendar', [ActivityCalendarController::class, 'index'])->name('activities.calendar.index');
    Route::post('activities/calendar', [ActivityCalendarController::class, 'save'])->name('activities.calendar.store');
    Route::patch('activities/statuses', [ActivityCalendarController::class, 'statuses'])->name('activities.calendar.statuses');
    Route::patch('activities/{activity}/schedule', [ActivityCalendarController::class, 'save'])->name('activities.calendar.update');
    Route::patch('activities/{activity}/archive', [ActivityCalendarController::class, 'archive'])->name('activities.calendar.archive');
    Route::patch('activities/{activity}/status', [ActivityCalendarController::class, 'status'])->name('activities.calendar.status');
    Route::delete('activities/{activity}/remove', [ActivityCalendarController::class, 'destroy'])->name('activities.calendar.destroy');

    Route::get('activities/create', [ProgramActivityController::class, 'create'])
        ->name('activities.create');

    Route::post('activities', [ProgramActivityController::class, 'store'])
        ->name('activities.store');

    Route::post('activities/{activity}/attendance', [ActivityAttendanceController::class, 'store'])
        ->name('activities.attendance.store');

    Route::get('activities/{activity}/edit', [ProgramActivityController::class, 'edit'])
        ->name('activities.edit');

    Route::put('activities/{activity}', [ProgramActivityController::class, 'update'])
        ->name('activities.update');

    Route::get('activities/{activity}/attendance/export', ActivityAttendanceExportController::class)
        ->middleware('throttle:exports')
        ->name('activities.attendance.export');

    Route::post('activities/{activity}/attendance/nfc', [NfcAttendanceController::class, 'store'])
        ->name('activities.attendance.nfc');

    Route::get('activities/{activity}', [ProgramActivityController::class, 'show'])
        ->name('activities.show');

    Route::get('beneficiaries/archived', [BeneficiaryController::class, 'archived'])
        ->name('beneficiaries.archived');

    Route::delete('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'destroy'])
        ->name('beneficiaries.destroy');

    Route::post('beneficiaries/{beneficiary}/restore', [BeneficiaryController::class, 'restore'])
        ->name('beneficiaries.restore');

    Route::get('beneficiaries', [BeneficiaryController::class, 'index'])
        ->name('beneficiaries.index');

    Route::get('beneficiaries/create', [BeneficiaryController::class, 'create'])
        ->name('beneficiaries.create');

    Route::post('beneficiaries/nfc/check', [BeneficiaryNfcController::class, 'check'])
        ->name('beneficiaries.nfc.check');

    Route::post('beneficiaries', [BeneficiaryController::class, 'store'])
        ->name('beneficiaries.store');

    Route::get('beneficiaries/{beneficiary}/edit', [BeneficiaryController::class, 'edit'])
        ->name('beneficiaries.edit');

    Route::put('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'update'])
        ->name('beneficiaries.update');

    Route::get('beneficiaries/{beneficiary}/assistance/create', [AssistanceTransactionController::class, 'create'])
        ->name('beneficiaries.assistance.create');

    Route::post('beneficiaries/{beneficiary}/assistance', [AssistanceTransactionController::class, 'store'])
        ->name('beneficiaries.assistance.store');

    Route::put('beneficiaries/{beneficiary}/nfc', [BeneficiaryNfcController::class, 'update'])
        ->name('beneficiaries.nfc.update');

    Route::delete('beneficiaries/{beneficiary}/nfc', [BeneficiaryNfcController::class, 'destroy'])
        ->name('beneficiaries.nfc.destroy');

    Route::get('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'show'])
        ->name('beneficiaries.show');
});

require __DIR__.'/settings.php';

Route::get('/beneficiaries/{beneficiary}/photo', function (Beneficiary $beneficiary, BeneficiaryProfilePhoto $profilePhoto) {
    return $profilePhoto->response($beneficiary);
})->middleware(['auth', 'verified', EnsureStaffAccess::class])->can('view', 'beneficiary')->name('beneficiaries.photo');
