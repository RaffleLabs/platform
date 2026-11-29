<?php

namespace App\Models\Tenant;

use App\Pricing\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscountCode extends Model
{
    protected $guarded = ['id', 'uses'];

    protected $attributes = ['uses' => 0, 'min_spend_pence' => 0, 'once_per_customer' => true, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'value' => 'integer', 'min_spend_pence' => 'integer', 'max_uses' => 'integer', 'uses' => 'integer',
            'once_per_customer' => 'boolean', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountRedemption::class);
    }

    public function label(): string
    {
        return $this->type === 'percent' ? $this->value.'% off' : Money::format($this->value).' off';
    }
}
