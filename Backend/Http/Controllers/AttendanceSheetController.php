<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttendance;
use App\Models\AssistanceTransaction;
use App\Models\Beneficiary;
use App\Models\ProgramActivity;
use App\Support\NfcCardUid;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceSheetController extends Controller
{
    public function wlaCheckIns(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);
        Gate::authorize('viewAny', Beneficiary::class);

        $session = ProgramActivity::query()
            ->where('wla_session_date', now('Asia/Manila')->toDateString())->first();
        $checkIns = $session ? $session->attendances()->visibleTo($request->user())
            ->when($session->attendance_closed_at !== null, fn ($query) => $query->whereIn(
                'beneficiary_id',
                DB::table('activity_attendance_sheet_entries')->where('program_activity_id', $session->id)
                    ->where('status', 'present')->select('beneficiary_id'),
            ))
            ->whereNotIn('beneficiary_id', DB::table('activity_attendance_sheet_entries')
                ->where('program_activity_id', $session->id)->where('status', '!=', 'present')->select('beneficiary_id'))
            ->with('beneficiary:id,full_name,beneficiary_id')
            ->latest('checked_in_at')->orderByDesc('id')->get()
            ->map(fn (ActivityAttendance $row) => [
                'id' => $row->beneficiary_id,
                'name' => $row->beneficiary->full_name,
                'reference' => $row->beneficiary->beneficiary_id,
                'time' => $row->checked_in_at->toISOString(),
                'source' => $row->source,
            ]) : [];

        return response()->json($checkIns)->header('Cache-Control', 'private, no-store');
    }

    public function wlaCardLookup(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);
        Gate::authorize('viewAny', Beneficiary::class);

        $value = $request->validate(['uid' => ['required', 'string', 'max:64']])['uid'];
        $uid = validator(['nfc_uid' => NfcCardUid::normalize($value)], [
            'nfc_uid' => NfcCardUid::formatRules(),
        ], NfcCardUid::messages())->validate()['nfc_uid'];
        $person = Beneficiary::query()->visibleTo($request->user())
            ->where('status', 'active')->where('nfc_uid', $uid)
            ->whereDate('registered_at', '<=', now('Asia/Manila')->toDateString())
            ->first(['id', 'full_name', 'beneficiary_id']);

        return response()->json(['person' => $person ? [
            'id' => $person->id,
            'name' => $person->full_name,
            'reference' => $person->beneficiary_id,
        ] : null])->header('Cache-Control', 'private, no-store');
    }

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

    public function details(Request $request, ProgramActivity $activity): JsonResponse
    {
        Gate::authorize('view', $activity);

        $closed = $activity->attendance_closed_at !== null;
        $presentIds = $closed
            ? DB::table('activity_attendance_sheet_entries')->where('program_activity_id', $activity->id)->where('status', 'present')
            : $activity->attendances()->getQuery();

        $present = Beneficiary::withTrashed()->visibleTo($request->user())
            ->whereIn('id', $presentIds->select('beneficiary_id'))
            ->orderBy('full_name')->orderBy('id')
            ->paginate(25, ['id', 'full_name', 'beneficiary_id'])
            ->through(fn (Beneficiary $person) => [
                'id' => $person->id,
                'name' => $person->full_name,
                'reference' => $person->beneficiary_id,
            ]);

        return response()->json([
            'date' => $activity->activity_date->toDateString(),
            'location' => $activity->location,
            'description' => $activity->description,
            'status' => $closed ? 'Finalized' : ($activity->archived_at ? 'Archived' : ($activity->attendance_check_in_paused ? 'Check-in paused' : 'Check-in open')),
            'canRename' => ! $activity->archived_at && Gate::allows('update', $activity),
            'present' => $present,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function rename(Request $request, ProgramActivity $activity): JsonResponse
    {
        Gate::authorize('update', $activity);
        $validated = $request->validate(['title' => ['required', 'string', 'max:255']]);

        abort_if($activity->archived_at, 409, 'Archived activities cannot be renamed.');

        $activity->update(['title' => $validated['title']]);

        return response()->json(['title' => $activity->title]);
    }

    public function history(Request $request, string $beneficiaryId): JsonResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);
        $beneficiary = Beneficiary::withTrashed()->visibleTo($request->user())->findOrFail($beneficiaryId);
        Gate::authorize('view', $beneficiary);
        $checkIns = ActivityAttendance::query()->visibleTo($request->user())
            ->where('beneficiary_id', $beneficiary->id)->with(['activity:id,title,activity_date,location', 'recorder:id,name'])
            ->latest('checked_in_at')->limit(30)->get()->map(fn ($row) => [
                'id' => $row->id,
                'activity' => $row->activity->title,
                'date' => $row->activity->activity_date->toDateString(),
                'location' => $row->activity->location,
                'time' => $row->checked_in_at->toISOString(),
                'source' => $row->source,
                'staff' => $row->recorder?->name,
            ]);
        $statuses = DB::table('activity_attendance_sheet_entries as sheet')
            ->join('program_activities as activity', 'activity.id', '=', 'sheet.program_activity_id')
            ->leftJoin('users as staff', 'staff.id', '=', 'sheet.corrected_by')
            ->where('sheet.beneficiary_id', $beneficiary->id)->orderByDesc('activity.activity_date')
            ->limit(30)->get([
                'activity.id', 'activity.title', 'activity.activity_date', 'activity.location',
                'sheet.status', 'sheet.corrected_at', 'staff.name as staff',
            ]);

        $assistance = AssistanceTransaction::query()->visibleTo($request->user())
            ->where('beneficiary_id', $beneficiary->id)->latest('released_at')->orderByDesc('id')
            ->limit(10)->get(['id', 'item_name', 'category', 'quantity', 'released_at'])
            ->map(fn (AssistanceTransaction $release) => [
                'id' => $release->id,
                'item' => $release->item_name,
                'category' => $release->category,
                'quantity' => $release->quantity,
                'releasedAt' => $release->released_at->toISOString(),
            ]);

        return response()->json([
            'profile' => [
                'photoUrl' => $beneficiary->photo_path ? route('beneficiaries.photo', $beneficiary, absolute: false) : null,
                'status' => ucfirst($beneficiary->status),
                'registeredOn' => $beneficiary->registered_at?->format('M j, Y'),
                'caseworker' => $beneficiary->caseworker?->name,
                'assistanceUrl' => route('beneficiaries.show', [$beneficiary, 'tab' => 'assistance'], absolute: false),
            ],
            'checkIns' => $checkIns,
            'statuses' => $statuses,
            'assistance' => $assistance,
        ])
            ->header('Cache-Control', 'private, no-store');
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
        $this->finalizeSheet($activity, false);

        return redirect()->route('attendance.sheet', $activity)->with('success', 'Attendance closed.');
    }

    public function finalizeWla(ProgramActivity $activity): JsonResponse
    {
        Gate::authorize('closeAttendance', $activity);
        $this->finalizeSheet($activity, true);

        return response()->json(['closed' => true]);
    }

    private function finalizeSheet(ProgramActivity $activity, bool $markAbsences): void
    {
        DB::transaction(function () use ($activity, $markAbsences): void {
            $activity = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            if ($activity->attendance_closed_at !== null) {
                return;
            }
            abort_if($markAbsences && $activity->archived_at !== null, 409, 'This activity is archived.');

            $roster = DB::table('beneficiaries')
                ->leftJoin('activity_attendances as checkin', function (JoinClause $join) use ($activity): void {
                    $join->on('checkin.beneficiary_id', 'beneficiaries.id')
                        ->where('checkin.program_activity_id', $activity->id);
                })
                ->where(function ($query) use ($activity, $markAbsences): void {
                    $query->where(function ($active) use ($activity, $markAbsences): void {
                        $active->whereNull('beneficiaries.deleted_at')->where('beneficiaries.status', 'active');
                        if ($markAbsences) {
                            $active->where('beneficiaries.registered_at', '<=', $activity->activity_date->toDateString());
                        }
                    })->orWhereNotNull('checkin.id');
                })
                ->whereNotExists(function ($query) use ($activity): void {
                    $query->from('activity_attendance_sheet_entries as saved')
                        ->where('saved.program_activity_id', $activity->id)
                        ->whereColumn('saved.beneficiary_id', 'beneficiaries.id');
                })
                ->selectRaw("? as program_activity_id, beneficiaries.id, case when checkin.id is null then ? else 'present' end",
                    [$activity->id, $markAbsences ? 'absent' : 'pending']);

            DB::table('activity_attendance_sheet_entries')->insertUsing(
                ['program_activity_id', 'beneficiary_id', 'status'],
                $roster,
            );
            $activity->attendance_closed_at = now('UTC');
            $activity->save();
        });

    }

    public function wlaMark(Request $request, ProgramActivity $activity, string $beneficiaryId): RedirectResponse|JsonResponse
    {
        Gate::authorize('recordAttendance', $activity);
        $validated = $request->validate([
            'status' => ['required', 'in:present,absent,pending'],
            'expected' => ['required', 'in:present,absent,pending'],
            'status_version' => ['nullable', 'date'],
        ]);

        return DB::transaction(function () use ($request, $activity, $beneficiaryId, $validated): RedirectResponse|JsonResponse {
            $activity = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_unless($activity->wla_session_date !== null, 404);
            abort_if($activity->archived_at || $activity->wla_session_date > now('Asia/Manila')->toDateString(), 409, 'This date cannot be edited.');
            if ($activity->attendance_closed_at !== null) {
                return $this->update($request, $activity, $beneficiaryId);
            }

            $person = Beneficiary::query()->visibleTo($request->user())->lockForUpdate()->findOrFail($beneficiaryId);
            Gate::authorize('view', $person);
            abort_if($activity->attendance_check_in_paused || $person->status !== 'active' || ! $person->registered_at
                || $person->registered_at->toDateString() > $activity->wla_session_date, 409, 'This attendance cell is unavailable.');

            $keys = ['program_activity_id' => $activity->id, 'beneficiary_id' => $person->id];
            $entry = DB::table('activity_attendance_sheet_entries')->where($keys)->first();
            $current = $entry?->status ?? ($activity->attendances()->where('beneficiary_id', $person->id)->exists() ? 'present' : 'pending');
            abort_if($current !== $validated['expected'] || (string) $entry?->corrected_at !== (string) ($validated['status_version'] ?? ''), 409, 'Attendance changed. Refresh and try again.');
            DB::table('activity_attendance_sheet_entries')->updateOrInsert($keys, [
                'status' => $validated['status'],
                'corrected_by' => $request->user()->id,
                'corrected_at' => now('UTC'),
            ]);

            return response()->json(['status' => $validated['status']]);
        });
    }

    public function update(Request $request, ProgramActivity $activity, string $beneficiaryId): RedirectResponse|JsonResponse
    {
        Gate::authorize('recordAttendance', $activity);
        $beneficiary = Beneficiary::withTrashed()->visibleTo($request->user())->findOrFail($beneficiaryId);
        Gate::authorize('view', $beneficiary);
        abort_unless($activity->attendance_closed_at !== null, 409);
        $validated = $request->validate([
            'status' => ['required', 'in:present,absent,pending'],
            'expected' => ['required_with:status_version', 'in:present,absent,pending'],
            'status_version' => ['nullable', 'date'],
        ]);
        $entry = DB::table('activity_attendance_sheet_entries')
            ->where('program_activity_id', $activity->id)->where('beneficiary_id', $beneficiary->id);
        if ($request->expectsJson()) {
            return DB::transaction(function () use ($request, $entry, $validated): JsonResponse {
                $current = (clone $entry)->lockForUpdate()->first();
                abort_unless($current, 404);
                abort_if($current->status !== ($validated['expected'] ?? null)
                    || (string) $current->corrected_at !== (string) ($validated['status_version'] ?? ''), 409, 'Attendance changed. Refresh and try again.');

                if ($current->status !== $validated['status']) {
                    $entry->update([
                        'status' => $validated['status'],
                        'corrected_by' => $request->user()->id,
                        'corrected_at' => now('UTC'),
                    ]);
                }

                return response()->json(['status' => $validated['status'], 'version' => $entry->value('corrected_at')]);
            });
        }

        abort_unless($entry->exists(), 404);

        $entry->where('status', '!=', $validated['status'])->update([
            'status' => $validated['status'],
            'corrected_by' => $request->user()->id,
            'corrected_at' => now('UTC'),
        ]);

        return back()->with('success', 'Attendance status saved.');
    }
}
