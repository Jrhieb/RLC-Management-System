<?php

/**
 * Dito nire-register ang CLI at scheduled tasks para maisagawa ang maintenance sa labas ng karaniwang web request.
 */

use App\Jobs\DeliverPpiGuardianNotice;
use App\Models\PpiGuardianNotice;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => DB::table('ppi_screening_cooldowns')->where('expires_at', '<=', today()->toDateString())->delete())
    ->name('prune-expired-ppi-screenings')->daily();

Schedule::call(function (): void {
    PpiGuardianNotice::where('status', 'pending')->where('updated_at', '<', now()->subMinutes(5))
        ->chunkById(100, function ($notices): void {
            foreach ($notices as $notice) {
                DeliverPpiGuardianNotice::dispatch($notice->id);
            }
        });
})->name('recover-pending-guardian-notices')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('retention:flag-due', function (): void {
    $flaggedAt = now();

    DB::table('beneficiary_applications')
        ->whereNotNull('retention_classification')
        ->where('retention_due_at', '<=', $flaggedAt)
        ->select(['id', 'retention_classification', 'retention_due_at'])
        ->chunkById(100, function ($applications) use ($flaggedAt): void {
            DB::table('retention_reviews')->insertOrIgnore($applications->map(fn ($application): array => [
                'beneficiary_application_id' => $application->id,
                'classification' => $application->retention_classification,
                'due_at' => $application->retention_due_at,
                'status' => 'due',
                'created_at' => $flaggedAt,
                'updated_at' => $flaggedAt,
            ])->all());
        });
})->purpose('Flag due application records for retention review');

Schedule::command('retention:flag-due')->daily()->withoutOverlapping();
