<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Call extends Model
{
    public $timestamps = false;

    public const TYPES = ['voice', 'video'];

    public const STATUS_PENDING = 'pending';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_MISSED = 'missed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['chat_id', 'type', 'status', 'scheduled_at', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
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
