<?php

namespace App\Jobs;

use App\Growth\MarketingSync;
use App\Models\Operator;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Tenancy\OperatorDatabase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncMarketingContact implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function __construct(public int $operatorId, public int $customerId, public ?int $orderId = null) {}

    public function handle(OperatorDatabase $databases, MarketingSync $sync): void
    {
        $operator = Operator::findOrFail($this->operatorId);
        $databases->run($operator, function () use ($operator, $sync) {
            if ($customer = Customer::find($this->customerId)) {
                $sync->sync($operator, $customer, $this->orderId ? Order::find($this->orderId) : null);
            }
        });
    }
}
