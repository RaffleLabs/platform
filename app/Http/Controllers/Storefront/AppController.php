<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\PushSubscription;
use App\Storefront\Push;
use App\Storefront\Theme;
use App\Support\OutboundUrl;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The operator's site as an installable app: its manifest, icon and service worker, and switching
 * notifications on or off. On Android and desktop it installs from the browser; on iPhone, from Share → Add to
 * Home Screen (iOS 16.4+ for notifications).
 */
class AppController extends Controller
{
    public function __construct(private CurrentOperator $current) {}

    public function manifest(): JsonResponse
    {
        $operator = $this->current->get();
        $theme = Theme::for($operator);

        return response()->json([
            'name' => $operator->name,
            'short_name' => mb_strimwidth($operator->name, 0, 12, ''),
            'description' => (string) $theme->get('tagline'),
            'start_url' => '/?source=app',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => (string) $theme->get('background'),
            'theme_color' => (string) $theme->get('background'),
            'icons' => [
                ['src' => '/app-icon.png?v='.$this->iconVersion(), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/app-icon.png?v='.$this->iconVersion().'&m=1', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** A square icon: the site's logo on its background colour (or its initials when there's no logo). */
    public function icon(): Response
    {
        $operator = $this->current->get();
        $theme = Theme::for($operator);
        $png = Cache::remember("app-icon:{$operator->id}:".$this->iconVersion(), now()->addDay(), function () use ($operator, $theme) {
            $size = 512;
            $img = imagecreatetruecolor($size, $size);
            [$r, $g, $b] = $this->rgb((string) $theme->get('background'));
            imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
            $logo = null;
            try {
                $path = $theme->get('logo_path');
                $bytes = $path ? Storage::disk(config('platform.media_disk'))->get($path) : null;
                $logo = $bytes ? @imagecreatefromstring($bytes) : null;
            } catch (Throwable) {
                $logo = null;
            }
            if ($logo) {
                $w = imagesx($logo);
                $h = imagesy($logo);
                $scale = min(($size * 0.7) / $w, ($size * 0.7) / $h);
                $dw = (int) ($w * $scale);
                $dh = (int) ($h * $scale);
                imagecopyresampled($img, $logo, (int) (($size - $dw) / 2), (int) (($size - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
            } else {
                [$br, $bg, $bb] = $this->rgb((string) ($theme->get('brand') ?? '#7c5cff'));
                $initials = mb_strtoupper(collect(preg_split('/\s+/', $operator->name))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
                $font = resource_path('og/InterDisplay-ExtraBold.otf');
                $box = imagettfbbox(190, 0, $font, $initials);
                imagettftext($img, 190, 0, (int) (($size - ($box[2] - $box[0])) / 2), 330, imagecolorallocate($img, $br, $bg, $bb), $font, $initials);
            }
            ob_start();
            imagepng($img);
            imagedestroy($img);

            return base64_encode((string) ob_get_clean());
        });

        return response(base64_decode($png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function worker(): Response
    {
        return response(view('storefront.app.sw')->render(), 200, ['Content-Type' => 'application/javascript', 'Cache-Control' => 'no-cache', 'Service-Worker-Allowed' => '/']);
    }

    public function subscribe(Request $request): JsonResponse
    {
        abort_unless(Push::configured(), 404);
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:500', 'starts_with:https://', function (string $attribute, mixed $value, \Closure $fail) {
                if (! OutboundUrl::isPushEndpoint((string) $value)) {
                    $fail('That isn’t a browser push service.'); // so nobody can make us send requests anywhere else
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:60'],
        ]);
        PushSubscription::updateOrCreate(['endpoint' => $data['endpoint']], [
            'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'], 'customer_id' => $request->user('customer')?->id,
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $request->validate(['endpoint' => ['required', 'string', 'max:500']]);
        PushSubscription::where('endpoint', $request->input('endpoint'))->delete();

        return response()->json(['ok' => true]);
    }

    private function iconVersion(): string
    {
        return substr(md5((string) Theme::for($this->current->get())->get('logo_path').(string) Theme::for($this->current->get())->get('background')), 0, 8);
    }

    /** @return array{0:int,1:int,2:int} */
    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return strlen($hex) === 6 ? [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))] : [12, 12, 16];
    }
}
