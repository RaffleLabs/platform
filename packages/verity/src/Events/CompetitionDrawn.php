<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Competition;

/** A competition was drawn (or, with no end prizes, finished): its seed is revealed and its verification record is complete. */
final class CompetitionDrawn
{
    public function __construct(public Competition $competition) {}
}
