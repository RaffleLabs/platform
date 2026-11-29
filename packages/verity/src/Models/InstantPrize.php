<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $competition_id
 * @property string $key
 * @property string $name
 * @property int $value_pence
 * @property int $quantity
 * @property int $sort
 * @property array<string, mixed>|null $meta
 */
class InstantPrize extends Model
{
    protected $table = 'verity_instant_prizes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'quantity' => 'integer', 'value_pence' => 'integer'];
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id');
    }
}
