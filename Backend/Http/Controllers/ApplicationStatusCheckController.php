<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStage;
use App\Enums\PpiApplicationStatus;
use App\Models\PpiHouseholdApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Ang public na pagtingin ng pamilya sa status ng application nila.
 *
 * Para saan: status at petsa lang ang ipinapakita; walang pangalan, score, o tala ng staff.
 */
class ApplicationStatusCheckController extends Controller
{
    private const ATTEMPTS = 5;

    private const LOCK_SECONDS = 900;

    public function show(): Response
    {
        return $this->page();
    }

    public function check(Request $request): Response
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:64'],
            'contact_last4' => ['required', 'digits:4'],
        ], [
            'reference.required' => 'Enter the reference number.',
            'contact_last4.required' => 'Enter the last 4 digits of the contact number.',
            'contact_last4.digits' => 'Enter exactly 4 digits.',
        ]);
        $reference = strtoupper(trim($data['reference']));

        // Counted per reference as well as per visitor, so the 4 digits cannot be guessed from many connections.
        $key = 'application-status:'.hash('sha256', $reference);
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            throw ValidationException::withMessages(['reference' => 'Too many tries for this reference number. Please try again in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes.']);
        }

        $application = PpiHouseholdApplication::query()->with('beneficiaryApplication')
            ->where(fn ($query) => $query->where('reference', $reference)->orWhere('legacy_reference', $reference))->first();
        $digits = preg_replace('/\D/', '', (string) $application?->contact_number) ?? '';
        if ($application === null || strlen($digits) < 4 || ! hash_equals(substr($digits, -4), $data['contact_last4'])) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            throw ValidationException::withMessages(['reference' => 'No application matches those details. Check both and try again.']);
        }
        RateLimiter::clear($key);

        return $this->page($this->result($application));
    }

    /** @return array{reference: string, title: string, text: string, steps: list<array{label: string, date: string|null, done: bool}>} */
    private function result(PpiHouseholdApplication $application): array
    {
        $case = $application->beneficiaryApplication;
        $stage = $case ? ApplicationStage::fromCase($case) : ApplicationStage::fromIntake($application->status);
        [$title, $text] = match ($stage) {
            ApplicationStage::Submitted => ['Submitted', 'We received your application. Our staff will review it next.'],
            ApplicationStage::InReview, ApplicationStage::ForApproval => ['In review', 'Your application is with our staff. We will contact you if we need more information.'],
            ApplicationStage::NeedsInformation => ['More information needed', 'Our staff need more information to continue. Please contact the RLCP office.'],
            ApplicationStage::Approved => ['Approved', 'Your application was approved. Our staff will contact you about the next steps.'],
            ApplicationStage::Declined, ApplicationStage::Closed => ['Review finished', 'The review of this application is finished. Please contact the RLCP office about the result.'],
        };
        $finished = in_array($stage, [ApplicationStage::Approved, ApplicationStage::Declined, ApplicationStage::Closed], true);
        $reviewedAt = $application->statusEvents()->where('to_status', PpiApplicationStatus::UnderReview->value)->oldest('created_at')->first()?->created_at;
        $date = fn ($value): ?string => $value?->timezone('Asia/Manila')->format('M j, Y');

        return [
            'reference' => $application->reference,
            'title' => $title,
            'text' => $text,
            'steps' => [
                ['label' => 'Submitted', 'date' => $date($application->submitted_at ?? $application->created_at), 'done' => true],
                ['label' => 'In review', 'date' => $date($reviewedAt), 'done' => $stage !== ApplicationStage::Submitted],
                ['label' => 'Decision', 'date' => null, 'done' => $finished],
            ],
        ];
    }

    /** @param array{reference: string, title: string, text: string, steps: list<array{label: string, date: string|null, done: bool}>}|null $result */
    private function page(?array $result = null): Response
    {
        return response()->view('public.application-status', compact('result'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'same-origin');
    }
}
