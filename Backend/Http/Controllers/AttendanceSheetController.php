<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceSheetController extends Controller
{
    public function show(Request $request, ProgramActivity $activity): View
    {
        Gate::authorize('view', $activity);
        $search = trim($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '');
        $closed = $activity->attendance_closed_at !== null;
        $query = Beneficiary::withTrashed()->visibleTo($request->user())
            ->leftJoin('activity_attendances as checkin', function (JoinClause $join) use ($activity): void {
                $join->on('checkin.beneficiary_id', 'beneficiaries.id')
                    ->where('checkin.program_activity_id', $activity->id);
            });

        if ($closed) {
            $query->join('activity_attendance_sheet_entries as sheet', function (JoinClause $join) use ($activity): void {
                $join->on('sheet.beneficiary_id', 'beneficiaries.id')
                    ->where('sheet.program_activity_id', $activity->id);
            });
            $status = 'sheet.status';
        } else {
            $query->where(function ($query): void {
                $query->where(fn ($active) => $active->whereNull('beneficiaries.deleted_at')
                    ->where('beneficiaries.status', 'active'))->orWhereNotNull('checkin.id');
            });
            $status = "case when checkin.id is null then 'pending' else 'present' end";
        }

        $totals = (clone $query)->toBase()->selectRaw("$status as attendance_status, count(*) as total")
            ->groupByRaw($status)->pluck('total', 'attendance_status');
        $rows = $query->when($search !== '', fn ($query) => $query->whereIn(
            'beneficiaries.id',
            Beneficiary::withTrashed()->matchingSearch($search)->select('id'),
        ))
            ->orderBy('beneficiaries.full_name')->orderBy('beneficiaries.id')
            ->select('beneficiaries.id', 'beneficiaries.full_name', 'beneficiaries.beneficiary_id', 'beneficiaries.deleted_at', 'checkin.checked_in_at')
            ->selectRaw("$status as attendance_status")
            ->paginate(25)->withQueryString();

        return view('activities.attendance-sheet', compact('activity', 'closed', 'search', 'totals', 'rows'));
    }

    public function updateScanning(Request $request, ProgramActivity $activity): RedirectResponse
    {
        Gate::authorize('closeAttendance', $activity);
        $open = $request->validate(['open' => ['required', 'boolean']])['open'];

        DB::transaction(function () use ($activity, $open): void {
            $activity = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_if($activity->attendance_closed_at !== null, 409, 'Attendance has already been finalized.');
            $activity->attendance_check_in_paused = ! $open;
            $activity->save();
        });

        return back()->with('success', $open ? 'Attendance scanning opened.' : 'Attendance scanning closed.');
    }

    public function close(ProgramActivity $activity): RedirectResponse
    {
        Gate::authorize('closeAttendance', $activity);

        DB::transaction(function () use ($activity): void {
            $activity = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            if ($activity->attendance_closed_at !== null) {
                return;
            }

            $roster = DB::table('beneficiaries')
                ->leftJoin('activity_attendances as checkin', function (JoinClause $join) use ($activity): void {
                    $join->on('checkin.beneficiary_id', 'beneficiaries.id')
                        ->where('checkin.program_activity_id', $activity->id);
                })
                ->where(function ($query): void {
                    $query->where(fn ($active) => $active->whereNull('beneficiaries.deleted_at')
                        ->where('beneficiaries.status', 'active'))->orWhereNotNull('checkin.id');
                })
                ->selectRaw("? as program_activity_id, beneficiaries.id, case when checkin.id is null then 'absent' else 'present' end", [$activity->id]);

            DB::table('activity_attendance_sheet_entries')->insertUsing(
                ['program_activity_id', 'beneficiary_id', 'status'],
                $roster,
            );
            $activity->attendance_closed_at = now('UTC');
            $activity->save();
        });

        return redirect()->route('attendance.sheet', $activity)->with('success', 'Attendance closed.');
    }

    public function update(Request $request, ProgramActivity $activity, string $beneficiaryId): RedirectResponse
    {
        Gate::authorize('recordAttendance', $activity);
        $beneficiary = Beneficiary::withTrashed()->visibleTo($request->user())->findOrFail($beneficiaryId);
        Gate::authorize('view', $beneficiary);
        abort_unless($activity->attendance_closed_at !== null, 409);
        $validated = $request->validate(['status' => ['required', 'in:present,absent']]);
        $entry = DB::table('activity_attendance_sheet_entries')
            ->where('program_activity_id', $activity->id)->where('beneficiary_id', $beneficiary->id);
        abort_unless($entry->exists(), 404);

        $entry->where('status', '!=', $validated['status'])->update([
            'status' => $validated['status'],
            'corrected_by' => $request->user()->id,
            'corrected_at' => now('UTC'),
        ]);

        return back()->with('success', 'Attendance status saved.');
    }
}
