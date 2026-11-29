<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Extra instant prizes added to a live competition (spec §17). Committed (round chosen, excluded numbers fixed),
 * then sealed (randomness fetched, table written). Never deleted; fields are written once (guards).
 *
 * @property int $id
 * @property int $competition_id
 * @property int $number
 * @property string $status
 * @property string $reason
 * @property array<int, array{key:string, name:string, quantity:int, value_pence:int}> $prizes
 */
class InstantAddition extends Model
{
    protected $table = 'verity_instant_additions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prizes' => 'array', 'committed_at' => 'datetime', 'sealed_at' => 'datetime', 'beacon_round' => 'integer',
            'drand_latest_round' => 'integer', 'max_tickets' => 'integer', 'excluded_count' => 'integer', 'window_count' => 'integer', 'number' => 'integer'];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(InstantTicket::class, 'addition_id');
    }

    /** @return list<int> */
    public function excluded(): array
    {
        return self::numbers((string) $this->excluded_numbers);
    }

    /** @return list<int> */
    public function window(): array
    {
        return self::numbers((string) $this->window_numbers);
    }

    /** @return list<int> */
    public static function numbers(string $csv): array
    {
        return $csv === '' ? [] : array_map('intval', explode(',', $csv));
    }
}
