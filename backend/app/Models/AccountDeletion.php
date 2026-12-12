<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Why are you leaving? (optional)" from the Delete Account screen. No link to the deleted user. */
class AccountDeletion extends Model
{
    public const UPDATED_AT = null;

    public const REASONS = ['not_useful', 'privacy_concerns', 'found_another_app'];

    protected $fillable = ['role', 'reason', 'details'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
