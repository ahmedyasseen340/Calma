<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_PATIENT = 'patient';

    public const ROLE_DOCTOR = 'doctor';

    public const ROLE_ADMIN = 'admin';

    /** "You Must be older than 16 Years" (registration screens). */
    public const MIN_AGE = 16;

    protected $fillable = ['first_name', 'last_name', 'email', 'password', 'birth_date', 'role'];

    protected $hidden = ['password', 'remember_token'];

    /** `name` is first_name + last_name; `age` is calculated from birth_date, so it never goes out of date. */
    protected $appends = ['name', 'age'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date:Y-m-d',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtolower(trim($value)));
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim($this->first_name.' '.$this->last_name));
    }

    protected function age(): Attribute
    {
        return Attribute::get(fn () => $this->birth_date?->age);
    }

    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function doctorProfile(): HasOne
    {
        return $this->hasOne(DoctorProfile::class);
    }

    public function isPatient(): bool
    {
        return $this->role === self::ROLE_PATIENT;
    }

    public function isDoctor(): bool
    {
        return $this->role === self::ROLE_DOCTOR;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }
}
