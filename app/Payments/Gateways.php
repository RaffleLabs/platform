<?php

namespace App\Payments;

use App\Models\Operator;

/** Which payment provider an operator's checkout uses. */
class Gateways
{
    public const PROVIDERS = ['test' => TestGateway::class, 'cashflows' => CashflowsGateway::class, 'dna' => DnaGateway::class];

    public function for(Operator $operator): Gateway
    {
        return app(self::PROVIDERS[$operator->payment_provider] ?? TestGateway::class);
    }

    public function forOrder(Operator $operator, string $gateway): Gateway
    {
        return app(self::PROVIDERS[$gateway] ?? self::PROVIDERS[$operator->payment_provider] ?? TestGateway::class);
    }
}
