<?php

namespace App\Demos;

/** The time was booked by someone else (or is no longer available) before this booking went through. */
class SlotTaken extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('That time has just been taken. Please choose another.');
    }
}
