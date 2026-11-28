<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Competition;

/** Entries closed: the entry list is frozen and hashed and a future drand round is committed (dispatched after commit). */
final class CompetitionClosed
{
    public function __construct(public Competition $competition) {}
}
