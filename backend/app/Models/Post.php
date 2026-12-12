<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Post extends Model
{
    // created_at is set by the database; updated_at stays null until the author edits the post ("Edit Post").
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'content', 'updated_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'updated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
