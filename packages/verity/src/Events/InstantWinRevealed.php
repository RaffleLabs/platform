<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Winner;

/** A played entry revealed an instant win. Notify and pay the owner: that is the host's job. */
final class InstantWinRevealed
{
    public function __construct(public Winner $winner) {}
}
