<?php

namespace App\Console\Commands;

use App\Growth\MarketingSync;
use App\Jobs\SyncMarketingContact;
use App\Models\Operator;
use App\Models\Tenant\Customer;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;

/** Every customer to the operator's Klaviyo or Mailchimp list: after connecting, then nightly to catch consent changes. */
class SyncMarketingLists extends Command
{
    protected $signature = 'marketing:sync {--operator= : One site (its slug)} {--changed : Only customers changed in the last day}';

    protected $description = 'Sync customers to connected Klaviyo and Mailchimp lists';

    public function handle(OperatorDatabase $databases, MarketingSync $sync): int
    {
        $queued = 0;
        Operator::query()->whereNotNull('database_provisioned_at')
            ->when($this->option('operator'), fn ($q, $slug) => $q->where('slug', $slug))
            ->each(function (Operator $operator) use ($databases, $sync, &$queued) {
                if (! $sync->connected($operator)) {
                    return;
                }
                $databases->run($operator, function () use ($operator, &$queued) {
                    Customer::query()->when($this->option('changed'), fn ($q) => $q->where('updated_at', '>=', now()->subDay()))
                        ->select('id')->each(function (Customer $c) use ($operator, &$queued) {
                            SyncMarketingContact::dispatch($operator->id, $c->id);
                            $queued++;
                        });
                });
            });
        $this->info("Queued {$queued} customer(s).");

        return self::SUCCESS;
    }
}
