<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer asking to withdraw their cash balance to their bank (App\Customers\CashWallet). */
class Withdrawal extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['payout_details'];

    protected function casts(): array
    {
        return ['payout_details' => 'encrypted:array', 'amount_pence' => 'integer', 'handled_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
