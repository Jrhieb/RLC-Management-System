<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Support\NfcCardUid;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ang NFC lookup endpoint — hanapin ang beneficiary sa scanned UID.
 *
 * Para saan: preview bago mag-check-in, scoped sa authorized staff.
 */
class NfcLookupController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Beneficiary::class);

        return view('nfc.lookup');
    }

    public function lookup(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', Beneficiary::class);

        $request->validate([
            'nfc_uid' => ['required', 'string', 'max:64'],
        ]);

        return redirect()->route('beneficiaries.show', $this->activeBeneficiaryForCard($request, $request->input('nfc_uid')));
    }

    /**
     * Ang tap ng card mula sa phone — binubuksan ang profile; attendance ay POST pa rin para hindi basta makapag-record ang link.
     */
    public function show(Request $request, string $uid): RedirectResponse
    {
        Gate::authorize('viewAny', Beneficiary::class);

        $beneficiary = $this->activeBeneficiaryForCard($request, $uid);

        return redirect()
            ->route('beneficiaries.show', $beneficiary)
            ->with('nfc_card_uid', $beneficiary->nfc_uid);
    }

    private function activeBeneficiaryForCard(Request $request, string $rawUid): Beneficiary
    {
        $uid = NfcCardUid::normalize($rawUid);
        Validator::make(['nfc_uid' => $uid], ['nfc_uid' => NfcCardUid::formatRules()], NfcCardUid::messages())->validate();

        $beneficiary = Beneficiary::query()
            ->visibleTo($request->user())
            ->where('nfc_uid', $uid)
            ->where('status', 'active')
            ->first();

        if (! $beneficiary) {
            throw ValidationException::withMessages([
                'nfc_uid' => 'No active beneficiary is linked to this card UID.',
            ]);
        }

        Gate::authorize('view', $beneficiary);

        return $beneficiary;
    }
}
