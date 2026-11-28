<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One ticket number in one competition.
 *
 * @property int $id
 * @property int $competition_id
 * @property int $entry_group_id
 * @property int $number
 * @property int|null $instant_ticket_id
 * @property string|null $label
 * @property int|null $label_seq
 * @property string $source
 * @property string|null $origin_ref
 * @property int|null $carried_from_entry_id
 * @property Carbon|null $revealed_at
 * @property-read EntryGroup $group
 * @property-read Competition $competition
 * @property-read InstantTicket|null $instantTicket
 */
class Entry extends Model
{
    protected $table = 'verity_entries';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revealed_at' => 'datetime', 'number' => 'integer'];
    }

    /** @return BelongsTo<EntryGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(EntryGroup::class, 'entry_group_id');
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id');
    }

    /** @return BelongsTo<InstantTicket, $this> */
    public function instantTicket(): BelongsTo
    {
        return $this->belongsTo(InstantTicket::class, 'instant_ticket_id');
    }
}
