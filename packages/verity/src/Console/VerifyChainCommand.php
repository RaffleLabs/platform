<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Services\Alerts;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Support\ChainRollback;
use RaffleLabs\Verity\Support\OwnerHash;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * Re-hashes the whole audit log (hourly), checks every entry group still belongs to the owner (and
 * carries the label) recorded in its order.paid event, checks the last anchor is still in the chain,
 * records the result as a check.run event, caches it, and alerts the operators if anything is wrong.
 */
class VerifyChainCommand extends Command
{
    use RunsForEachOperator;

    public const CACHE_KEY = 'verity.chain-check';

    protected $signature = 'verity:verify-chain {--expect=* : SEQ:HASH from an earlier anchor that must still be in the chain}
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Re-hash the whole audit log and report any tampering';

    public function handle(): int
    {
        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']));
    }

    public function handleForOperator(): int
    {
        $r = AuditLog::verifyChain();
        $problems = [];
        if (! $r['valid']) {
            $problems[] = "Audit chain BROKEN at seq {$r['broken_at']}: {$r['reason']}";
        }
        if ($owners = OwnerHash::ownerMismatches()) {
            $problems[] = count($owners).' entry group(s) no longer belong to the owner they were entered for: '.implode(', ', array_slice($owners, 0, 20));
        }
        if ($labels = OwnerHash::labelMismatches()) {
            $problems[] = count($labels).' entry group(s) no longer carry the ticket label they were entered with: '.implode(', ', array_slice($labels, 0, 20));
        }
        if ($rolledBack = ChainRollback::problem()) {
            $problems[] = $rolledBack;
        }
        foreach ((array) $this->option('expect') as $anchor) {
            [$seq, $hash] = array_pad(explode(':', (string) $anchor, 2), 2, '');
            $have = AuditEvent::query()->where('seq', (int) $seq)->value('hash');
            if (! $have || ! hash_equals(strtolower($hash), (string) $have)) {
                $problems[] = "Anchor seq {$seq} does NOT match: the chain has been rewritten since it was anchored.";
            } else {
                $this->info("Anchor seq {$seq} matches.");
            }
        }

        Cache::put(Tenancy::cacheKey(self::CACHE_KEY), $r + ['checked_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')], now()->addHours(3));
        AuditLog::record('check.run', ['check' => 'chain', 'ok' => ! $problems, 'events' => (int) $r['checked'], 'head' => $r['head'], 'detail' => $problems ? mb_substr(implode(' | ', $problems), 0, 1000) : '']);
        Alerts::track('chain', $problems ? ['Audit chain check' => implode("\n", $problems)] : [], 'Audit chain check FAILED', 'All clear: the audit chain check passes again');
        if ($problems) {
            foreach ($problems as $p) {
                $this->error($p);
            }

            return self::FAILURE;
        }
        $this->info("Audit chain intact: {$r['checked']} events, head {$r['head']}. Every entry group still belongs to its owner.");

        return self::SUCCESS;
    }
}
