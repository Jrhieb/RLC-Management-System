<?php

/**
 * Dito nire-register ang CLI at scheduled tasks para maisagawa ang maintenance sa labas ng karaniwang web request.
 */

use App\Jobs\DeliverPpiGuardianNotice;
use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\PpiGuardianNotice;
use App\Services\BeneficiaryProfilePhoto;
use App\Services\RetentionDisposal;
use App\Services\RetentionReceiptLedger;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('beneficiaries:copy-legacy-photos', function (BeneficiaryProfilePhoto $photos): int {
    $ready = 0;
    $unavailable = 0;

    foreach (Beneficiary::withTrashed()->where('photo_path', 'like', 'beneficiary-photos/%')->lazyById(100) as $beneficiary) {
        if ($photos->copyLegacy($beneficiary)) {
            $ready++;
        } else {
            $unavailable++;
        }
    }

    $this->info("Legacy beneficiary photos ready: {$ready}. Missing or invalid: {$unavailable}.");

    return $unavailable === 0 ? 0 : 1;
})->purpose('Copy legacy beneficiary photos to private database storage');

Artisan::command('mail:delivery-status', function (): int {
    $staleBefore = now()->subMinutes(5);
    $counts = [];

    foreach (['Application emails' => 'application_emails', 'Guardian notices' => 'ppi_guardian_notices'] as $label => $table) {
        $issues = DB::table($table)
            ->where(function ($query) use ($staleBefore): void {
                $query->whereIn('status', ['failed', 'uncertain'])
                    ->orWhere(fn ($stale) => $stale->whereIn('status', ['pending', 'sending'])->where('updated_at', '<', $staleBefore));
            })
            ->select('status')
            ->selectRaw('count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        foreach (['failed', 'uncertain', 'pending', 'sending'] as $status) {
            $description = in_array($status, ['pending', 'sending'], true) ? "stalled {$status}" : $status;
            $counts["{$label} ({$description})"] = (int) $issues->get($status, 0);
        }
    }

    $counts['Overdue database jobs (all types)'] = DB::connection(config('queue.connections.database.connection'))
        ->table(config('queue.connections.database.table'))->where('available_at', '<', $staleBefore->timestamp)->count();
    if (config('queue.failed.driver') === 'database-uuids') {
        $counts['Failed database jobs (all types)'] = DB::connection(config('queue.failed.database'))
            ->table(config('queue.failed.table'))->count();
    }

    foreach ($counts as $label => $count) {
        $this->line("{$label}: {$count}");
    }

    return array_sum($counts) === 0 ? 0 : 1;
})->purpose('Report email delivery and database queue issues without exposing message data');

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
            foreach ($applications as $candidate) {
                DB::transaction(function () use ($candidate, $flaggedAt): void {
                    $reviews = DB::table('retention_reviews')->where('beneficiary_application_id', $candidate->id);
                    $review = $reviews->lockForUpdate()->first();
                    $application = DB::table('beneficiary_applications')->whereNotNull('retention_classification')
                        ->where('retention_due_at', '<=', $flaggedAt)->lockForUpdate()->find($candidate->id);
                    if ($application === null) {
                        return;
                    }

                    $dates = ['classification' => $application->retention_classification, 'due_at' => $application->retention_due_at];
                    if ($review === null) {
                        DB::table('retention_reviews')->insertOrIgnore($dates + [
                            'beneficiary_application_id' => $application->id, 'status' => 'due',
                            'created_at' => $flaggedAt, 'updated_at' => $flaggedAt,
                        ]);
                    } elseif ($review->classification !== $dates['classification'] || $review->due_at !== $dates['due_at']) {
                        $reviews->update($dates + [
                            'status' => $review->reviewer_id ? 'assigned' : 'due',
                            'reviewed_at' => null, 'approved_at' => null, 'approver_id' => null, 'updated_at' => $flaggedAt,
                        ]);
                    }
                });
            }
        });
})->purpose('Flag due application records for retention review');

Schedule::command('retention:flag-due')->daily()->withoutOverlapping();

Artisan::command('retention:purge-logs', function (): void {
    $cutoff = now()->subYearNoOverflow();
    foreach ([
        'beneficiary_application_audits', 'ppi_application_status_events', 'ppi_director_notifications',
        'account_notifications', 'failed_jobs', 'retention_events', 'retention_exit_events', 'ppi_guardian_notices',
        'application_emails', 'application_contacts',
    ] as $table) {
        $timestamp = $table === 'failed_jobs' ? 'failed_at' : 'created_at';
        DB::table($table)->where($timestamp, '<=', $cutoff)->select('id')
            ->chunkById(500, function ($rows) use ($table, $timestamp, $cutoff): void {
                DB::table($table)->whereIn('id', $rows->pluck('id'))->where($timestamp, '<=', $cutoff)->delete();
            });
    }
    DB::table('retention_disposal_receipts')->where('executed_at', '<=', now()->subYearsNoOverflow(3))->delete();
})->purpose('Purge expired audit and application communication logs');

Schedule::command('retention:purge-logs')->daily()->withoutOverlapping();

Artisan::command('retention:verify-ledger {--repair : Replicate missing receipts using the insert-limited writer}', function (RetentionReceiptLedger $ledger): int {
    $unverified = 0;
    $checked = 0;
    try {
        $ledger->reader()->table('retention_disposal_receipts')->exists();
        if ($this->option('repair')) {
            $ledger->writer();
        }
        DB::table('retention_disposal_receipts')->chunkById(100, function ($receipts) use ($ledger, &$checked, &$unverified): void {
            foreach ($receipts as $receipt) {
                $checked++;
                if ($ledger->contains($receipt)) {
                    continue;
                }
                if ($this->option('repair')) {
                    try {
                        $ledger->replicate($receipt);

                        continue;
                    } catch (RuntimeException) {
                        // The authoritative receipt remains available for reconciliation.
                    }
                }
                $unverified++;
            }
        });
    } catch (Throwable) {
        $this->error('Unable to verify the independent receipt ledger. Check its connection and table permissions.');

        return 1;
    }

    $this->info("Checked {$checked} local receipts. Unverified: {$unverified}.");

    return $unverified === 0 ? 0 : 1;
})->purpose('Verify that local disposal receipts match the independent ledger');

Artisan::command('retention:reapply-disposals {source : Independently preserved receipt ledger connection} {--force : Confirm the target is an isolated restored database}', function (RetentionDisposal $disposal, RetentionReceiptLedger $receipts): int {
    if (! $this->option('force')) {
        $this->error('Specify an independent receipt ledger connection and confirm the restored target with --force.');

        return 1;
    }
    try {
        $ledger = $receipts->reader((string) $this->argument('source'));
    } catch (RuntimeException) {
        $this->error('The receipt source must be configured and independent of the restored target.');

        return 1;
    }

    $ledger->table('retention_disposal_receipts')->where('executed_at', '>', now()->subYearsNoOverflow(3))
        ->chunkById(100, function ($receipts) use ($disposal): void {
            foreach ($receipts as $receipt) {
                $disposal->replay($receipt);
            }
        });

    return 0;
})->purpose('Reapply preserved disposal receipts after restoring a database backup');

// Keep public requests independent of operational tables. Publish only rounded totals.
Artisan::command('impact:refresh', function () {
    $attendance = ActivityAttendance::query()
        ->whereHas('activity', fn ($query) => $query->where('workflow_status', 'complete'))
        ->selectRaw('count(distinct beneficiary_id) as participants, count(distinct program_activity_id) as activities')
        ->first();

    $figures = [];
    foreach (['Participants reached' => $attendance->participants, 'Activities with attendance' => $attendance->activities] as $label => $count) {
        if ($count >= 10) {
            $figures[$label] = number_format(intdiv($count, 10) * 10).'+';
        }
    }
    Cache::store('file')->put('public-impact', $figures, now()->addDays(2));
})->purpose('Update public totals for completed activities')->daily();
