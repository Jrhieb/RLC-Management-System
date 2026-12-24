<?php

namespace App\Services;

use App\Enums\PpiApplicationStatus;
use App\Jobs\DeliverPpiGuardianNotice;
use App\Mail\ApplicationNoticeMail;
use App\Mail\BrevoDeliveryException;
use App\Models\BeneficiaryApplication;
use App\Models\PpiGuardianNotice;
use App\Models\PpiHouseholdApplication;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ang taga-deliver ng PPI result notices sa guardian — email o SMS, may rate limits.
 *
 * Para saan: i-claim ang notice bago send, para hindi ma-double kapag nag-retry.
 */
class PpiGuardianResultDelivery
{
    public function __construct(private BrevoSmsService $sms) {}

    /** @return array<string, string> */
    public static function preferences(): array
    {
        $choices = [];
        if (filled(config('mail.mailers.brevo.key')) && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
            $choices['email'] = 'Email';
        }
        if (PpiScorecardResolver::staging()) {
            return $choices;
        }
        if (config('services.brevo.sms_enabled') === true && filled(config('services.brevo.sms_key'))
            && preg_match('/^[A-Za-z][A-Za-z0-9]{0,10}$/D', (string) config('services.brevo.sms_sender'))
            && in_array('63', config('services.brevo.sms_country_codes', []), true)
            && (int) config('services.brevo.sms_daily_limit') > 0) {
            $choices['sms'] = 'SMS';
        }
        if (isset($choices['sms'], $choices['email'])) {
            $choices['both'] = 'Email and SMS';
        }

        return $choices + ['phone' => 'Phone follow-up'];
    }

    public static function smsRecipient(string $number): string
    {
        $phone = PhoneNumber::normalize($number);
        if (! collect(config('services.brevo.sms_country_codes', []))->contains(
            fn ($prefix): bool => preg_match('/^[1-9][0-9]{0,2}$/D', (string) $prefix) && str_starts_with($phone, '+'.$prefix),
        )) {
            throw ValidationException::withMessages(['contact_number' => 'Enter a mobile number in a supported country.']);
        }

        return $phone;
    }

    public function record(PpiHouseholdApplication $application, string $kind, ?int $appointmentId = null): void
    {
        if ($application->trashed() || $application->status === PpiApplicationStatus::DidNotPassScreening) {
            return;
        }
        if ($appointmentId !== null) {
            PpiGuardianNotice::where('ppi_household_application_id', $application->id)
                ->whereNotNull('appointment_id')->whereIn('status', ['pending', 'failed', 'call_needed'])
                ->where('event_key', '!=', $kind.':'.$appointmentId)->update(['status' => 'superseded']);
        }
        $preference = $application->contact_preference ?? ($application->email ? 'email' : 'phone');
        foreach ($preference === 'both' ? ['email', 'sms'] : [$preference] as $channel) {
            $notice = PpiGuardianNotice::firstOrCreate([
                'ppi_household_application_id' => $application->id,
                'event_key' => $kind.($appointmentId ? ':'.$appointmentId : ''),
                'channel' => $channel,
            ], [
                'kind' => $kind, 'appointment_id' => $appointmentId,
                'status' => $channel === 'phone' ? 'call_needed' : 'pending',
            ]);
            if ($notice->wasRecentlyCreated && $channel !== 'phone') {
                $this->enqueue($notice->id);
            }
        }
    }

    public function enqueue(int $id): void
    {
        // Hintayin muna ang commit para available na ang notice kapag ni-load ito ng queue worker.
        DB::afterCommit(function () use ($id): void {
            try {
                DeliverPpiGuardianNotice::dispatch($id);
            } catch (Throwable) {
                Log::warning('Guardian notice awaits queue recovery.', ['notice_id' => $id]);
            }
        });
    }

    public function deliver(int $id): void
    {
        if (PpiGuardianNotice::whereKey($id)->where('status', 'pending')->update(['status' => 'sending']) !== 1) {
            return;
        }
        $notice = PpiGuardianNotice::findOrFail($id);
        DB::transaction(function () use ($notice): void {
            $application = PpiHouseholdApplication::find($notice->ppi_household_application_id);
            if ($notice->appointment_id && $application?->beneficiary_application_id) {
                // Keep the current appointment stable until the provider has answered.
                BeneficiaryApplication::whereKey($application->beneficiary_application_id)->lockForUpdate()->first();
            }
            $this->sendCurrent($notice, $application);
        });
    }

    private function sendCurrent(PpiGuardianNotice $notice, ?PpiHouseholdApplication $application): void
    {
        $appointment = $notice->appointment_id ? DB::table('application_appointments')->find($notice->appointment_id) : null;
        if (! $application || $application->status === PpiApplicationStatus::DidNotPassScreening
            || ($notice->appointment_id && ! $appointment)
            || ($appointment && ($this->hasNewerAppointmentNotice($notice)
                || ($notice->kind !== 'cancelled' && ($appointment->cancelled_at || Carbon::parse($appointment->scheduled_at, 'UTC')->isPast()))))) {
            $notice->update(['status' => 'superseded']);

            return;
        }
        if (PpiScorecardResolver::staging()
            && ($notice->channel !== 'email' || ! PpiScorecardResolver::allowsStagingEmail($application->email))) {
            $notice->update(['status' => 'failed']);

            return;
        }
        $subject = match ($notice->kind) {
            'receipt' => 'Application received',
            'scheduled' => 'Intake appointment confirmed',
            'rescheduled' => 'Intake appointment rescheduled',
            'cancelled' => 'Intake appointment cancelled',
        };
        $message = 'RLCP received your application for review. Please keep your reference. Our team will contact you about the next steps.';
        if ($appointment) {
            $time = Carbon::parse($appointment->scheduled_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y, g:i A').' PHT';
            $message = $subject.'. '.$time.'. '.$appointment->location_or_method.'.';
            if (blank(config('ppi.office_contact'))) {
                $notice->update(['status' => 'failed']);

                return;
            }
        }
        if ($contact = config('ppi.office_contact')) {
            $message .= ' RLCP office: '.$contact;
        }
        try {
            if (! isset(self::preferences()[$notice->channel])) {
                $notice->update(['status' => 'failed']);

                return;
            }
            if ($notice->channel === 'sms') {
                $phone = self::smsRecipient($application->contact_number);
                $this->reserveSms($phone);
                $this->sms->sendMessage($phone, $message.' Reference: '.$application->reference);
            } else {
                $sent = Mail::mailer('brevo')->to($application->email)->send(new ApplicationNoticeMail($subject, $message, $application->reference));
                if (! $sent?->getMessageId()) {
                    $notice->update(['status' => 'uncertain']);

                    return;
                }
            }
            $notice->update(['status' => 'accepted']);
        } catch (BrevoDeliveryException $exception) {
            $notice->update(['status' => $exception->safeToRetry ? 'failed' : 'uncertain']);
        } catch (Throwable) {
            $notice->update(['status' => 'uncertain']);
        }
    }

    private function hasNewerAppointmentNotice(PpiGuardianNotice $notice): bool
    {
        return PpiGuardianNotice::where('ppi_household_application_id', $notice->ppi_household_application_id)
            ->where('channel', $notice->channel)->whereNotNull('appointment_id')->where('id', '>', $notice->id)->exists();
    }

    private function reserveSms(string $phone): void
    {
        $reserved = Cache::lock('phone-verification-budget', 10)->get(function () use ($phone): bool {
            $phoneKey = 'sms-phone-day:'.hash('sha256', $phone);
            $globalKey = 'sms-global-day';
            $limit = (int) config('services.brevo.sms_daily_limit');
            if ($limit <= 0 || RateLimiter::tooManyAttempts($phoneKey, 5) || RateLimiter::tooManyAttempts($globalKey, $limit)) {
                return false;
            }

            RateLimiter::hit($phoneKey, 86400);
            RateLimiter::hit($globalKey, 86400);

            return true;
        });

        if ($reserved !== true) {
            throw new BrevoDeliveryException(true);
        }
    }
}
