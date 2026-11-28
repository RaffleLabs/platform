<?php

namespace RaffleLabs\Verity\Services;

/** The committed drand round isn't published yet: try again once it is (verity:process-due does, every minute). */
class BeaconNotReady extends \RuntimeException
{
    public function __construct(public int $secondsToWait)
    {
        parent::__construct("The committed beacon round is published in {$secondsToWait}s — try again shortly.");
    }
}
