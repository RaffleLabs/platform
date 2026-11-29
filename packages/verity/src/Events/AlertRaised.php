<?php

namespace RaffleLabs\Verity\Events;

/** An operator alert started, was reminded, or cleared (Alerts::track). */
final class AlertRaised
{
    /** @param  array<string, string>  $failing */
    public function __construct(public string $alert, public string $kind, public string $subject, public array $failing) {}
}
