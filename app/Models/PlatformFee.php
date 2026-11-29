<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One fulfilled order on an operator's site and the per-order fee RaffleLabs charges for it. */
class PlatformFee extends Model
{
    use UsesCentralConnection;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['charged_at' => 'datetime', 'fee_pence' => 'integer', 'order_total_pence' => 'integer'];
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }
}
