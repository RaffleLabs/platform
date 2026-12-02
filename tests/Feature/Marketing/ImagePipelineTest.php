<?php

namespace Tests\Feature\Marketing;

use App\Marketing\MarketingImages;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Stage 5 of the SEO plan: originals become responsive WebP/JPEG (and AVIF where supported) with dimensions. */
class ImagePipelineTest extends TestCase
{
    private string $from;

    private string $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->from = storage_path('framework/testing/img-in');
        $this->to = storage_path('framework/testing/img-out');
        File::deleteDirectory($this->from);
        File::deleteDirectory($this->to);
        File::ensureDirectoryExists($this->from.'/portfolio');
        $img = imagecreatetruecolor(1200, 750);
        imagefill($img, 0, 0, imagecolorallocate($img, 180, 240, 60));
        imagejpeg($img, $this->from.'/portfolio/demo-site.jpg');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->from);
        File::deleteDirectory($this->to);
        MarketingImages::forget();
        parent::tearDown();
    }

    public function test_originals_are_resized_without_upscaling_and_listed_in_a_manifest(): void
    {
        $this->artisan('marketing:images', ['--from' => $this->from, '--to' => $this->to])->assertSuccessful();

        $manifest = json_decode(File::get($this->to.'/manifest.json'), true);
        $this->assertSame(['width' => 1200, 'height' => 750, 'widths' => [480, 960, 1200]], array_intersect_key($manifest['portfolio/demo-site'], array_flip(['width', 'height', 'widths'])));
        foreach ([480, 960, 1200] as $w) {
            $this->assertFileExists("{$this->to}/portfolio/demo-site-{$w}.webp");
            $this->assertFileExists("{$this->to}/portfolio/demo-site-{$w}.jpg");
            $this->assertSame($w, getimagesize("{$this->to}/portfolio/demo-site-{$w}.jpg")[0]);
        }
        $this->assertSame(function_exists('imageavif'), in_array('avif', $manifest['portfolio/demo-site']['formats'], true));
    }

    public function test_the_component_renders_a_responsive_picture_with_dimensions_and_lazy_loading(): void
    {
        $this->artisan('marketing:images', ['--from' => $this->from, '--to' => $this->to])->assertSuccessful();
        File::ensureDirectoryExists(public_path('images/m'));
        $real = public_path('images/m/manifest.json');
        $backup = is_file($real) ? File::get($real) : null;
        File::copy($this->to.'/manifest.json', $real);
        MarketingImages::forget();

        try {
            $html = Blade::render('<x-mk.img name="portfolio/demo-site" alt="The demo homepage" />');
            $this->assertStringContainsString('<source type="image/webp" srcset="/images/m/portfolio/demo-site-480.webp 480w, /images/m/portfolio/demo-site-960.webp 960w, /images/m/portfolio/demo-site-1200.webp 1200w"', $html);
            $this->assertStringContainsString('src="/images/m/portfolio/demo-site-960.jpg"', $html);
            $this->assertStringContainsString('alt="The demo homepage"', $html);
            $this->assertStringContainsString('width="1200" height="750"', $html);
            $this->assertStringContainsString('loading="lazy"', $html);

            $top = Blade::render('<x-mk.img name="portfolio/demo-site" alt="Top" :priority="true" />');
            $this->assertStringContainsString('fetchpriority="high"', $top);
            $this->assertStringNotContainsString('loading="lazy"', $top);

            $this->assertSame('', trim(Blade::render('<x-mk.img name="portfolio/not-made-yet" alt="x" />')), 'a missing image renders nothing');
        } finally {
            $backup === null ? File::delete($real) : File::put($real, $backup);
            MarketingImages::forget();
        }
    }
}
