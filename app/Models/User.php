<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use UsesCentralConnection;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** Signs in with a code from an authenticator app as well as a password. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** RaffleLabs staff can see and change every operator, so they must use two-factor sign-in. */
    public function mustUseTwoFactor(): bool
    {
        return $this->isPlatformAdmin() && (bool) config('platform.require_admin_two_factor', true);
    }

    /** Belongs to the RaffleLabs team (super-admin). */
    public function isPlatformAdmin(): bool
    {
        return in_array($this->platform_role, ['owner', 'staff'], true);
    }

    public function operators(): BelongsToMany
    {
        return $this->belongsToMany(Operator::class)->withPivot('role')->withTimestamps();
    }

    /** Looked up once per request (a page checks it several times). */
    public function roleAt(Operator $operator): ?string
    {
        $key = "role-at:{$this->id}:{$operator->id}";
        $bag = app()->bound('request') ? request()->attributes : null;
        if ($bag?->has($key)) {
            return $bag->get($key);
        }
        $role = $this->operators()->whereKey($operator->id)->first()?->pivot->role;
        $bag?->set($key, $role);

        return $role;
    }
}
