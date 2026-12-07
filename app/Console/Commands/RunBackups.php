<?php

namespace App\Console\Commands;

use App\Models\Operator;
use App\Support\BackupCrypto;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Nightly backups of the central database and every operator's database.
 *
 * Each database is dumped (mysqldump with triggers, so Verity's guards come back too; a file copy for SQLite),
 * gzipped, encrypted with BACKUP_KEY and stored on the backups disk (a private Bunny storage zone in production,
 * never the public media zone) under {date}/{name}.sql.gz.enc. Backups older than backups.keep_days are removed.
 * Restore with `php artisan backups:decrypt`, then load the .sql into MySQL.
 */
class RunBackups extends Command
{
    protected $signature = 'backups:run {--only= : Back up one operator (its slug) instead of everything}';

    protected $description = 'Back up the central database and every operator database (encrypted, off-server)';

    public function handle(OperatorDatabase $databases): int
    {
        $key = BackupCrypto::key();
        if ($key === null) {
            $this->error('BACKUP_KEY is not set. Generate one with `php artisan backups:key` and keep a copy offline.');

            return self::FAILURE;
        }
        $disk = Storage::disk(config('backups.disk'));
        $date = Carbon::now('Europe/London')->format('Y-m-d');
        $tmp = storage_path('app/backups-tmp');
        File::ensureDirectoryExists($tmp);

        $targets = [];
        if (! $this->option('only')) {
            $targets['central'] = config('database.connections.'.config('platform.central_connection'));
        }
        Operator::query()->whereNotNull('database_provisioned_at')
            ->when($this->option('only'), fn ($q, $slug) => $q->where('slug', $slug))
            ->orderBy('id')->each(function (Operator $operator) use (&$targets, $databases) {
                $targets['operator-'.$operator->slug] = $databases->connectionConfig($operator);
            });

        $failed = [];
        foreach ($targets as $name => $connection) {
            $plain = "{$tmp}/{$name}.sql.gz";
            $sealed = "{$plain}.enc";
            try {
                $this->dump($connection, $plain);
                BackupCrypto::encryptFile($plain, $sealed, $key);
                $stream = fopen($sealed, 'rb');
                $ok = $disk->writeStream("{$date}/{$name}.sql.gz.enc", $stream);
                is_resource($stream) && fclose($stream);
                if (! $ok) {
                    throw new RuntimeException('The backups disk refused the upload.');
                }
                $this->line("Backed up {$name}");
            } catch (Throwable $e) {
                $failed[] = "{$name}: {$e->getMessage()}";
                $this->error("Failed {$name}: {$e->getMessage()}");
            } finally {
                File::delete([$plain, $sealed]);
            }
        }

        $this->prune($disk);

        if ($failed !== []) {
            // Reported, so the error alert emails RaffleLabs.
            report(new RuntimeException('Backups failed for '.count($failed).' database(s): '.implode('; ', $failed)));

            return self::FAILURE;
        }
        $this->info('Backed up '.count($targets).' database(s).');

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $c */
    private function dump(array $c, string $to): void
    {
        if ($c['driver'] === 'sqlite') {
            $source = $c['database'];
            if (! is_file($source)) {
                throw new RuntimeException("No database file at {$source}.");
            }
            $out = gzopen($to, 'wb6');
            $in = fopen($source, 'rb');
            while (! feof($in)) {
                gzwrite($out, (string) fread($in, 1 << 20));
            }
            fclose($in);
            gzclose($out);

            return;
        }

        $args = ['mysqldump', '--single-transaction', '--quick', '--routines', '--triggers', '--events', '--hex-blob', '--default-character-set=utf8mb4',
            '-h', (string) ($c['host'] ?? '127.0.0.1'), '-P', (string) ($c['port'] ?? 3306), '-u', (string) $c['username'], (string) $c['database']];
        $command = implode(' ', array_map('escapeshellarg', $args)).' | gzip -6 > '.escapeshellarg($to);
        $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) ($c['password'] ?? '')])->run(['bash', '-o', 'pipefail', '-c', $command]);
        if ($result->failed()) {
            throw new RuntimeException(trim($result->errorOutput()) ?: 'mysqldump failed.');
        }
    }

    private function prune(Filesystem $disk): void
    {
        $cutoff = Carbon::now('Europe/London')->subDays((int) config('backups.keep_days'))->format('Y-m-d');
        foreach ($disk->directories() as $dir) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dir) && $dir < $cutoff) {
                $disk->deleteDirectory($dir);
                $this->line("Removed backups from {$dir}");
            }
        }
    }
}
