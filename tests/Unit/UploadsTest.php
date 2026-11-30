<?php

namespace Tests\Unit;

use App\Media\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadsTest extends TestCase
{
    public function test_large_photos_are_scaled_down_and_saved_as_webp(): void
    {
        Storage::fake('public');
        config(['platform.media_disk' => 'public']);

        $path = Uploads::image(UploadedFile::fake()->image('car.jpg', 3000, 2000), 'operators/1/competitions', 1600);

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1600, 1066], [$w, $h]);
    }

    public function test_small_images_keep_their_size_and_gifs_are_left_alone(): void
    {
        Storage::fake('public');
        config(['platform.media_disk' => 'public']);

        $png = Uploads::image(UploadedFile::fake()->image('logo.png', 400, 120), 'operators/1/brand', 800);
        $this->assertSame([400, 120], array_slice(getimagesizefromstring(Storage::disk('public')->get($png)), 0, 2));

        $gif = Uploads::image(UploadedFile::fake()->image('banner.gif', 600, 200), 'operators/1/sections', 2000);
        $this->assertStringEndsWith('.gif', $gif);
    }
}
