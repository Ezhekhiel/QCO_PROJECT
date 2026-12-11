<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'nik',
        'email',
        'profile_photo',
        'password',
        'department_id',
        'role_id',
        'factory_code',
        'is_master',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_master' => 'boolean',
        ];
    }

    public function isMaster(): bool
    {
        if ((bool) $this->is_master) {
            return true;
        }

        $role = $this->relationLoaded('role') ? $this->getRelation('role') : $this->role()->first();
        if ($role && (bool) $role->is_master) {
            return true;
        }

        return (string) $this->nik === '187225';
    }

    /**
     * URL foto profil user dengan fallback ke foto lama berbasis nama atau default avatar.
     */
    public function profilePhotoUrl(): string
    {
        if (! empty($this->profile_photo)) {
            $relPath = ltrim((string) $this->profile_photo, '/');
            $fullPath = public_path($relPath);
            if (is_file($fullPath)) {
                return asset($relPath) . '?v=' . filemtime($fullPath);
            }
        }

        if (! empty($this->name)) {
            $legacyRel = 'assets/img/' . $this->name . '.png';
            if (is_file(public_path($legacyRel))) {
                return asset($legacyRel);
            }
        }

        return asset('assets/img/user2-160x160.jpg');
    }

    // Relasi ke Departement
    public function department(): BelongsTo
    {
        return $this->belongsTo(department::class, 'department_id', 'id');
    }

    // Relasi ke Role
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'id');
    }

    // Relasi ke QCO (One-to-Many berdasarkan NIK)
    public function qcos(): HasMany
    {
        return $this->hasMany(qco::class, 'nik', 'nik');
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(UserDeviceToken::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }
}
