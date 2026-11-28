<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A win: an end-draw place (type main) or a revealed instant win (type instant). Who it is for is
 * the host's owner reference, fixed from creation (guarded). Paying it is the host's job.
 *
 * @property int $id
 * @property int $competition_id
 * @property int $entry_id
 * @property string $type
 * @property int|null $position
 * @property string|null $prize_key
 * @property string $prize_name
 * @property int $prize_value_pence
 * @property string $owner_ref
 * @property string $status
 * @property int|null $redraw_id
 * @property-read Competition $competition
 * @property-read Entry $entry
 */
class Winner extends Model
{
    protected $table = 'verity_winners';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'prize_value_pence' => 'integer'];
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id');
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'entry_id');
    }
}
