<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * Ang activity record — schedule, location, at description ng program.
 *
 * Para saan: dito naka-link ang attendance at reports; isang activity, maraming check-ins.
 */
class ProgramActivity extends Model
{
    protected $fillable = [
        'title',
        'activity_date',
        'start_time',
        'end_time',
        'development_area',
        'location',
        'description',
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
