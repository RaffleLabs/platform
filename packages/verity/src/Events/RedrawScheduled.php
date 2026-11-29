<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Redraw;

/** A winner was forfeited and their redraw committed to a future drand round (protocol R2). */
final class RedrawScheduled
{
    public function __construct(public Redraw $redraw) {}
}
