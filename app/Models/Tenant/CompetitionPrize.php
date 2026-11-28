<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitionPrize extends Model
{
    public const END = 'end';

    public const INSTANT = 'instant';

    /** item: goods · cash: paid by the operator · credit: added to the winner's wallet straight away */
    public const TYPES = ['item', 'cash', 'credit'];

    protected $guarded = ['id'];

    protected $attributes = ['value_pence' => 0, 'quantity' => 1, 'position' => 0, 'prize_type' => 'item'];

    protected function casts(): array
    {
        return ['value_pence' => 'integer', 'quantity' => 'integer', 'position' => 'integer'];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }
}
