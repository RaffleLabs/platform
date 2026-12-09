<?php

namespace App\Models\Tenant;

use App\Notifications\CustomerResetPassword;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/** Someone who enters competitions on one operator's site (signs in with the 'customer' guard). */
class Customer extends Authenticatable
{
    use Notifiable;

    protected $guarded = ['id', 'credit_pence', 'cash_pence', 'referral_code'];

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
            'cash_pence' => 'integer',
            'imported_at' => 'datetime',
            'last_login_at' => 'datetime',
            'monthly_limit_pence' => 'integer',
            'pending_limit_pence' => 'integer',
            'limit_change_after' => 'datetime',
            'excluded_until' => 'datetime',
            'closed_at' => 'datetime',
            'restricted_at' => 'datetime',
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

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function isRestricted(): bool
    {
        return $this->restricted_at !== null;
    }

    /**
     * Why this customer can't enter right now, or null if they can: a break they chose, an account they
     * closed, or a restriction the operator put in place after signs of harm (Voluntary Code 1.5 and 1.7).
     */
    public function entryBlock(): ?string
    {
        return match (true) {
            $this->isClosed() => 'This account is closed, so it can’t be used to enter.',
            $this->isRestricted() => 'Entries on this account are paused. Please contact us so we can talk it through.',
            $this->isTakingABreak() => 'You’re taking a break until '.LocalTime::human($this->excluded_until).', so you can’t enter until then.',
            $this->date_of_birth === null => 'Please add your date of birth in My details before you enter: you need to be 18 or over.',
            default => null,
        };
    }

    /** Whether marketing may be sent: opted in, and not on a break, closed or restricted (Voluntary Code 1.5). */
    public function canBeMarketedTo(): bool
    {
        return $this->marketing_opt_in && $this->entryBlock() === null;
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->latest('id');
    }

    /** What they've spent this calendar month (UK time) on completed orders, before site credit. */
    public function spentThisMonth(): int
    {
        $start = now()->setTimezone(config('platform.timezone'))->startOfMonth()->utc();

        $orders = (int) $this->orders()->getQuery()->reorder()->where('status', 'fulfilled')->where('created_at', '>=', $start)
            ->selectRaw('coalesce(sum(subtotal_pence - discount_pence), 0) as spent')->value('spent');
        // Members' club payments are money spent too (prize draw code 1.4).
        $memberships = (int) MembershipPayment::whereIn('membership_id', Membership::where('customer_id', $this->id)->select('id'))
            ->where('status', 'paid')->where('created_at', '>=', $start)->sum('amount_pence');

        return $orders + $memberships;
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
