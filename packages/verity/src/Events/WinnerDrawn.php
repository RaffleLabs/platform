<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Winner;

/** An end-draw winner was recorded, by the draw or by an R2 redraw. Notify and pay them: that is the host's job. */
final class WinnerDrawn
{
    public function __construct(public Winner $winner, public bool $redraw) {}
}
