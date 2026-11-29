<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use RaffleLabs\Verity\Support\CodeFingerprint;
use RaffleLabs\Verity\Support\SecurityChecks;

/**
 * Pre-flight check of the settings the draw's integrity depends on, and of the code: the engine and draw
 * path are compared with SOURCE-MANIFEST.txt and the fingerprints recorded on the audit chain. Fails
 * (exit 1) on anything marked FAIL when APP_ENV=production (or always, with --strict).
 */
class CheckCommand extends Command
{
    use RunsForEachOperator;

    protected $signature = 'verity:check {--strict : Exit 1 on any FAIL whatever the environment} {--json : Print the rows as JSON}
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Check the settings and code Verity relies on for a fair, verifiable draw';

    public function handle(): int
    {
        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']));
    }

    public function handleForOperator(): int
    {
        $rows = SecurityChecks::runAndRecord();
        $fp = CodeFingerprint::current();
        $fail = (bool) array_filter($rows, fn ($r) => ! $r['ok'] && $r['level'] === 'FAIL');
        if ($this->option('json')) {
            $this->line((string) json_encode(['version' => CodeFingerprint::version()] + $fp + ['ok' => ! $fail, 'checks' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line('Verity '.CodeFingerprint::version().' ('.app()->environment().')'."  engine {$fp['engine_sha256']}  draw path {$fp['draw_path_sha256']}");
            foreach ($rows as $r) {
                $tag = $r['ok'] ? '<info> ok </info>' : ($r['level'] === 'FAIL' ? '<error>FAIL</error>' : '<comment>warn</comment>');
                $this->line("{$tag} {$r['label']}".(! $r['ok'] && $r['note'] ? " — {$r['note']}" : ''));
            }
        }

        return $fail && (app()->isProduction() || $this->option('strict')) ? self::FAILURE : self::SUCCESS;
    }
}
