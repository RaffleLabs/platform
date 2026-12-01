<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One month's bill to an operator. See App\Billing\Invoicer and App\Billing\ChargeInvoices. */
class Invoice extends Model
{
    use UsesCentralConnection;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date', 'period_end' => 'date', 'due_at' => 'datetime', 'paid_at' => 'datetime', 'next_attempt_at' => 'datetime',
            'monthly_pence' => 'integer', 'orders_count' => 'integer', 'per_order_pence' => 'integer', 'order_fees_pence' => 'integer',
            'total_pence' => 'integer', 'attempts' => 'integer',
        ];
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function isOutstanding(): bool
    {
        return in_array($this->status, ['due', 'failed'], true) && $this->total_pence > 0;
    }
}
