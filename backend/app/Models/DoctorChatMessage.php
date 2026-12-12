<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorChatMessage extends Model
{
    public const UPDATED_AT = null;

    public const SENDER_PATIENT = 'patient';

    public const SENDER_DOCTOR = 'doctor';

    protected $fillable = ['chat_id', 'sender', 'message', 'file_path', 'is_read'];

    // Files are private: clients use has_file + GET .../messages/{id}/file.
    protected $hidden = ['file_path'];

    protected $appends = ['has_file'];

    protected function casts(): array
    {
        return ['is_read' => 'boolean', 'created_at' => 'datetime'];
    }

    public function getHasFileAttribute(): bool
    {
        return $this->file_path !== null;
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(DoctorChat::class, 'chat_id');
    }
}
