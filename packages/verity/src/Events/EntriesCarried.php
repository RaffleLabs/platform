<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Competition;

/** Every entry of a carried competition is now in its next round. Tell the owners (the engine sends no customer email). */
final class EntriesCarried
{
    public function __construct(public Competition $from, public Competition $to, public int $entries) {}
}
