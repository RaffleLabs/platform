<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A basket being paid for. pending → paid (the payment is confirmed server-side) → fulfilled (Verity has
 * the entries); failed / cancelled when the payment doesn't go through or the order expires.
 */
class Order extends Model
{
    protected $guarded = ['id'];

    /** Payment-page tokens from the provider: never sent to the browser or the dashboard. */
    protected $hidden = ['gateway_data'];

    protected $attributes = ['status' => 'pending', 'credit_applied_pence' => 0, 'discount_pence' => 0];

    protected function casts(): array
    {
        return [
            'subtotal_pence' => 'integer',
            'credit_applied_pence' => 'integer',
            'discount_pence' => 'integer',
            'total_pence' => 'integer',
            'paid_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'gateway_data' => 'encrypted:array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isComplete(): bool
    {
        return in_array($this->status, ['paid', 'fulfilled'], true);
    }
}
