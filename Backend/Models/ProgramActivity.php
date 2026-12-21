<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ang activity record — schedule, location, at description ng program.
 *
 * Para saan: dito naka-link ang attendance at reports; isang activity, maraming check-ins.
 */
class ProgramActivity extends Model
{
    public const WORKFLOW_STATUSES = ['to_do', 'in_progress', 'in_review', 'complete'];

    protected $attributes = ['workflow_status' => 'to_do'];

    protected $fillable = [
        'title',
        'activity_date',
        'wla_session_date',
        'start_time',
        'end_time',
        'development_area',
        'location',
        'description',
        'workflow_status',
    ];

    protected function casts(): array
    {
        return [
            'activity_date' => 'date',
            'archived_at' => 'datetime',
            'attendance_closed_at' => 'datetime',
            'attendance_check_in_paused' => 'boolean',
        ];
    }

    public function ensureAttendanceOpenForRecording(string $field): void
    {
        $activity = self::query()->lockForUpdate()->findOrFail($this->getKey());

        if ($activity->archived_at !== null) {
            throw ValidationException::withMessages([$field => 'This activity is archived.']);
        }

        if ($activity->attendance_closed_at !== null) {
            throw ValidationException::withMessages([
                $field => 'Attendance is closed. Update the beneficiary status in the attendance sheet.',
            ]);
        }

        if ($activity->attendance_check_in_paused) {
            throw ValidationException::withMessages([
                $field => 'Check-in is paused. Ask the director to open scanning for this activity.',
            ]);
        }
    }

    public function restoreWlaCheckIn(int $beneficiaryId, int $staffId): bool
    {
        return $this->wla_session_date !== null && DB::table('activity_attendance_sheet_entries')
            ->where('program_activity_id', $this->id)->where('beneficiary_id', $beneficiaryId)
            ->where('status', '!=', 'present')->update([
                'status' => 'present',
                'corrected_by' => $staffId,
                'corrected_at' => now('UTC'),
            ]) > 0;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        // Reject numeric coercions such as "1e0" before the database matches ID 1.
        if (($field ?? $this->getRouteKeyName()) === 'id' && ! ctype_digit((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    /** @return HasMany<ActivityAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(ActivityAttendance::class);
    }

    public function hasAttendanceHistory(): bool
    {
        return $this->attendance_closed_at !== null || $this->attendances()->exists()
            || DB::table('activity_attendance_sheet_entries')->where('program_activity_id', $this->id)->exists();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
