<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A members' club tier: a monthly price, and the site credit members get every month (App\Growth\Membership). */
class MembershipPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_pence' => 'integer', 'credit_pence' => 'integer', 'is_active' => 'boolean'];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
