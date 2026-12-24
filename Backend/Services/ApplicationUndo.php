<?php

namespace App\Services;

use App\Models\AccountNotification;
use App\Models\BeneficiaryApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ang Undo ng huling status change o assignment ng staff.
 *
 * Para saan: naibabalik ang record at ang notification, pero nananatili sa audit ang parehong hakbang.
 */
class ApplicationUndo
{
    private const KEY = 'application_undo';

    private const SECONDS = 60;

    /** @param array<string, mixed> $original The raw values from before the change. */
    public function remember(BeneficiaryApplication $record, array $original, User $actor, int $auditId): void
    {
        session()->put(self::KEY, [
            'application' => $record->id,
            'actor' => $actor->id,
            'audit' => $auditId,
            'until' => now()->addSeconds(self::SECONDS)->getTimestamp(),
            'before' => array_diff_key(array_intersect_key($original, $record->getChanges()), ['updated_at' => true]),
        ]);
    }

    public function forget(): void
    {
        session()->forget(self::KEY);
    }

    public function url(BeneficiaryApplication $record): ?string
    {
        return session(self::KEY.'.application') === $record->id
            ? route('applications.undo', $record, absolute: false)
            : null;
    }

    public function undo(BeneficiaryApplication $application, User $actor): void
    {
        $change = session()->pull(self::KEY);
        $expired = 'This change can no longer be undone.';
        abort_unless(is_array($change) && $change['application'] === $application->id
            && $change['actor'] === $actor->id && $change['until'] >= now()->getTimestamp(), 409, $expired);

        DB::transaction(function () use ($application, $actor, $change, $expired): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            $audits = DB::table('beneficiary_application_audits')->where('beneficiary_application_id', $record->id);
            abort_unless((int) $audits->max('id') === $change['audit'], 409, $expired);

            $record->setRawAttributes([...$record->getAttributes(), ...$change['before']]);
            $record->save();
            DB::table('beneficiary_application_audits')->insert([
                'beneficiary_application_id' => $record->id, 'actor_id' => $actor->id,
                'event' => 'change_undone', 'status' => $record->status, 'created_at' => now(),
            ]);
            AccountNotification::query()->whereIn('event_key', [
                'application-review:'.$record->id.':'.$change['audit'],
                'application-assigned:'.$record->id.':'.$change['audit'],
            ])->delete();
        }, 3);
    }
}
