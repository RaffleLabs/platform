<?php

namespace App\Payments;

enum PaymentStatus
{
    case Paid;
    case Pending;
    case Failed;
}
