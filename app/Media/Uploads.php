<?php

namespace App\Media;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores an uploaded image ready for the web: scaled down to a sensible width, turned the right way up, saved as
 * WebP, and stripped of metadata (phone photos carry the GPS location they were taken at). GIFs are stored as they
 * are so animations keep working, and anything GD can't read falls back to storing the original file.
 */
class Uploads
{
    public static function image(UploadedFile $file, string $directory, int $maxWidth = 1600, int $quality = 82): string
    {
        $disk = (string) config('platform.media_disk');
        $type = strtolower((string) $file->getMimeType());

        if (! function_exists('imagewebp') || ! in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $file->store($directory, $disk);
        }

        try {
            $image = self::load($file->getRealPath(), $type);
            if (! $image) {
                return $file->store($directory, $disk);
            }
            $image = self::orient($image, $file->getRealPath(), $type);
            if (imagesx($image) > $maxWidth) {
                $scaled = imagescale($image, $maxWidth, -1, IMG_BICUBIC);
                if ($scaled instanceof GdImage) {
                    $image = $scaled;
                }
            }
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            imagewebp($image, null, $quality);
            $bytes = (string) ob_get_clean();
            if ($bytes === '') {
                return $file->store($directory, $disk);
            }

            $path = trim($directory, '/').'/'.Str::random(40).'.webp';
            Storage::disk($disk)->put($path, $bytes, ['visibility' => 'public', 'mimetype' => 'image/webp']);

            return $path;
        } catch (Throwable $e) {
            report($e);

            return $file->store($directory, $disk);
        }
    }

    private static function load(string $path, string $type): ?GdImage
    {
        $image = match ($type) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };

        return $image instanceof GdImage ? $image : null;
    }

    /** Phone photos are often stored sideways with a flag saying which way is up. */
    private static function orient(GdImage $image, string $path, string $type): GdImage
    {
        if ($type !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }
}
