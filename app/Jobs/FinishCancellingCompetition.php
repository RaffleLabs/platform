<?php

namespace App\Jobs;

use App\Competitions\CancelCompetition;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Tenancy\OperatorDatabase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The refunds of a cancelled competition, in the background (App\Competitions\CancelCompetition). Safe to retry. */
class FinishCancellingCompetition implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public int $operatorId, public int $competitionId)
    {
        $this->onConnection(config('queue.long_connection'))->onQueue('long');
    }

    public function handle(OperatorDatabase $databases, CancelCompetition $cancel): void
    {
        $operator = Operator::findOrFail($this->operatorId);
        $databases->run($operator, function () use ($cancel) {
            $competition = Competition::find($this->competitionId);
            if ($competition?->cancelled_at) {
                $cancel->finish($competition);
            }
        });
    }
}
