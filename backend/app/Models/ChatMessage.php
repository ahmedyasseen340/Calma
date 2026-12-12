<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The patient's conversation with the AI chatbot (not with a doctor: see DoctorChatMessage). */
class ChatMessage extends Model
{
    // The ERD has only created_at on this table.
    public const UPDATED_AT = null;

    /** Emotions the voice analysis can return (anything else is stored as null). */
    public const EMOTIONS = ['happy', 'sad', 'angry', 'anxious', 'neutral'];

    protected $fillable = [
        'patient_id', 'message', 'voice_path', 'voice_analysis', 'reply', 'is_danger',
    ];

    // The storage path is private: clients use has_voice + GET /api/patient/chat/{id}/audio.
    protected $hidden = ['voice_path'];

    protected $appends = ['has_voice'];

    protected function casts(): array
    {
        return [
            'is_danger' => 'boolean',
            'voice_analysis' => 'array', // {"emotion": "sad", "emotion_score": 0.82}
            'created_at' => 'datetime',
        ];
    }

    public function getHasVoiceAttribute(): bool
    {
        return $this->voice_path !== null;
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
