<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What the patient pays: one call (call_id) or chat access (chat_id). */
class Payment extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CALL = 'call';

    public const TYPE_CHAT = 'chat';

    public const METHODS = ['card', 'instapay', 'vodafone_cash'];

    public const GATEWAYS = ['paymob', 'stripe'];

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'call_id', 'chat_id', 'type', 'amount', 'method', 'gateway', 'gateway_ref', 'status', 'paid_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(Call::class);
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(DoctorChat::class, 'chat_id');
    }

    public function payout(): HasOne
    {
        return $this->hasOne(DoctorPayout::class);
    }

    /** The chat this payment belongs to, for a call payment too. */
    public function relatedChat(): ?DoctorChat
    {
        return $this->type === self::TYPE_CALL ? $this->call?->chat : $this->chat;
    }
}
