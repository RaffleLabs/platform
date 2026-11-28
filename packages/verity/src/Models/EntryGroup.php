<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The entries one addEntries() call made: the host's order, postal entry or free entry (the spec's
 * "order"). Its reference gives the owner tag published in the entry list (spec §3).
 *
 * @property int $id
 * @property int $competition_id
 * @property string $reference
 * @property string $owner_tag
 * @property string $owner_ref
 * @property string|null $host_ref
 * @property int $quantity
 * @property string $source
 * @property int $total_pence
 * @property Carbon|null $withdrawn_at
 * @property list<int>|null $ranking spec §21: the order's ranking of the prize options
 */
class EntryGroup extends Model
{
    protected $table = 'verity_entry_groups';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ranking' => 'array', 'quantity' => 'integer', 'total_pence' => 'integer', 'withdrawn_at' => 'datetime'];
    }

    /** @return BelongsTo<Competition, $this> */
    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'competition_id');
    }

    /** @return HasMany<Entry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'entry_group_id')->orderBy('number');
    }
}
