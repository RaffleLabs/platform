<?php

namespace RaffleLabs\Verity\Events;

/** verity:process-due finished a run. $counts: published, closed, carried, void, drawn, carry_completed, redrawn. */
final class ProcessedDue
{
    /** @param  array<string, int>  $counts */
    public function __construct(public array $counts) {}
}
