<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One chat between a patient and a doctor (unique pair). Calls are booked inside it. */
class DoctorChat extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = ['patient_id', 'doctor_id', 'status', 'paid_until'];

    protected function casts(): array
    {
        return ['paid_until' => 'datetime', 'created_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** The patient paid the chat price and the paid time has not ended. */
    public function isPaid(): bool
    {
        return $this->paid_until !== null && $this->paid_until->isFuture();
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
