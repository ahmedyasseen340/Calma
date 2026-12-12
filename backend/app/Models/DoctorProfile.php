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

    /** "About You ... (At most 300 letters)". */
    public const BIO_MAX_LENGTH = 300;

    /** "Choose your specialty" (Doctor Registration 2). */
    public const SPECIALIZATIONS = [
        'General Psychiatry',
        'Depression & Mood Disorders',
        'Anxiety & Panic Disorders',
        'Child & Adolescent Psychiatry',
        'Addiction Psychiatry',
        'Geriatric Psychiatry',
    ];

    public const PHONE_REGEX = '/^\+?[0-9]{8,15}$/';

    protected $fillable = [
        'user_id', 'specialization', 'bio', 'phone', 'clinic_url',
        'national_id_front', 'national_id_back', 'certificate_img', 'photo',
        'call_price', 'chat_price', 'status', 'submitted_at',
    ];

    // Storage paths are not exposed: clients use photo_url. The national ID and certificate stay private.
    protected $hidden = ['national_id_front', 'national_id_back', 'certificate_img', 'photo'];

    protected $appends = ['photo_url'];

    protected function casts(): array
    {
        return [
            'call_price' => 'decimal:2',   // one 1-hour voice call
            'chat_price' => 'decimal:2',   // one month of chat
            'submitted_at' => 'datetime',
        ];
    }

    /** "30mins Voice Call" costs half of the 1-hour price (150 = 300 / 2 in the screens). */
    public function priceFor(int $minutes): ?float
    {
        if ($this->call_price === null) {
            return null;
        }

        return round(((float) $this->call_price) * $minutes / 60, 2);
    }

    /** The three plans of "Choose a Plan". */
    public function plans(): array
    {
        return [
            ['plan' => 'chat', 'title' => 'Chat with the doctor', 'price' => $this->chat_price !== null ? (float) $this->chat_price : null, 'period' => 'month'],
            ['plan' => 'call_60', 'title' => '1h Voice Call', 'price' => $this->priceFor(60), 'minutes' => 60],
            ['plan' => 'call_30', 'title' => '30mins Voice Call', 'price' => $this->priceFor(30), 'minutes' => 30],
        ];
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->photo ? Storage::disk('public')->url($this->photo) : null);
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
