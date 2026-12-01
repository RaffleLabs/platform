<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * Run on every production deploy (add `php artisan platform:launch-check` to the Forge deploy script, after
 * migrations). Fails loudly if the marketing site would tell search engines the wrong address or stay out of search.
 * Elsewhere (staging, local) it reports what it finds and only warns.
 */
class LaunchCheck extends Command
{
    protected $signature = 'platform:launch-check';

    protected $description = 'Check the marketing site is set up for search: live domain, indexable, canonical, sitemap and robots.txt';

    /** @var list<string> */
    private array $failures = [];

    public function handle(Kernel $kernel): int
    {
        $this->failures = [];
        $live = config('platform.live_marketing_host');
        $host = config('platform.marketing_host');
        $production = app()->isProduction();
        $base = "https://{$host}";

        $this->line('Environment: '.app()->environment().' · marketing host: '.$host.' · noindex: '.(config('platform.noindex') ? 'on' : 'off'));

        if ($production) {
            $this->check($host === $live, "PLATFORM_MARKETING_HOST is {$live}", "PLATFORM_MARKETING_HOST is \"{$host}\", not {$live}");
            $this->check(! config('platform.noindex'), 'PLATFORM_NOINDEX is off', 'PLATFORM_NOINDEX is on: the whole site is blocked from search engines');
        } elseif (! config('platform.noindex')) {
            $this->warn('  ! Not production and PLATFORM_NOINDEX is off: if this copy is public, search engines could index it.');
        }

        $get = function (string $path) use ($kernel, $base) {
            $response = $kernel->handle(Request::create($base.$path));

            return [$response->getStatusCode(), (string) $response->getContent(), (string) $response->headers->get('X-Robots-Tag')];
        };

        [$status, $html, $header] = $get('/');
        preg_match('#<link rel="canonical" href="([^"]+)"#', $html, $canonical);
        preg_match('#<meta name="robots" content="([^"]+)"#', $html, $meta);
        $this->check($status === 200, 'Home page returns 200', "Home page returns {$status}");
        $this->check(($canonical[1] ?? null) === "{$base}/", "Home canonical is {$base}/", 'Home canonical is '.($canonical[1] ?? 'missing'));
        if ($production) {
            $this->check(! str_contains($meta[1] ?? '', 'noindex') && ! str_contains($header, 'noindex'), 'Home page is indexable', "Home page says noindex ({$header} {$meta[1]})");
        }

        [$status, $xml] = $get('/sitemap.xml');
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $locs);
        $foreign = array_filter($locs[1], fn ($u) => ! str_starts_with($u, "{$base}/"));
        $this->check($status === 200 && count($locs[1]) > 0, 'Sitemap returns '.count($locs[1]).' URLs', "Sitemap returns {$status} with ".count($locs[1]).' URLs');
        $this->check($foreign === [], "Every sitemap URL is on {$base}", 'Sitemap URLs on another host: '.implode(', ', array_slice($foreign, 0, 3)));

        [$status, $robots] = $get('/robots.txt');
        $this->check(str_contains($robots, "Sitemap: {$base}/sitemap.xml"), "robots.txt points to {$base}/sitemap.xml", 'robots.txt has no Sitemap line for '.$base);
        if ($production) {
            $this->check(! preg_match('#^Disallow: /\s*$#m', $robots), 'robots.txt allows crawling', 'robots.txt blocks the whole site (Disallow: /)');
        }

        if ($this->failures) {
            $this->newLine();
            $this->error(' LAUNCH CHECK FAILED: '.count($this->failures).' problem(s) ');
            foreach ($this->failures as $f) {
                $this->error("  ✗ {$f}");
            }

            return $production ? self::FAILURE : self::SUCCESS;
        }
        $this->info('Launch check passed.');

        return self::SUCCESS;
    }

    private function check(bool $ok, string $pass, string $fail): void
    {
        if ($ok) {
            $this->line("  <fg=green>✓</> {$pass}");
        } else {
            $this->line("  <fg=red>✗</> {$fail}");
            $this->failures[] = $fail;
        }
    }
}
