<?php

namespace App\Models\Tenant;

use App\Notifications\CustomerResetPassword;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Someone who enters competitions on one operator's site (signs in with the 'customer' guard). */
class Customer extends Authenticatable
{
    use Notifiable;

    protected $guarded = ['id', 'credit_pence'];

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
