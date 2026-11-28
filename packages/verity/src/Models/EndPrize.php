<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A drawn prize: position 1 is first prize.
 *
 * @property int $id
 * @property int $competition_id
 * @property int $position
 * @property string $name
 * @property int $value_pence
 * @property array<string, mixed>|null $meta
 * @property array{base_pence: int, per_entry_bp: int, cap_pence: int|null}|null $formula spec §20: a growing prize
 */
class EndPrize extends Model
{
    protected $table = 'verity_end_prizes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'formula' => 'array', 'position' => 'integer', 'value_pence' => 'integer'];
    }
}
