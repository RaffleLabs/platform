<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An influencer or partner with their own link (?ref=CODE) earning commission on the sales they bring. */
class Affiliate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'commission_value' => 'integer', 'window_days' => 'integer', 'clicks' => 'integer'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(AffiliatePayout::class);
    }

    public function commissionFor(int $salePence): int
    {
        return $this->commission_type === 'fixed'
            ? $this->commission_value
            : intdiv($salePence * $this->commission_value, 100);
    }
}
