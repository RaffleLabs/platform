<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * The marketing site's image pipeline. Put an original photo or screenshot (JPEG, PNG or WebP) in
 * resources/images/marketing, in a folder if you like (portfolio/vaultnine.jpg, guides/claw-machine.png), then run
 * `php artisan marketing:images`. Each one is resized to a few widths (never larger than the original) and saved
 * as WebP and JPEG, plus AVIF where this server's PHP supports it, in public/images/m. A manifest records the
 * sizes, and <x-mk.img name="portfolio/vaultnine" alt="..."> turns it into a responsive <picture> with width and
 * height set, lazy loading below the fold and AVIF/WebP for browsers that take them.
 */
class MakeMarketingImages extends Command
{
    protected $signature = 'marketing:images {--from= : Folder of originals} {--to= : Output folder} {--force : Remake images that already exist}';

    protected $description = 'Resize marketing images into AVIF/WebP/JPEG at several widths (public/images/m)';

    /** Widths we make, in CSS pixels × device pixels: phones, tablets/laptops, large screens. */
    public const WIDTHS = [480, 960, 1600];

    public function handle(): int
    {
        $from = $this->option('from') ?: resource_path('images/marketing');
        $to = $this->option('to') ?: public_path('images/m');
        if (! is_dir($from)) {
            $this->warn("No originals yet: put images in {$from} and run this again.");

            return self::SUCCESS;
        }
        File::ensureDirectoryExists($to);
        $avif = function_exists('imageavif');
        if (! $avif) {
            $this->warn('This PHP can’t write AVIF, so only WebP and JPEG are made. Run it again on a server with AVIF support to add it.');
        }

        $manifest = [];
        foreach (File::allFiles($from) as $file) {
            if (! in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }
            $name = trim(str_replace('\\', '/', $file->getRelativePath()).'/'.$file->getFilenameWithoutExtension(), '/');
            $src = $this->load($file->getPathname());
            if (! $src) {
                $this->error("Couldn’t read {$name}");

                continue;
            }
            [$w, $h] = [imagesx($src), imagesy($src)];
            $widths = array_values(array_unique(array_map(fn ($x) => min($x, $w), self::WIDTHS)));
            $formats = $avif ? ['avif', 'webp', 'jpg'] : ['webp', 'jpg'];
            foreach ($widths as $width) {
                $height = (int) round($h * $width / $w);
                $resized = imagecreatetruecolor($width, $height);
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $src, 0, 0, 0, 0, $width, $height, $w, $h);
                foreach ($formats as $format) {
                    $out = "{$to}/{$name}-{$width}.{$format}";
                    if (! $this->option('force') && is_file($out)) {
                        continue;
                    }
                    File::ensureDirectoryExists(dirname($out));
                    match ($format) {
                        'avif' => imageavif($resized, $out, 55),
                        'webp' => imagewebp($resized, $out, 78),
                        'jpg' => $this->jpeg($resized, $out),
                    };
                }
                imagedestroy($resized);
            }
            imagedestroy($src);
            $manifest[$name] = ['width' => $w, 'height' => $h, 'widths' => $widths, 'formats' => $formats];
            $this->line("  {$name}: ".implode(', ', $widths).' px, '.implode('/', $formats));
        }
        ksort($manifest);
        File::put("{$to}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        $this->info(count($manifest).' images ready in '.$to);

        return self::SUCCESS;
    }

    private function load(string $path): \GdImage|false
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => imagecreatefrompng($path),
            'webp' => imagecreatefromwebp($path),
            default => imagecreatefromjpeg($path),
        };
    }

    /** JPEG has no transparency, so transparent areas go on the site's dark background. */
    private function jpeg(\GdImage $img, string $out): void
    {
        $flat = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 9, 9, 11));
        imagecopy($flat, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        imageinterlace($flat, true);
        imagejpeg($flat, $out, 80);
        imagedestroy($flat);
    }
}
