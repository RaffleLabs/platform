<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Casts\SealedSeed;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Hunt;

/**
 * `verity:seal-seeds --new-key` prints a fresh VERITY_SEED_KEY to put in the environment.
 * `verity:seal-seeds` re-encrypts every stored server seed with the current seed key (run once after
 * setting VERITY_SEED_KEY). Seeds never leave memory and are never printed.
 */
class SealSeedsCommand extends Command
{
    use RunsForEachOperator;

    protected $signature = 'verity:seal-seeds {--new-key : just print a new key}
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Make a seed key, or re-encrypt stored seeds with the current one';

    public function handle(): int
    {
        if ($this->option('new-key')) {
            return (int) $this->laravel->call([$this, 'handleForOperator']);
        }

        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']));
    }

    public function handleForOperator(): int
    {
        if ($this->option('new-key')) {
            $this->line('VERITY_SEED_KEY=base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher', 'AES-256-CBC'))));
            $this->comment('Put it in the environment (never the database), keep a copy offline, then run php artisan verity:seal-seeds.');

            return self::SUCCESS;
        }
        if (! config('verity.seed_key')) {
            $this->error('VERITY_SEED_KEY is not set. Run php artisan verity:seal-seeds --new-key first.');

            return self::FAILURE;
        }
        $n = 0;
        Competition::query()->select(['id', 'server_seed'])->each(function (Competition $c) use (&$n) {
            $stored = $c->getRawOriginal('server_seed');
            if (is_string($stored) && $stored !== '' && ! SealedSeed::sealedWithCurrentKey($stored)) {
                DB::table('verity_competitions')->where('id', $c->id)->update(['server_seed' => SealedSeed::encrypter()->encryptString($c->server_seed)]);
                $n++;
            }
        });
        // Hunt seeds (spec §18) are sealed the same way; the guards let only the sealed value change.
        if (Schema::hasTable('verity_hunts')) {
            foreach (Hunt::query()->select(['id', 'hunt_seed'])->get() as $h) {
                $stored = $h->getRawOriginal('hunt_seed');
                if (is_string($stored) && $stored !== '' && ! SealedSeed::sealedWithCurrentKey($stored)) {
                    DB::table('verity_hunts')->where('id', $h->id)->update(['hunt_seed' => SealedSeed::encrypter()->encryptString($h->hunt_seed)]);
                    $n++;
                }
            }
        }
        $this->info("Re-sealed {$n} seed(s) with VERITY_SEED_KEY.");

        return self::SUCCESS;
    }
}
