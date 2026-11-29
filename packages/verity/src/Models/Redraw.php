<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A redraw under protocol R2 (spec §5.6): scheduled at the forfeit, drawn once its drand round is out.
 *
 * @property int $id
 * @property int $competition_id
 * @property int $number
 * @property string $protocol
 * @property string $status
 * @property int|null $forfeited_winner_id
 * @property int $forfeited_ticket
 * @property int $position
 * @property int|null $forfeit_seq
 * @property string|null $forfeit_hash
 * @property int|null $eligible_count
 * @property string|null $eligible_hash
 * @property Carbon|null $scheduled_at
 * @property int|null $schedule_seq
 * @property string|null $beacon_source
 * @property int|null $beacon_planned_round
 * @property int|null $beacon_round
 * @property bool $beacon_late
 * @property int|null $drand_latest_round
 * @property int|null $ms_since_latest
 * @property string|null $beacon_randomness
 * @property string|null $beacon_signature
 * @property string|null $redraw_seed
 * @property int|null $pick_index
 * @property int|null $winning_ticket
 * @property int|null $winner_id
 * @property Carbon|null $drawn_at
 * @property int|null $ran_late_seconds
 * @property-read Competition $competition
 */
class Redraw extends Model
{
    protected $table = 'verity_redraws';

    protected $guarded = ['id'];

    protected $hidden = ['beacon_randomness'];

    protected function casts(): array
    {
        return ['beacon_late' => 'boolean', 'scheduled_at' => 'datetime', 'drawn_at' => 'datetime'];
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id');
    }

    /** @return BelongsTo<Winner, $this> */
    public function winner(): BelongsTo
    {
        return $this->belongsTo(Winner::class, 'winner_id');
    }

    public function isDone(): bool
    {
        return $this->status === 'done';
    }
}
