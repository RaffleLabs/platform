<?php

namespace App\Console\Commands;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Orders\ConfirmPayment;
use App\Orders\StartCheckout;
use App\Payments\Gateways;
use App\Payments\TestGateway;
use App\Storefront\Basket;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RaffleLabs\Verity\Facades\Verity;

/**
 * For staging and demos: places real test-checkout orders on a site in test mode, through the same steps a
 * customer's order takes (StartCheckout, the test gateway, ConfirmPayment, FulfilOrder), so entries go into
 * Verity properly. Half of the orders with instant wins are revealed, as a customer would. No money moves.
 */
class StagingDemoOrders extends Command
{
    protected $signature = 'platform:demo-orders {operator=northstar} {--count=30}';

    protected $description = 'Place test-mode orders on a demo site so its dashboards have something to show';

    private const NAMES = [['Jamie', 'Clarke'], ['Priya', 'Shah'], ['Owen', 'Price'], ['Leah', 'Morgan'], ['Tom', 'Ellis'], ['Sara', 'Khan'], ['Dan', 'Hughes'], ['Amy', 'Ward']];

    public function handle(OperatorDatabase $db): int
    {
        if (app()->isProduction()) {
            $this->error('Not on production.');

            return self::FAILURE;
        }
        $operator = Operator::where('slug', $this->argument('operator'))->first();
        if ($operator === null) {
            $this->error('No such site.');

            return self::FAILURE;
        }
        if (! app(Gateways::class)->for($operator) instanceof TestGateway) {
            $this->error('This site takes real payments. Demo orders only go on sites in test mode.');

            return self::FAILURE;
        }

        $placed = $db->run($operator, function () use ($operator) {
            $customers = collect(self::NAMES)->map(fn ($n, $i) => Customer::firstOrCreate(
                ['email' => Str::lower($n[0]).'.demo'.$i.'@example.com'],
                ['first_name' => $n[0], 'last_name' => $n[1], 'password' => Str::random(40), 'date_of_birth' => '1990-01-01'],
            ));
            $competitions = Competition::with('verity', 'prizes')->get()->filter(fn (Competition $c) => $c->verity?->isOpenForEntries())->values();
            if ($competitions->isEmpty()) {
                return 0;
            }
            $placed = 0;
            for ($i = 0; $i < (int) $this->option('count'); $i++) {
                $competition = $competitions->random();
                $customer = $customers->random();
                $basket = new Basket(new Store('demo', new ArraySessionHandler(10)));
                $basket->put($competition->id, [1, 2, 5, 10, 25][random_int(0, 4)]);
                try {
                    $order = app(StartCheckout::class)($customer, $basket, false);
                } catch (ValidationException) {
                    continue;
                }
                app(Gateways::class)->for($operator)->start($order, $operator, url('/'));
                $order->forceFill(['gateway_payment_reference' => TestGateway::PAID])->save();
                $order = app(ConfirmPayment::class)($order->refresh(), $operator);
                if ($order->status !== 'fulfilled') {
                    continue;
                }
                $placed++;
                if ($i % 2 === 0) {
                    foreach ($order->lines()->with('competition.prizes')->where('status', 'entered')->get() as $line) {
                        if ($line->competition->prizes->contains('kind', 'instant')) {
                            do {
                                $batch = Verity::playGroup($line->entry_reference);
                            } while ($batch['remaining'] > 0 && $batch['played'] > 0);
                        }
                    }
                }
            }

            return $placed;
        });

        $this->info("Placed {$placed} test orders on {$operator->name}.");

        return self::SUCCESS;
    }
}
