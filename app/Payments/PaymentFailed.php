<?php

namespace App\Payments;

/** The provider refused to start a payment (bad credentials, provider down…). Safe to show the customer. */
class PaymentFailed extends \RuntimeException {}
