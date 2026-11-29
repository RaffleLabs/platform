<?php

namespace RaffleLabs\Verity\Console;

use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * Runs a scheduled command once per operator on a multi-operator platform (spec §19), each with its own
 * database and settings, or once on a single site. `--tenant=KEY` runs it for one operator. One operator's
 * failure is reported and the rest still run; the exit code is the worst of them.
 */
trait RunsForEachOperator
{
    protected function forEachOperator(callable $once, bool $needsOneOperator = false): int
    {
        $only = trim((string) $this->option('tenant'));
        if ($only !== '') {
            if (! Tenancy::enabled()) {
                $this->error('--tenant needs a multi-operator platform (Verity::useTenants).');

                return self::FAILURE;
            }

            return (int) Tenancy::run($only, fn () => (int) $once());
        }
        if (! Tenancy::enabled() || Tenancy::key() !== null) {
            return (int) $once();
        }
        if ($needsOneOperator) {
            $this->error('Name the operator: --tenant=KEY.');

            return self::FAILURE;
        }
        $worst = self::SUCCESS;
        Tenancy::forEach(function (?string $key) use ($once, &$worst) {
            $this->line("== operator {$key}");
            try {
                $worst = max($worst, (int) $once());
            } catch (\Throwable $e) {
                report($e);
                $this->error("{$key}: {$e->getMessage()}");
                $worst = self::FAILURE;
            }
        });

        return $worst;
    }
}
