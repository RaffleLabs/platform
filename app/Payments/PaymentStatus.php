<?php

namespace App\Payments;

enum PaymentStatus
{
    case Paid;
    /** The card has approved the payment but no money has moved yet: we check the card, then capture or cancel. */
    case Authorised;
    case Pending;
    case Failed;
}
