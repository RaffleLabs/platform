<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Competition;

/** A competition went live: its seed commitment and instant-win table are fixed and on the audit chain. */
final class CompetitionPublished
{
    public function __construct(public Competition $competition) {}
}
