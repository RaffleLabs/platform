<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Membership extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['gateway_data'];

    protected function casts(): array
    {
        return ['gateway_data' => 'encrypted:array', 'current_period_ends_at' => 'datetime', 'cancel_at_period_end' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class);
    }

    public function isCurrent(): bool
    {
        return in_array($this->status, ['active', 'past_due'], true);
    }
}
