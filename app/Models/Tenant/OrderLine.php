<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLine extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['numbers' => 'array', 'quantity' => 'integer', 'unit_price_pence' => 'integer', 'total_pence' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    /** Verity's host_ref for this line: a retried fulfilment never enters it twice. */
    public function hostRef(): string
    {
        return 'order:'.$this->order_id.':'.$this->id;
    }
}
