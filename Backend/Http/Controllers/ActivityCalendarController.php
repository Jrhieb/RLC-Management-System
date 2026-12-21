<?php

namespace App\Http\Controllers;

use App\Models\ProgramActivity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityCalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProgramActivity::class);
        $range = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'archived' => ['sometimes', 'boolean'],
        ]);
        abort_if(CarbonImmutable::parse($range['from'])->addDays(125)->lt($range['to']), 422);

        $activities = ProgramActivity::query()->whereBetween('activity_date', [$range['from'], $range['to']])
            ->withExists('attendances')
            ->addSelect(['attendance_sheet_entries_exists' => DB::table('activity_attendance_sheet_entries')
                ->select('program_activity_id')->whereColumn('program_activity_id', 'program_activities.id')->limit(1)])
            ->when($request->boolean('archived'), fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->orderBy('activity_date')->orderBy('start_time')->orderBy('id')->get();

        return response()->json([
            'canArchive' => $request->user()->isProjectDirector(),
            'activities' => $activities->map(fn (ProgramActivity $activity): array => [
                'id' => $activity->id,
                'title' => $activity->title,
                'date' => $activity->activity_date->toDateString(),
                'startTime' => $activity->start_time ? substr($activity->start_time, 0, 5) : null,
                'endTime' => $activity->end_time ? substr($activity->end_time, 0, 5) : null,
                'area' => $activity->development_area,
                'location' => $activity->location,
                'description' => $activity->description,
                'frequency' => $activity->schedule_frequency,
                'status' => $activity->workflow_status,
                'hasAttendance' => (bool) ($activity->attendances_exists || $activity->attendance_sheet_entries_exists || $activity->attendance_closed_at),
                'url' => route('activities.show', $activity),
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, ?ProgramActivity $activity = null): JsonResponse
    {
        Gate::authorize($activity ? 'update' : 'create', $activity ?? ProgramActivity::class);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'activity_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'development_area' => ['required', Rule::in(['physical', 'cognitive', 'socio_emotional', 'spiritual'])],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'workflow_status' => ['sometimes', 'required', Rule::in(ProgramActivity::WORKFLOW_STATUSES)],
            'frequency' => [$activity ? 'prohibited' : 'nullable', Rule::in(['daily', 'weekly', 'monthly'])],
            'occurrences' => ['nullable', 'required_with:frequency', 'integer', 'min:2', 'max:52'],
            'scope' => ['nullable', Rule::in(['event', 'future'])],
        ]);
        $start = CarbonImmutable::parse($data['activity_date'], 'Asia/Manila');
        $frequency = $data['frequency'] ?? null;
        $scope = $data['scope'] ?? 'event';
        $count = $frequency ? $data['occurrences'] : 1;
        unset($data['frequency'], $data['occurrences'], $data['scope']);

        DB::transaction(function () use ($request, $activity, $data, $start, $frequency, $scope, $count): void {
            if (! $activity) {
                $series = $frequency ? Str::uuid()->toString() : null;
                for ($index = 0; $index < $count; $index++) {
                    $date = match ($frequency) {
                        'daily' => $start->addDays($index),
                        'weekly' => $start->addWeeks($index),
                        'monthly' => $start->addMonthsNoOverflow($index),
                        default => $start,
                    };
                    $record = new ProgramActivity(array_replace($data, ['activity_date' => $date->toDateString()]));
                    $record->forceFill(['created_by' => $request->user()->id, 'schedule_series' => $series, 'schedule_frequency' => $frequency])->save();
                }

                return;
            }

            $current = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $records = collect([$current]);
            if ($scope === 'future' && $current->schedule_series && ! $current->archived_at) {
                $records = ProgramActivity::query()->where('schedule_series', $current->schedule_series)
                    ->where('activity_date', '>=', $current->activity_date->toDateString())
                    ->whereNull('archived_at')->orderBy('id')->lockForUpdate()->get();
            }

            $shift = (int) CarbonImmutable::parse($current->activity_date->toDateString(), 'Asia/Manila')->diffInDays($start);
            foreach ($records as $record) {
                $protected = $record->wla_session_date !== null || $record->hasAttendanceHistory();
                $scheduleChanged = $shift !== 0
                    || (array_key_exists('start_time', $data) && $data['start_time'] !== ($record->start_time ? substr($record->start_time, 0, 5) : null))
                    || (array_key_exists('end_time', $data) && $data['end_time'] !== ($record->end_time ? substr($record->end_time, 0, 5) : null));
                if ($record->archived_at || ($protected && ($scheduleChanged || $scope === 'future'))) {
                    throw ValidationException::withMessages([
                        'activity_date' => 'This edit includes an archived activity or an activity with attendance.',
                    ]);
                }
                $date = CarbonImmutable::parse($record->activity_date->toDateString(), 'Asia/Manila')->addDays($shift);
                $record->update(array_replace($data, ['activity_date' => $date->toDateString()]));
            }
        }, 3);

        return response()->json(['saved' => true], $activity ? 200 : 201);
    }

    public function archive(Request $request, ProgramActivity $activity): JsonResponse
    {
        abort_unless($request->user()->isProjectDirector(), 403);
        $data = $request->validate(['archived' => ['required', 'boolean']]);
        DB::transaction(function () use ($activity, $data): void {
            $record = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            $record->forceFill(['archived_at' => $data['archived'] ? now() : null])->save();
        }, 3);

        return response()->json(['saved' => true]);
    }

    public function status(Request $request, ProgramActivity $activity): JsonResponse
    {
        Gate::authorize('update', $activity);
        $data = $request->validate(['workflow_status' => ['required', Rule::in(ProgramActivity::WORKFLOW_STATUSES)]]);

        DB::transaction(function () use ($activity, $data): void {
            $record = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_if($record->archived_at, 409, 'Restore this activity before changing its status.');
            $record->update($data);
        }, 3);

        return response()->json(['saved' => true]);
    }

    public function destroy(Request $request, ProgramActivity $activity): JsonResponse
    {
        abort_unless($request->user()->isProjectDirector(), 403);

        DB::transaction(function () use ($activity): void {
            $record = ProgramActivity::query()->lockForUpdate()->findOrFail($activity->id);
            abort_if(
                $record->hasAttendanceHistory(),
                409,
                'This activity has attendance history. Archive it to keep those records.',
            );
            $record->delete();
        }, 3);

        return response()->json(['deleted' => true]);
    }
}
