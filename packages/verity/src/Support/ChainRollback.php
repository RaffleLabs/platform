<?php

namespace RaffleLabs\Verity\Support;

use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * Notices the database being put back to an older copy (a restored backup, a rolled-back disk) or the
 * chain being rewritten, without waiting for someone to compare an anchor email by hand.
 *
 * verity:anchor writes the chain head to the anchor log (VERITY_ANCHOR_LOG, default
 * storage/logs/verity-anchors.log) every hour and every day. That file isn't in the database, so
 * restoring the database doesn't restore it. If the last anchor's sequence number is no longer in the
 * chain, or holds a different hash, the chain the site is serving isn't the one it anchored.
 * verity:verify-chain reports that hourly (and alerts), and verity:anchor refuses to anchor over it
 * until someone records why (`--after-restore="…"`, chained as chain.restored).
 *
 * On by default in production (VERITY_ANCHOR_LOG_CHECK). It doesn't stop someone with a shell editing
 * the log file too: the anchor emails to independent people (VERITY_ANCHOR_EMAILS) cover that.
 */
final class ChainRollback
{
    public static function enabled(): bool
    {
        $v = config('verity.anchor_log_check');

        return $v === null || $v === '' ? app()->isProduction() : filter_var($v, FILTER_VALIDATE_BOOL);
    }

    public static function logPath(): string
    {
        return (string) (config('verity.anchor_log') ?: Tenancy::defaultAnchorLog());
    }

    /** @return array{seq:int, head:string, line:string}|null the last anchor written to the log */
    public static function lastAnchor(): ?array
    {
        $path = self::logPath();
        if (! is_file($path)) {
            return null;
        }
        $last = null;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('/seq=(\d+) head=([0-9a-f]{64})/', $line, $m)) {
                $last = ['seq' => (int) $m[1], 'head' => $m[2], 'line' => trim($line)];
            }
        }

        return $last;
    }

    /** What's wrong, or null when the last anchor is still in the chain (or the check is off). */
    public static function problem(): ?string
    {
        if (! self::enabled() || ! ($a = self::lastAnchor())) {
            return null;
        }
        $have = AuditEvent::query()->where('seq', $a['seq'])->value('hash');
        if ($have === null) {
            $max = (int) AuditEvent::query()->max('seq');

            return "The last anchor ({$a['line']}) is seq {$a['seq']}, but the chain now ends at seq {$max}: the database looks restored from an older copy.";
        }
        if (! hash_equals($a['head'], (string) $have)) {
            return "The last anchor ({$a['line']}) doesn't match seq {$a['seq']} in the chain any more: the chain was rewritten or restored from a different copy.";
        }

        return null;
    }
}
