<?php

namespace App\Models\Tenant;

use App\Notifications\CustomerResetPassword;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/** Someone who enters competitions on one operator's site (signs in with the 'customer' guard). */
class Customer extends Authenticatable
{
    use Notifiable;

    protected $guarded = ['id', 'credit_pence', 'referral_code'];

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            do {
                $code = strtoupper(Str::random(8));
            } while (static::where('referral_code', $code)->exists());
            $customer->referral_code = $code;
        });
    }

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['credit_pence' => 0, 'marketing_opt_in' => false];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'date_of_birth' => 'date',
            'marketing_opt_in' => 'boolean',
            'credit_pence' => 'integer',
            'last_login_at' => 'datetime',
            'monthly_limit_pence' => 'integer',
            'pending_limit_pence' => 'integer',
            'limit_change_after' => 'datetime',
            'excluded_until' => 'datetime',
        ];
    }

    /** The owner reference Verity records entries and wins against (never personal data). */
    public function ownerRef(): string
    {
        return 'customer:'.$this->id;
    }

    public function name(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isTakingABreak(): bool
    {
        return $this->excluded_until !== null && $this->excluded_until->isFuture();
    }

    /** What they've spent this calendar month (UK time) on completed orders, before site credit. */
    public function spentThisMonth(): int
    {
        $start = now()->setTimezone(config('platform.timezone'))->startOfMonth()->utc();

        return (int) $this->orders()->getQuery()->reorder()->where('status', 'fulfilled')->where('created_at', '>=', $start)
            ->selectRaw('coalesce(sum(subtotal_pence - discount_pence), 0) as spent')->value('spent');
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest();
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class)->latest('id');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new CustomerResetPassword($token));
    }
}
