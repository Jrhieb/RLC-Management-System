<?php

namespace App\Http\Responses;

use App\Models\ActivityAttendance;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Ang shared response shape ng attendance check-in — pareho ang feedback kahit new o existing.
 *
 * Para saan: consistent ang UI at hindi ma-double ang check-in message.
 */
class AttendanceCheckInResponse
{
    public static function make(ActivityAttendance $attendance, Beneficiary $beneficiary, ProgramActivity $activity, bool $created, bool $includeProfile = false): JsonResponse
    {
        return response()->json([
            'result' => $created ? 'created' : 'duplicate',
            'message' => $created ? 'Checked in successfully' : 'Already checked in',
            'activity' => ['id' => $activity->id, 'title' => $activity->title],
            'beneficiary' => [
                ...($activity->wla_session_date !== null ? ['id' => $beneficiary->id] : []),
                'full_name' => $beneficiary->full_name,
                'beneficiary_id' => $beneficiary->beneficiary_id,
                'status' => $beneficiary->status,
                ...($includeProfile && Gate::allows('view', $beneficiary) ? ['profile_url' => route('beneficiaries.show', $beneficiary)] : []),
                'photo_url' => $beneficiary->photo_path && Gate::allows('view', $beneficiary)
                    ? route('beneficiaries.photo', $beneficiary) : null,
            ],
            'source' => $attendance->source,
            ...($activity->wla_session_date !== null ? ['checked_in_at_iso' => $attendance->checked_in_at->toISOString()] : []),
            'checked_in_at' => $attendance->checked_in_at->copy()->timezone('Asia/Manila')->format('M d, Y - g:i A'),
        ], $created ? 201 : 200)->header('Cache-Control', 'private, no-store');
    }
}
