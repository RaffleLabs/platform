<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Copies operators' images (logos, competition photos, section images) from one disk to another, e.g. from the
 * server's own disk to Bunny Storage before switching PLATFORM_MEDIA_DISK. Files are stored under the same paths, so
 * nothing in the database changes. Files already on the target with the same size are skipped, so it is safe to rerun.
 */
class CopyMedia extends Command
{
    protected $signature = 'media:copy {from=public : Disk to copy from} {to=bunny : Disk to copy to} {--dry-run : List what would be copied}';

    protected $description = "Copy operators' images to another storage disk (e.g. Bunny) before switching to it";

    public function handle(): int
    {
        $from = Storage::disk($this->argument('from'));
        $to = Storage::disk($this->argument('to'));
        $files = $from->allFiles('operators');
        $copied = $skipped = $failed = 0;

        $this->info(count($files).' files under operators/ on "'.$this->argument('from').'".');
        foreach ($files as $path) {
            if ($to->exists($path) && $to->size($path) === $from->size($path)) {
                $skipped++;

                continue;
            }
            if ($this->option('dry-run')) {
                $this->line("Would copy {$path}");
                $copied++;

                continue;
            }
            $stream = $from->readStream($path);
            $ok = $stream !== null && $to->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $ok ? $copied++ : $failed++;
            if (! $ok) {
                $this->error("Couldn't copy {$path}");
            }
        }

        $this->info(($this->option('dry-run') ? 'Would copy' : 'Copied')." {$copied}, skipped {$skipped} already there, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
