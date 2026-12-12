<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chat between a patient and a doctor (unique pair). Calls are booked inside it.
 *
 * "Start Free Trial" opens it with a 2-day free trial (trial_ends_at). After that the patient pays the
 * monthly chat plan ("Chat with the doctor", chat_price), which keeps it open until paid_until.
 * The chat list shows: "Free trial · 1d left", "Subscribed" (the doctor sees "Active") or "Trial ended".
 */
class DoctorChat extends Model
{
    public const UPDATED_AT = null;

    public const STATE_TRIAL = 'trial';

    public const STATE_SUBSCRIBED = 'subscribed';

    public const STATE_TRIAL_ENDED = 'trial_ended';

    public const STATE_EXPIRED = 'expired';

    protected $fillable = ['patient_id', 'doctor_id', 'trial_ends_at', 'paid_until'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'paid_until' => 'datetime', 'created_at' => 'datetime'];
    }

    public function inTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    /** The patient paid the monthly chat plan and the paid month has not ended. */
    public function isPaid(): bool
    {
        return $this->paid_until !== null && $this->paid_until->isFuture();
    }

    /** Both sides can write while the trial or a paid month is running. */
    public function isOpen(): bool
    {
        return $this->isPaid() || $this->inTrial();
    }

    public function state(): string
    {
        return match (true) {
            $this->isPaid() => self::STATE_SUBSCRIBED,
            $this->inTrial() => self::STATE_TRIAL,
            $this->paid_until !== null => self::STATE_EXPIRED,
            default => self::STATE_TRIAL_ENDED,
        };
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class, 'doctor_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DoctorChatMessage::class, 'chat_id');
    }

    public function calls(): HasMany
    {
        return $this->hasMany(Call::class, 'chat_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'chat_id');
    }
}
