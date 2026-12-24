<?php

namespace App\Http\Controllers;

use App\Models\BeneficiaryApplication;
use App\Models\User;
use App\Services\ApplicationEmailService;
use App\Services\PpiGuardianResultDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Ang send endpoint ng application email — shared mail workflow ang gamit.
 *
 * Para saan: may record ang bawat email at may error handling kung fail ang delivery.
 */
class ApplicationEmailController extends Controller
{
    public function appointment(Request $request, BeneficiaryApplication $application): RedirectResponse
    {
        Gate::authorize('view', $application);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'action' => ['nullable', 'in:schedule,reschedule,cancel'],
            'appointment_id' => ['nullable', 'integer', 'required_if:action,reschedule,cancel'],
            'scheduled_at' => ['exclude_if:action,cancel', 'required', 'date_format:Y-m-d\TH:i'],
            'location_or_method' => ['exclude_if:action,cancel', 'required', 'string', 'max:255'],
            'instructions' => ['exclude_if:action,cancel', 'required', 'string', 'max:3000'],
            'confirmed' => ['accepted'],
        ]);
        DB::transaction(function () use ($application, $request, $data): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('view', $record);
            $ppi = $record->ppiApplication;
            $action = $data['action'] ?? 'schedule';
            if ($ppi) {
                abort_unless($actor->isEligibleCaseworker() && (int) $record->assigned_caseworker_id === $actor->id, 403);
                abort_unless(in_array($record->status, ['for_assessment', 'needs_information'], true), 409);
            } else {
                abort_unless($action === 'schedule', 409);
            }
            if ($action === 'cancel' && DB::table('application_appointments')->where('beneficiary_application_id', $record->id)
                ->where('id', $data['appointment_id'])->where('cancellation_key', $data['request_key'])->exists()) {
                return;
            }
            $existing = DB::table('application_appointments')->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless($existing->beneficiary_application_id === $record->id, 409);

                return;
            }
            if ($ppi) {
                $active = DB::table('application_appointments')->where('beneficiary_application_id', $record->id)
                    ->whereNull('cancelled_at')->latest('id')->first();
                abort_if($action === 'schedule' && $active, 409);
                if ($action !== 'schedule') {
                    abort_unless($active && $active->id === (int) $data['appointment_id'], 409);
                    DB::table('application_appointments')->where('id', $active->id)->update(['cancelled_at' => now(), 'cancellation_key' => $action === 'cancel' ? $data['request_key'] : null, 'updated_at' => now()]);
                    if ($action === 'cancel') {
                        app(PpiGuardianResultDelivery::class)->record($ppi, 'cancelled', $active->id);
                        DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $record->id, 'actor_id' => $actor->id,
                            'event' => 'appointment_cancelled', 'status' => $record->status, 'created_at' => now()]);

                        return;
                    }
                }
            }
            $scheduled = Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], 'Asia/Manila');
            if ($ppi && $scheduled->isPast()) {
                throw ValidationException::withMessages(['scheduled_at' => 'Choose a future appointment time.']);
            }
            $id = DB::table('application_appointments')->insertGetId([
                'beneficiary_application_id' => $record->id, 'actor_id' => $actor->id,
                'request_key' => $data['request_key'], 'scheduled_at' => $scheduled->copy()->utc(),
                'location_or_method' => $data['location_or_method'], 'instructions' => $data['instructions'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $record->id, 'actor_id' => $actor->id, 'event' => $action === 'reschedule' ? 'appointment_rescheduled' : 'appointment_confirmed', 'status' => $record->status, 'created_at' => now()]);
            if ($ppi) {
                app(PpiGuardianResultDelivery::class)->record($ppi, $action === 'reschedule' ? 'rescheduled' : 'scheduled', $id);

                return;
            }
            $message = 'Your assessment appointment is confirmed for '.$scheduled->format('M j, Y, g:i A').' (Philippine time).'."\n\n".$data['location_or_method']."\n\n".$data['instructions'];
            app(ApplicationEmailService::class)->record($record, 'appointment:'.$id, 'appointment', 'Assessment appointment', $message, $actor->id);
        }, attempts: 3);

        return back()->with('status', 'Appointment updated.')->with('application_section', 'appointment');
    }

    public function retry(Request $request, BeneficiaryApplication $application, int $email): RedirectResponse
    {
        Gate::authorize('view', $application);
        $claimed = DB::transaction(function () use ($application, $request, $email): bool {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('view', $record);
            $changed = DB::table('application_emails')->where('beneficiary_application_id', $record->id)->where('id', $email)->where('status', 'failed')->update(['status' => 'pending', 'updated_at' => now()]);
            if ($changed) {
                DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $record->id, 'actor_id' => $actor->id, 'event' => 'email_retry_requested', 'status' => $record->status, 'created_at' => now()]);
            }

            return (bool) $changed;
        });
        abort_unless($claimed, 409);
        app(ApplicationEmailService::class)->deliver($email);

        return back()->with('status', 'Email retry attempted. Check its status below.')->with('application_section', 'email');
    }

    public function confirmReceipt(Request $request, BeneficiaryApplication $application, int $email): RedirectResponse
    {
        Gate::authorize('view', $application);
        $request->validate(['recipient_confirmed' => ['accepted']]);
        DB::transaction(function () use ($application, $request, $email): void {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('view', $record);
            $updated = DB::table('application_emails')->where('beneficiary_application_id', $record->id)->where('id', $email)->where('status', 'accepted')->whereNull('delivery_confirmed_at')->update(['delivery_confirmed_at' => now(), 'updated_at' => now()]);
            abort_unless($updated, 409);
            DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $record->id, 'actor_id' => $actor->id, 'event' => 'email_receipt_confirmed', 'status' => $record->status, 'created_at' => now()]);
        });

        return back()->with('status', 'Recipient-reported receipt recorded.')->with('application_section', 'email');
    }
}
