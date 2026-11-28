<?php

namespace App\Console\Commands;

use App\Models\Operator;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;

class ProvisionOperators extends Command
{
    protected $signature = 'operators:migrate
        {operator? : An operator id or slug (default: every operator)}
        {--fresh : Drop every table first (local only)}';

    protected $description = 'Create any missing operator databases and run the operator migrations (platform and Verity) in each';

    public function handle(OperatorDatabase $database): int
    {
        if ($this->option('fresh') && ! app()->environment('local', 'testing')) {
            $this->error('--fresh deletes every competition and draw record. It only runs locally.');

            return self::FAILURE;
        }
        $key = $this->argument('operator');
        $operators = $key === null
            ? Operator::orderBy('id')->get()
            : Operator::where('id', $key)->orWhere('slug', $key)->get();
        if ($operators->isEmpty()) {
            $this->warn('No operators found.');

            return $key === null ? self::SUCCESS : self::FAILURE;
        }
        foreach ($operators as $operator) {
            $this->line("== {$operator->slug}");
            if ($this->option('fresh')) {
                $database->drop($operator);
            }
            $database->provision($operator);
        }
        $this->info('Done.');

        return self::SUCCESS;
    }
}
