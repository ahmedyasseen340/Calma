<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The doctor's share of one payment. Held until due_at (2 days after the session), then released. */
class DoctorPayout extends Model
{
    public $timestamps = false;

    public const STATUS_HELD = 'held';

    public const STATUS_RELEASED = 'released';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = ['payment_id', 'amount', 'due_at', 'status', 'released_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
