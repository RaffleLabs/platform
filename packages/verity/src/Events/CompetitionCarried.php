<?php

namespace RaffleLabs\Verity\Events;

use RaffleLabs\Verity\Models\Competition;

/** A competition closed below its minimum (spec §13.3): not drawn; its entries are being carried into the next round. */
final class CompetitionCarried
{
    public function __construct(public Competition $competition, public string $carriedTo) {}
}
