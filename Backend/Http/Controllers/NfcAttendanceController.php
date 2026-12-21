<?php

namespace App\Http\Controllers;

use App\Http\Responses\AttendanceCheckInResponse;
use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Support\NfcCardUid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Ang NFC check-in endpoint — UID -> beneficiary -> attendance record.
 *
 * Paano: may duplicate protection per activity-beneficiary pair; 'yung UID, normalized muna.
 */
class NfcAttendanceController extends Controller
{
    public function store(Request $request, ProgramActivity $activity): RedirectResponse|JsonResponse
    {
        Gate::authorize('recordAttendance', $activity);

        $request->validate([
            'nfc_uid' => ['required', 'string', 'max:64'],
            'scan_method' => ['sometimes', 'in:phone,reader'],
        ]);

        $request->merge(['nfc_uid' => NfcCardUid::normalize($request->input('nfc_uid'))]);

        $validated = $request->validate([
            'nfc_uid' => NfcCardUid::formatRules(),
        ], NfcCardUid::messages());

        [$beneficiary, $attendance, $restored] = DB::transaction(function () use ($validated, $request, $activity) {
            $activity->ensureAttendanceOpenForRecording('nfc_uid');

            $beneficiary = Beneficiary::withTrashed()->where('nfc_uid', $validated['nfc_uid'])
                ->visibleTo($request->user())
                ->lockForUpdate()->first();

            if (! $beneficiary) {
                throw ValidationException::withMessages(['nfc_uid' => 'No beneficiary is linked to this card UID.']);
            }

            if ($beneficiary->trashed() || $beneficiary->status !== 'active') {
                throw ValidationException::withMessages(['nfc_uid' => 'This beneficiary is inactive or archived and cannot be checked in.']);
            }

            Gate::authorize('view', $beneficiary);

            $attendance = ActivityAttendance::query()->firstOrCreate(
                ['program_activity_id' => $activity->id, 'beneficiary_id' => $beneficiary->id],
                ['checked_in_at' => now('UTC'), 'source' => $request->input('scan_method') === 'phone' ? 'nfc' : 'nfc_test', 'recorded_by' => $request->user()->id]
            );

            return [$beneficiary, $attendance, $activity->restoreWlaCheckIn($beneficiary->id, $request->user()->id)];
        });

        if ($request->expectsJson()) {
            return AttendanceCheckInResponse::make($attendance, $beneficiary, $activity, $attendance->wasRecentlyCreated || $restored, $request->has('scan_method'));
        }

        return redirect()
            ->route('activities.show', $activity)
            ->with('success', $attendance->wasRecentlyCreated
                ? $beneficiary->full_name.' checked in successfully using the test UID.'
                : 'Attendance already recorded for this beneficiary and activity.');
    }
}
