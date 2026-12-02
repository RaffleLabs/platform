<?php

namespace App\Console\Commands;

use App\Marketing\MarketingContent;
use Illuminate\Console\Command;

/**
 * Draws a 1200×630 sharing image (Facebook, LinkedIn, WhatsApp, X) for every guide and migration page into
 * public/images/og/. Run it after adding or retitling a guide: `php artisan marketing:social-images`.
 * Uses the background and Inter fonts in resources/og (SIL Open Font Licence).
 */
class MakeSocialImages extends Command
{
    protected $signature = 'marketing:social-images';

    protected $description = 'Draw sharing images for guides and migration pages (public/images/og)';

    public function handle(MarketingContent $content): int
    {
        $made = 0;
        foreach ($content->guides() as $slug => $g) {
            $this->draw("guides/{$slug}.png", 'Guide', $g['h1'], $g['minutes'].' min read · Updated '.date('j F Y', strtotime($g['updated'])));
            $made++;
        }
        $this->draw('migrate/index.png', 'Migration', 'Move your competition site to RaffleLabs', 'Customers, site credit and domain moved for you');
        foreach ($content->migrations('providers') as $slug => $p) {
            $this->draw("migrate/{$slug}.png", 'Migration', $p['h1'].' to RaffleLabs', 'Your customers, site credit and domain, moved between draws');
            $made++;
        }
        $this->draw('compare.png', 'Compare', 'Competition website platforms compared', 'UK prices from each provider, side by side');
        $this->info('Drew '.($made + 2).' images in public/images/og.');

        return self::SUCCESS;
    }

    private function draw(string $file, string $label, string $title, string $sub): void
    {
        $dir = resource_path('og');
        $img = imagecreatefrompng("{$dir}/background.png");
        $white = imagecolorallocate($img, 237, 237, 239);
        $lime = imagecolorallocate($img, 180, 240, 60);
        $muted = imagecolorallocate($img, 168, 172, 180);
        $grey = imagecolorallocate($img, 113, 117, 126);
        $pillBg = imagecolorallocate($img, 28, 36, 14);
        $pillLine = imagecolorallocate($img, 110, 150, 30);
        [$bold, $semi, $medium] = ["{$dir}/InterDisplay-ExtraBold.otf", "{$dir}/Inter-SemiBold.otf", "{$dir}/Inter-Medium.otf"];

        // Pill
        $box = imagettfbbox(20, 0, $semi, $label);
        $w = $box[2] - $box[0];
        imagefilledrectangle($img, 80, 190, 80 + $w + 36, 230, $pillBg);
        imagerectangle($img, 80, 190, 80 + $w + 36, 230, $pillLine);
        imagettftext($img, 20, 0, 98, 219, $lime, $semi, $label);

        // Title: big on two lines if it fits, otherwise smaller on three (1040px wide)
        foreach ([64, 58, 50, 46, 42] as $size) {
            $lines = $this->wrap($title, $bold, $size, 1040);
            if (count($lines) <= ($size >= 58 ? 2 : 3)) {
                break;
            }
        }
        $y = 250 + $size;
        foreach (array_slice($lines, 0, 3) as $line) {
            imagettftext($img, $size, 0, 80, $y, $white, $bold, $line);
            $y += (int) round($size * 1.18);
        }

        imagettftext($img, 24, 0, 80, 520, $muted, $medium, $sub);
        imagettftext($img, 22, 0, 80, 570, $grey, $semi, 'rafflelabs.co.uk');

        $path = public_path("images/og/{$file}");
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        imagepng($img, $path, 9);
        imagedestroy($img);
    }

    /** @return list<string> */
    private function wrap(string $text, string $font, int $size, int $max): array
    {
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $try = trim(end($lines).' '.$word);
            $box = imagettfbbox($size, 0, $font, $try);
            if ($max < $box[2] - $box[0] && end($lines) !== '') {
                $lines[] = $word;
            } else {
                $lines[count($lines) - 1] = $try;
            }
        }

        return $lines;
    }
}
