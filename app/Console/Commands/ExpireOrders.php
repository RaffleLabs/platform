<?php

namespace App\Console\Commands;

use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Orders\ConfirmPayment;
use App\Orders\ReleaseOrder;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;

/**
 * Orders left unpaid: after a while, ask the payment provider one last time (a notification may have been
 * missed), fulfil if it was paid, otherwise cancel and return any reserved site credit.
 */
class ExpireOrders extends Command
{
    protected $signature = 'orders:expire {--minutes=60 : How long an order may wait for its payment}';

    protected $description = 'Settle or cancel unpaid orders in every operator’s database';

    public function handle(OperatorDatabase $database, ConfirmPayment $confirm, ReleaseOrder $release): int
    {
        $cutoff = now()->subMinutes((int) $this->option('minutes'));
        foreach (Operator::whereNotNull('database_provisioned_at')->orderBy('id')->get() as $operator) {
            $database->run($operator, function () use ($operator, $cutoff, $confirm, $release) {
                Order::where('status', 'pending')->where('created_at', '<', $cutoff)->orderBy('id')
                    ->each(function (Order $order) use ($operator, $confirm, $release) {
                        try {
                            $order = $confirm->expire($order, $operator, 'The payment wasn’t completed in time.');
                        } catch (\Throwable $e) {
                            // The provider couldn't be asked (or another check holds the order): never cancel an
                            // order we couldn't check, as it may have been paid. Try again next run, for a day.
                            report($e);
                            if ($order->created_at->gt(now()->subDay())) {
                                return;
                            }
                            $order = $release($order, 'cancelled', 'The payment wasn’t completed in time.');
                        }
                        $this->line("{$operator->slug} {$order->reference}: {$order->status}");
                    });
            });
        }

        return self::SUCCESS;
    }
}
