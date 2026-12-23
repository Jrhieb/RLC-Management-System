<?php

namespace App\Services;

use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Records assistance: each beneficiary receives each category once per Manila day. */
final class AssistanceRelease
{
    /** @return array<string, string> */
    public static function categories(): array
    {
        return [
            'gifts' => __('Gift'),
            'education' => __('Education'),
            'healthcare' => __('Health'),
            'other' => __('Other particulars'),
        ];
    }

    /**
     * Returns the new release, or the one already recorded that day (wasRecentlyCreated is false).
     *
     * @param  array{category: string, item_name: string, quantity: int, released_at: CarbonInterface, source: string, recorded_by: int, notes?: string|null, submission_token?: string}  $data
     */
    public static function record(Beneficiary $beneficiary, array $data): AssistanceTransaction
    {
        $day = Carbon::instance($data['released_at'])->timezone('Asia/Manila');
        $key = $beneficiary->id.':'.$data['category'].':'.$day->toDateString();
        // The date range also finds releases from before daily_key existed.
        $existing = fn () => AssistanceTransaction::query()
            ->where('beneficiary_id', $beneficiary->id)->where('category', $data['category'])
            ->where('released_at', '>=', $day->copy()->startOfDay()->utc())
            ->where('released_at', '<', $day->copy()->addDay()->startOfDay()->utc())
            ->orderBy('id')->first();

        if ($release = $existing()) {
            return $release;
        }

        try {
            return DB::transaction(fn () => AssistanceTransaction::query()->create(
                ['beneficiary_id' => $beneficiary->id, 'daily_key' => $key] + $data
            ));
        } catch (UniqueConstraintViolationException $exception) {
            // Only a daily_key conflict means a second tap at the same moment lost the race.
            if ($exception->columns !== ['daily_key'] && $exception->index !== 'assistance_transactions_daily_key_unique') {
                throw $exception;
            }

            return $existing() ?? throw $exception;
        }
    }
}
