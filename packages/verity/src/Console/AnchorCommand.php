<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Mail\PlainNotice;
use RaffleLabs\Verity\Services\Alerts;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Support\ChainRollback;

/**
 * Writes the audit chain's head (sequence number + hash) somewhere the database can't reach: an email to
 * VERITY_ANCHOR_EMAILS and a line in the anchor log. Anyone holding an old anchor can later run
 * `php artisan verity:verify-chain --expect=SEQ:HASH` (or compare it with the published audit events):
 * if someone with database access rewrote the chain, the anchored record no longer matches. The result is
 * recorded as a check.run event (after the anchored record) and failures alert.
 *
 * Scheduled twice (threat model G-9): daily with the email, and hourly with --local, which only writes
 * the log line (no email, and no check.run unless it fails, so the chain doesn't grow by 24 events a
 * day). The hourly line is what ChainRollback compares, so a database put back to an older copy is
 * noticed within the hour.
 */
class AnchorCommand extends Command
{
    use RunsForEachOperator;

    protected $signature = 'verity:anchor
        {--after-restore= : Why the last anchor is no longer in the chain (a database restored from a backup); recorded publicly as chain.restored}
        {--local : Only write the anchor log line (the hourly run): no email, and nothing recorded unless it fails}
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Record the audit chain head outside the database';

    public function handle(): int
    {
        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']));
    }

    public function handleForOperator(): int
    {
        $r = AuditLog::verifyChain();
        if (! $r['valid']) {
            return $this->fail_("Audit chain BROKEN at seq {$r['broken_at']}: {$r['reason']} — not anchoring.");
        }
        // Don't quietly anchor over a rollback: a new anchor would make the restored chain look normal.
        if ($rolledBack = ChainRollback::problem()) {
            $reason = trim((string) $this->option('after-restore'));
            if (mb_strlen($reason) < 10) {
                return $this->fail_($rolledBack.' Not anchoring. If the restore was deliberate, run verity:anchor --after-restore="why (at least 10 characters)".');
            }
            $last = ChainRollback::lastAnchor();
            AuditLog::record('chain.restored', ['previous_seq' => (int) ($last['seq'] ?? 0), 'previous_head' => (string) ($last['head'] ?? ''), 'reason' => mb_substr($reason, 0, 500)]);
            $r = AuditLog::verifyChain(); // anchor the chain with that record on it
        }
        $line = now()->utc()->format('Y-m-d\TH:i:s\Z')." seq={$r['checked']} head={$r['head']}";
        $path = ChainRollback::logPath();
        @mkdir(dirname($path), 0775, true);
        $logged = @file_put_contents($path, $line.PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
        $problem = $logged ? null : "Could not write {$path}.";

        if ($this->option('local')) {
            if ($problem) {
                return $this->fail_($problem."\n\n".$line, ['seq' => (int) $r['checked'], 'head' => $r['head'], 'mailed' => false]);
            }
            Alerts::track('anchor', [], 'Audit chain anchor FAILED', 'All clear: the audit chain anchor works again');
            $this->info("Anchored locally {$line}");

            return self::SUCCESS;
        }

        $to = (array) config('verity.anchor_recipients');
        $mailed = false;
        if ($to) {
            $body = "Verity audit chain anchor\n\n{$line}\n\n"
                ."Keep this email. To check the record still matches later:\n"
                ."  php artisan verity:verify-chain --expect={$r['checked']}:{$r['head']}\n"
                ."or compare seq {$r['checked']} in the published audit events (".config('verity.verify_url').") with the hash above.\n";
            try {
                Mail::to($to)->send(new PlainNotice("Verity audit chain anchor {$r['checked']}", $body));
                $mailed = true;
            } catch (\Throwable $e) {
                report($e);
                $problem = 'Could not email the anchor: '.$e->getMessage();
            }
        } else {
            $this->warn('VERITY_ANCHOR_EMAILS is not set: the anchor is only in the local anchor log.');
        }

        AuditLog::record('check.run', ['check' => 'anchor', 'ok' => $problem === null, 'seq' => (int) $r['checked'], 'head' => $r['head'], 'mailed' => $mailed, 'detail' => (string) $problem]);
        Alerts::track('anchor', $problem ? ['Audit chain anchor' => $problem."\n\n".$line] : [], 'Audit chain anchor FAILED', 'All clear: the audit chain anchor works again');
        if ($problem) {
            $this->error($problem);

            return self::FAILURE;
        }
        $this->info("Anchored {$line}");

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $extra */
    private function fail_(string $msg, array $extra = []): int
    {
        $this->error($msg);
        AuditLog::record('check.run', ['check' => 'anchor', 'ok' => false] + $extra + ['detail' => mb_substr($msg, 0, 1000)]);
        Alerts::track('anchor', ['Audit chain anchor' => $msg], 'Audit chain anchor FAILED', 'All clear: the audit chain anchor works again');

        return self::FAILURE;
    }
}
