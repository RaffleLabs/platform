<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Winner;

/** A winner was forfeited and no redraw is possible (limit reached, or nobody left): the prize is unawarded (draw.forfeited). */
final class PrizeForfeited
{
    public function __construct(public Winner $winner, public string $reason) {}
}
