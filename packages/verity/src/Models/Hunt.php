<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RaffleLabs\Verity\Casts\SealedSeed;

/**
 * A hunt board (spec §18): N numbers, a prize behind each, fixed by its own sealed seed before any ticket.
 * Never deleted; fixed once committed except the reveal, written once (guards).
 *
 * @property int $id
 * @property int $competition_id
 * @property string $symbol_key
 * @property string $symbol_name
 * @property int $size
 * @property list<array{name:string, value_pence:int, meta?:array<string, mixed>}> $prizes
 * @property string $prizes_hash
 * @property string $hunt_seed
 * @property string $commitment
 * @property Carbon $committed_at
 * @property string|null $revealed_seed
 * @property Carbon|null $revealed_at
 */
class Hunt extends Model
{
    protected $table = 'verity_hunts';

    protected $guarded = ['id'];

    protected $hidden = ['hunt_seed'];

    protected function casts(): array
    {
        return ['prizes' => 'array', 'hunt_seed' => SealedSeed::class, 'size' => 'integer', 'committed_at' => 'datetime', 'revealed_at' => 'datetime'];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function picks(): HasMany
    {
        return $this->hasMany(HuntPick::class);
    }
}
