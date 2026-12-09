<?php

namespace App\Jobs;

use App\Customers\ImportCustomers;
use App\Models\Operator;
use App\Models\Tenant\CustomerImport;
use App\Tenancy\OperatorDatabase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunCustomerImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $operatorId, public int $importId)
    {
        $this->onConnection(config('queue.long_connection'))->onQueue('long');
    }

    public function handle(OperatorDatabase $databases, ImportCustomers $importer): void
    {
        $databases->run(Operator::findOrFail($this->operatorId), function () use ($importer) {
            $import = CustomerImport::find($this->importId);
            if ($import && $import->status === 'importing') {
                $importer->run($import);
            }
        });
    }
}
