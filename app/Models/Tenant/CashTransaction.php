<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A movement on a customer's cash balance (App\Customers\CashWallet). */
class CashTransaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_pence' => 'integer', 'balance_after_pence' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
