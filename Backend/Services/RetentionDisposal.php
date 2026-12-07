<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;

class RetentionDisposal
{
    public function __construct(private RetentionReceiptLedger $ledger) {}

    public function execute(int $reviewId, User $actor): void
    {
        abort_unless($actor->isProjectDirector() && $actor->canAccessStaff(), 403);

        $replicate = $this->ledger->writerConfigured();
        if ($replicate) {
            try {
                $this->ledger->reader();
                $this->ledger->writer();
            } catch (RuntimeException) {
                abort(503, 'Configure independent receipt reader and writer connections before disposal.');
            }
        }

        $receipt = DB::transaction(function () use ($reviewId, $actor): stdClass {
            $review = DB::table('retention_reviews')->lockForUpdate()->find($reviewId);
            if ($review === null) {
                $completed = DB::table('retention_disposal_receipts')->where('review_id', $reviewId)->first();
                if ($completed !== null) {
                    abort_unless((int) $completed->approver_id === $actor->id, 403);

                    return $completed;
                }
            }

            abort_unless($review?->status === 'authorized' && $review->reviewed_at && $review->approved_at
                && $review->reviewer_id && (int) $review->approver_id === $actor->id
                && (int) $review->reviewer_id !== $actor->id, 409);
            abort_if(DB::table('retention_holds')->where('retention_review_id', $reviewId)->whereNull('released_at')->exists(), 409);
            $application = DB::table('beneficiary_applications')->lockForUpdate()->find($review->beneficiary_application_id);
            abort_unless($application && $application->retention_classification === $review->classification
                && $application->retention_due_at === $review->due_at && $review->due_at <= now()->toDateTimeString(), 409);

            $approved = $review->classification === 'approved';
            abort_unless($approved
                ? $application->beneficiary_id && $application->program_exited_at && $application->status === 'enrolled'
                : $application->beneficiary_id === null && match ($review->classification) {
                    'declined' => in_array($application->status, ['declined', 'closed'], true),
                    'withdrawn' => $application->status === 'closed' && $application->withdrawn_at !== null,
                    'incomplete' => $application->status === 'needs_information',
                    default => false,
                }, 409);
            if ($approved) {
                $beneficiary = DB::table('beneficiaries')->lockForUpdate()->find($application->beneficiary_id);
                $exitDate = CarbonImmutable::parse($application->program_exited_at);
                abort_unless($beneficiary && $beneficiary->retention_disposed_at === null
                    && $beneficiary->official_exit_date === $exitDate->toDateString()
                    && $exitDate->addYearNoOverflow()->lessThanOrEqualTo(now()), 409);
            }

            $receipt = [
                'review_id' => $reviewId,
                'application_id' => $application->id,
                'application_reference' => $application->reference,
                'beneficiary_id' => $application->beneficiary_id,
                'classification' => $review->classification,
                'method' => $approved ? 'anonymize' : 'delete',
                'reviewer_id' => $review->reviewer_id,
                'approver_id' => $review->approver_id,
                'executed_at' => now()->toDateTimeString(),
            ];
            $this->dispose($application, (object) $receipt);
            DB::table('retention_disposal_receipts')->insert($receipt);
            DB::table('retention_events')->insert([
                'retention_review_id' => $reviewId, 'actor_id' => $actor->id, 'event' => 'disposed', 'created_at' => now(),
            ]);

            return (object) $receipt;
        });

        if ($replicate) {
            try {
                $this->ledger->replicate($receipt);
            } catch (RuntimeException $exception) {
                abort(503, $exception->getMessage());
            }
        }
    }

    public function replay(stdClass $receipt): void
    {
        abort_unless(match ($receipt->classification) {
            'approved' => $receipt->method === 'anonymize' && $receipt->beneficiary_id !== null,
            'declined', 'withdrawn', 'incomplete' => $receipt->method === 'delete' && $receipt->beneficiary_id === null,
            default => false,
        }, 422);

        DB::transaction(function () use ($receipt): void {
            DB::table('retention_reviews')->where('beneficiary_application_id', $receipt->application_id)->lockForUpdate()->first();
            $application = DB::table('beneficiary_applications')->lockForUpdate()->find($receipt->application_id);
            if ($application !== null && $application->reference === $receipt->application_reference) {
                abort_unless($application->beneficiary_id === $receipt->beneficiary_id, 409);
                $this->dispose($application, $receipt);
                DB::table('retention_events')->insert([
                    'retention_review_id' => $receipt->review_id, 'actor_id' => null, 'event' => 'disposal_reapplied', 'created_at' => now(),
                ]);
            }

            DB::table('retention_disposal_receipts')->insertOrIgnore(RetentionReceiptLedger::fields($receipt));
        });
    }

    private function dispose(stdClass $application, stdClass $receipt): void
    {
        if ($receipt->method === 'anonymize') {
            $beneficiary = DB::table('beneficiaries')->lockForUpdate()->find($application->beneficiary_id);
            abort_unless($beneficiary, 409);
            $photo = $beneficiary->photo_path;
            if ($photo && str_starts_with($photo, 'beneficiary-photos/')) {
                $disk = Storage::disk('local');
                abort_unless(! $disk->exists($photo) || $disk->delete($photo), 500, 'Unable to remove the legacy profile photo.');
            }

            DB::table('beneficiary_profile_photos')->where('beneficiary_id', $beneficiary->id)->delete();
            DB::table('assistance_transactions')->where('beneficiary_id', $beneficiary->id)
                ->update(['notes' => null, 'item_name' => 'Redacted']);
            DB::table('beneficiaries')->where('id', $beneficiary->id)->update([
                'beneficiary_id' => 'disposed-'.$receipt->application_reference,
                'full_name' => 'Anonymized beneficiary',
                'birthdate' => null,
                'address' => null,
                'guardian_name' => null,
                'guardian_contact' => null,
                'school' => null,
                'grade_level' => null,
                'photo_path' => null,
                'nfc_uid' => null,
                'caseworker_id' => null,
                'status' => 'inactive',
                'deleted_at' => $receipt->executed_at,
                'retention_disposed_at' => $receipt->executed_at,
            ]);
        }

        DB::table('ppi_household_applications')->where('beneficiary_application_id', $application->id)->delete();
        DB::table('beneficiary_applications')->where('id', $application->id)->delete();
    }
}
