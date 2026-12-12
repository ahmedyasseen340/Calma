<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What the patient pays: one voice call (call_id) or one month of chat (chat_id). */
class Payment extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CALL = 'call';

    public const TYPE_CHAT = 'chat';

    /** "Credit / Debit Card", "Mobile Wallet", "Pay at Fawry". */
    public const METHODS = ['card', 'wallet', 'fawry'];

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

    /** A pending payment waits this long for the money before it is given up. */
    public static function waitMinutes(string $method): int
    {
        return $method === 'fawry' ? config('calma.fawry_expire_hours') * 60 : (int) config('calma.payment_expire_minutes');
    }

    /** Pending payments that are still waiting for the money (not given up yet). */
    public function scopeStillWaiting($query)
    {
        return $query->where('status', self::STATUS_PENDING)->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('method', '!=', 'fawry')->where('created_at', '>=', now()->subMinutes(self::waitMinutes('card'))))
            ->orWhere(fn ($q) => $q->where('method', 'fawry')->where('created_at', '>=', now()->subMinutes(self::waitMinutes('fawry')))));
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
