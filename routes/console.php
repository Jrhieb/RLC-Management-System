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
