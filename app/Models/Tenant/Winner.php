<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A winner as the operator manages it (claim, payment, what the site shows). Verity's record is the proof. */
class Winner extends Model
{
    public const CLAIM_STATUSES = ['unclaimed', 'claimed', 'paid', 'forfeited'];

    protected $guarded = ['id'];

    protected $attributes = ['claim_status' => 'unclaimed', 'prize_value_pence' => 0];

    protected function casts(): array
    {
        return ['won_at' => 'datetime', 'prize_value_pence' => 'integer', 'ticket_number' => 'integer'];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }
}
