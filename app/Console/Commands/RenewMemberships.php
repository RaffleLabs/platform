<?php

namespace App\Console\Commands;

use App\Growth\Membership;
use App\Models\Operator;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;
use Throwable;

class RenewMemberships extends Command
{
    protected $signature = 'memberships:renew {--operator= : One site (its slug)}';

    protected $description = 'Take the monthly members’ club payments that are due and add the credit';

    public function handle(OperatorDatabase $databases, Membership $membership): int
    {
        $renewed = 0;
        Operator::query()->whereNotNull('database_provisioned_at')
            ->when($this->option('operator'), fn ($q, $slug) => $q->where('slug', $slug))
            ->each(function (Operator $operator) use ($databases, $membership, &$renewed) {
                try {
                    $renewed += $databases->run($operator, fn () => $membership->renew($operator));
                } catch (Throwable $e) {
                    report($e);
                }
            });
        $this->info("Renewed {$renewed} membership(s).");

        return self::SUCCESS;
    }
}
