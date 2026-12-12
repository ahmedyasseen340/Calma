<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Set your availability": the doctor's hours on one day of the week (Egypt time). No row = Unavailable. */
class DoctorSchedule extends Model
{
    public $timestamps = false;

    /** Same order as the ERD; the value of Carbon's dayOfWeek (0 = Sunday) maps through DAY_INDEX. */
    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    public const DAY_INDEX = [0 => 'sun', 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat'];

    protected $fillable = ['doctor_id', 'day_of_week', 'start_time', 'end_time'];

    /** "09:00:00" and "09:00" both come back as "09:00". */
    public function getStartTimeAttribute($value): string
    {
        return substr((string) $value, 0, 5);
    }

    public function getEndTimeAttribute($value): string
    {
        return substr((string) $value, 0, 5);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class, 'doctor_id');
    }
}
