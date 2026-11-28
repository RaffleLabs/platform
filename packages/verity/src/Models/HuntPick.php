<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One number picked on a hunt board by the holder of a symbol win (spec §18). Written once, never changed or deleted.
 *
 * @property int $id
 * @property int $hunt_id
 * @property int $competition_id
 * @property int $number
 * @property int $ticket_number
 * @property int $entry_id
 * @property int $prize 1 … N
 * @property string|null $claim_ref
 * @property Carbon $picked_at
 */
class HuntPick extends Model
{
    protected $table = 'verity_hunt_picks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'ticket_number' => 'integer', 'prize' => 'integer', 'picked_at' => 'datetime'];
    }

    public function hunt(): BelongsTo
    {
        return $this->belongsTo(Hunt::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
