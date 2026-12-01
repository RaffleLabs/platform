<?php

namespace App\Console\Commands;

use App\Billing\ChargeInvoices;
use Illuminate\Console\Command;

class ChargeInvoicesCommand extends Command
{
    protected $signature = 'billing:charge';

    protected $description = 'Take payment for outstanding RaffleLabs invoices from saved cards';

    public function handle(ChargeInvoices $charge): int
    {
        $counts = $charge->run();
        $this->info("Paid {$counts['paid']}, failed {$counts['failed']}, waiting {$counts['waiting']}.");

        return self::SUCCESS;
    }
}
