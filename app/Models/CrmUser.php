<?php

namespace App\Models;

use App\Notifications\CrmResetPassword;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class CrmUser extends Authenticatable implements CanResetPasswordContract
{
    use HasApiTokens, CanResetPassword, HasFactory, Notifiable;

    /**
     * CRM database connection.
     */
    protected $connection = 'pgsql_crm';

    /**
     * CRM users table.
     */
    protected $table = 'crm_users';

    protected $fillable = [
        'name',
        'email',
        'mobile',
        'password',
        'role',
        'status',
        'avatar',
        'profile_image',
        'manager',
        'max_quot_discount',
        'revenue_target',
        'jd_lead_assign',
        'shift_start',
        'shift_end',
        'last_login_at',
        'ip_address',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    protected $appends = [
        'avatar_url',
        'profile_image_url',
    ];

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->publicStorageUrl($this->avatar ?: $this->profile_image);
    }

    public function getProfileImageUrlAttribute(): ?string
    {
        return $this->publicStorageUrl($this->profile_image ?: $this->avatar);
    }

    protected function publicStorageUrl(?string $path): ?string
    {
        $img = trim((string) ($path ?? ''));
        if ($img === '') {
            return null;
        }
        if (str_starts_with($img, 'http://') || str_starts_with($img, 'https://')) {
            return $img;
        }

        $relative = ltrim(str_replace('\\', '/', $img), '/');
        if (str_starts_with($relative, 'storage/')) {
            $relative = ltrim(substr($relative, strlen('storage/')), '/');
        }

        return rtrim((string) config('app.url'), '/') . '/storage/' . $relative;
    }

    public function tokens(): MorphMany
    {
        return $this->morphMany(CrmPersonalAccessToken::class, 'tokenable');
    }

    public function attendanceSessions()
    {
        return $this->hasMany(CrmAttendanceSession::class, 'user_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function hasAnyRole(array $roles): bool
    {
        return in_array($this->role, $roles);
    }

    /**
     * Self + active Sales Executives who have this user as manager (by name).
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function teamMemberUsers()
    {
        $members = collect([$this])->keyBy('id');
        $name = trim((string) ($this->name ?? ''));
        if ($name === '') {
            return $members->values();
        }

        try {
            $query = static::query()
                ->whereNotNull('manager')
                ->whereRaw('LOWER(TRIM(manager)) = ?', [strtolower($name)]);

            if (\Illuminate\Support\Facades\Schema::connection('pgsql_crm')->hasColumn('crm_users', 'status')) {
                $query->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereIn('status', ['active', 'Active', '1', 1]);
                });
            }

            foreach ($query->get() as $row) {
                $members->put($row->id, $row);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return $members->values();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new CrmResetPassword($token));
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeAdmins($query)
    {
        return $query->where('role', 'admin');
    }

    public function scopeUsers($query)
    {
        return $query->where('role', 'user');
    }
}
