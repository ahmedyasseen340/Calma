<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Call extends Model
{
    public $timestamps = false;

    /** "30mins Voice Call" and "1h Voice Call". The screens have voice calls only. */
    public const DURATIONS = [30, 60];

    /** Booked, waiting for the payment. */
    public const STATUS_PENDING = 'pending';

    /** Paid, waiting for its time ("Upcoming" / "Next"). */
    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_MISSED = 'missed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['chat_id', 'duration_minutes', 'status', 'scheduled_at', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** Minutes the call really lasted ("25 min" in Calls History), null if it did not happen. */
    public function talkedMinutes(): ?int
    {
        return $this->started_at && $this->ended_at ? (int) ceil($this->started_at->diffInSeconds($this->ended_at) / 60) : null;
    }

    public function endsAt(): Carbon
    {
        return $this->scheduled_at->copy()->addMinutes($this->duration_minutes);
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(DoctorChat::class, 'chat_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }
}
