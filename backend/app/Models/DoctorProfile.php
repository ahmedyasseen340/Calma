<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class DoctorProfile extends Model
{
    public $timestamps = false;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REJECTED = 'rejected';

    public const BIO_MAX_LENGTH = 300;

    public const MAX_PHONES = 3;

    protected $fillable = [
        'user_id', 'specialization', 'bio', 'id_card_img', 'certificate_img',
        'contact_links', 'call_price', 'chat_price', 'photo', 'status',
    ];

    // Storage paths are not exposed: clients use photo_url. The ID card and certificate stay private.
    protected $hidden = ['id_card_img', 'certificate_img', 'photo'];

    protected $appends = ['photo_url'];

    protected function casts(): array
    {
        return [
            'contact_links' => 'array',   // {"phones": ["+2010..."], "clinic_url": "https://..."}
            'call_price' => 'decimal:2',
            'chat_price' => 'decimal:2',
        ];
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->photo ? Storage::disk('public')->url($this->photo) : null);
    }

    /** contact_links in one fixed shape, whatever was stored. */
    public function contactLinks(): array
    {
        $links = $this->contact_links ?? [];

        return [
            'phones' => array_values(array_filter((array) ($links['phones'] ?? []))),
            'clinic_url' => $links['clinic_url'] ?? null,
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class, 'doctor_id');
    }

    public function chats(): HasMany
    {
        return $this->hasMany(DoctorChat::class, 'doctor_id');
    }
}
