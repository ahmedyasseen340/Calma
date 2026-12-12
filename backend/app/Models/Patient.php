<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    /** Kept for older code: the age rule is on users.birth_date now (User::MIN_AGE). */
    public const MIN_AGE = User::MIN_AGE;

    public const GENDERS = ['male', 'female'];

    public const MARITAL_STATUSES = ['single', 'married'];

    public $timestamps = false;

    protected $fillable = ['user_id', 'gender', 'marital_status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function moodLogs(): HasMany
    {
        return $this->hasMany(MoodLog::class);
    }

    public function doctorChats(): HasMany
    {
        return $this->hasMany(DoctorChat::class);
    }

    public function challenges(): BelongsToMany
    {
        return $this->belongsToMany(Challenge::class, 'patient_challenges')
            ->using(PatientChallenge::class)
            ->withPivot('id', 'completed_at');
    }
}
