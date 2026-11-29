<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaStorageTest extends TestCase
{
    public function test_the_bunny_disk_serves_images_from_the_pull_zone(): void
    {
        config(['filesystems.disks.bunny' => [
            'driver' => 'bunny', 'storage_zone' => 'rafflelabs-media', 'api_key' => 'test-key', 'region' => 'uk',
            'pull_zone_url' => 'https://media.rafflelabs.b-cdn.net/', 'root' => '',
        ]]);

        $this->assertSame(
            'https://media.rafflelabs.b-cdn.net/operators/7/brand/logo.png',
            Storage::disk('bunny')->url('operators/7/brand/logo.png'),
        );
    }

    public function test_images_are_copied_to_another_disk_once(): void
    {
        Storage::fake('public');
        Storage::fake('target');
        Storage::disk('public')->put('operators/1/brand/logo.png', 'logo');
        Storage::disk('public')->put('operators/2/competitions/car.jpg', 'car');
        Storage::disk('public')->put('elsewhere/ignore.txt', 'no');

        $this->artisan('media:copy', ['from' => 'public', 'to' => 'target'])->expectsOutputToContain('Copied 2, skipped 0')->assertSuccessful();
        Storage::disk('target')->assertExists(['operators/1/brand/logo.png', 'operators/2/competitions/car.jpg']);
        Storage::disk('target')->assertMissing('elsewhere/ignore.txt');

        $this->artisan('media:copy', ['from' => 'public', 'to' => 'target'])->expectsOutputToContain('Copied 0, skipped 2')->assertSuccessful();
    }
}
