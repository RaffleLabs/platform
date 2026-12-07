<?php

namespace App\Competitions;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Winner;
use App\Pricing\Money;
use App\Storefront\Theme;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A ready-made social post for a drawn competition: a square image (winner, ticket, prize, "verified") in the
 * site's colour, and a caption with the link to the public verification page. Operators download the image and
 * paste the caption into Facebook, Instagram or TikTok.
 */
class ResultPost
{
    public function caption(Operator $operator, Competition $competition): string
    {
        $winners = $this->winners($competition);
        $lines = ['🏆 '.$competition->title.': WINNER DRAWN 🏆', ''];
        foreach ($winners as $w) {
            $lines[] = sprintf('%s · ticket #%d%s', $w->prize_name, $w->ticket_number, $w->display_name ? ' · '.$w->display_name : '');
        }
        $lines[] = '';
        $lines[] = 'Congratulations! 🎉 Every draw is verified: check this one yourself here 👉 '.$operator->url('/verify/'.$competition->verity_ref);
        $lines[] = '';
        $lines[] = 'What’s live now: '.$operator->url('/competitions');
        $lines[] = '18+ · UK only · Free postal entry available';

        return implode("\n", $lines);
    }

    /** The square image as PNG bytes. */
    public function image(Operator $operator, Competition $competition): string
    {
        $dir = resource_path('og');
        [$bold, $semi, $medium] = ["{$dir}/InterDisplay-ExtraBold.otf", "{$dir}/Inter-SemiBold.otf", "{$dir}/Inter-Medium.otf"];
        $size = 1080;
        $img = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = $this->rgb((string) (Theme::for($operator)->get('brand') ?? '#7c5cff'));
        $bg = imagecolorallocate($img, 12, 12, 16);
        imagefill($img, 0, 0, $bg);

        // The prize picture across the top, darkened, when there is one.
        if ($photo = $this->photo($competition)) {
            $w = imagesx($photo);
            $h = imagesy($photo);
            $cropH = (int) min($h, $w * 0.62);
            imagecopyresampled($img, $photo, 0, 0, 0, (int) (($h - $cropH) / 2), $size, (int) ($size * 0.62), $w, $cropH);
            imagedestroy($photo);
        }
        for ($y = 0; $y < $size; $y++) { // fade to the background towards the bottom
            $alpha = (int) max(0, min(127, 127 - ($y / $size) * 160));
            imageline($img, 0, $y, $size, $y, imagecolorallocatealpha($img, 12, 12, 16, $alpha));
        }

        $brand = imagecolorallocate($img, $r, $g, $b);
        $white = imagecolorallocate($img, 245, 245, 247);
        $muted = imagecolorallocate($img, 170, 172, 180);
        imagefilledrectangle($img, 72, 560, 72 + 260, 612, $brand);
        imagettftext($img, 26, 0, 96, 598, $this->onBrand($img, $r, $g, $b), $semi, 'WINNER DRAWN');

        $title = mb_strtoupper($competition->title);
        $fontSize = 64;
        while ($fontSize > 34 && (imagettfbbox($fontSize, 0, $bold, $title)[2] ?? 0) > $size - 144) {
            $fontSize -= 4;
        }
        imagettftext($img, $fontSize, 0, 72, 700, $white, $bold, $title);

        $y = 790;
        foreach ($this->winners($competition)->take(3) as $w) {
            imagettftext($img, 40, 0, 72, $y, $brand, $bold, 'Ticket #'.number_format($w->ticket_number));
            $who = trim(($w->display_name ?: 'Winner').' · '.$w->prize_name.($w->prize_value_pence ? ' ('.Money::format($w->prize_value_pence).')' : ''));
            imagettftext($img, 26, 0, 72, $y + 44, $white, $medium, mb_strimwidth($who, 0, 60, '…'));
            $y += 110;
        }

        imagettftext($img, 22, 0, 72, $size - 72, $muted, $semi, 'Verified draw · '.preg_replace('#^https?://#', '', rtrim($operator->url(), '/')));
        imagettftext($img, 22, 0, $size - 72 - (imagettfbbox(22, 0, $semi, $operator->name)[2] ?? 0), $size - 72, $white, $semi, $operator->name);

        ob_start();
        imagepng($img, null, 6);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** @return Collection<int, Winner> */
    private function winners(Competition $competition)
    {
        return Winner::where('competition_id', $competition->id)->where('kind', 'end')->where('claim_status', '!=', 'forfeited')->orderBy('position')->get();
    }

    private function photo(Competition $competition): ?\GdImage
    {
        if (! $competition->image_path) {
            return null;
        }
        try {
            $bytes = Storage::disk(config('platform.media_disk'))->get($competition->image_path);
            $image = $bytes ? @imagecreatefromstring($bytes) : false;

            return $image ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0:int,1:int,2:int} */
    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return strlen($hex) === 6 ? [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))] : [124, 92, 255];
    }

    private function onBrand(\GdImage $img, int $r, int $g, int $b): int
    {
        return ($r * 299 + $g * 587 + $b * 114) / 1000 > 150 ? imagecolorallocate($img, 12, 12, 16) : imagecolorallocate($img, 255, 255, 255);
    }
}
