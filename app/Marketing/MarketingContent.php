<?php

namespace App\Marketing;

use App\Pricing\Catalog;

/** The website's words (resources/content/marketing.php) with today's prices filled in from the catalogue. */
class MarketingContent
{
    private ?array $catalog = null;

    public function __construct(private Catalog $catalogue) {}

    public function get(string $key): mixed
    {
        $value = require resource_path('content/marketing.php');

        return $this->fill(data_get($value, $key));
    }

    /** @return array<string, mixed> */
    public function catalog(): array
    {
        return $this->catalog ??= $this->catalogue->public();
    }

    public function package(string $key): ?array
    {
        return collect($this->catalog()['packages'])->firstWhere('key', $key);
    }

    /** The platform plan (one for every site), from the catalogue. */
    public function plan(): ?array
    {
        return collect($this->catalog()['plans'])->firstWhere('key', 'platform') ?? ($this->catalog()['plans'][0] ?? null);
    }

    /** @return array<string, string> */
    public function prices(): array
    {
        $plan = $this->plan();

        return [
            '{monthly}' => $plan['monthly_price'] ?? 'Price coming soon',
            '{per_order}' => $plan['per_order_fee'] ?? 'Price coming soon',
            '{we_build}' => $this->package('we_build')['setup_price'] ?? 'Price coming soon',
            '{bespoke_design}' => $this->package('bespoke_design')['setup_price'] ?? 'Price coming soon',
        ];
    }

    /** @param list<array{0:string, 1:string}> $faqs */
    /**
     * The page's structured data, ready for a <script type="application/ld+json">. Built here rather than in Blade:
     * Blade reads "@context" as its own directive.
     *
     * @param  list<array<string, mixed>>  $graph
     */
    public static function jsonLd(array $graph): string
    {
        return json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    }

    public static function faqSchema(array $faqs): array
    {
        return ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
        ], $faqs)];
    }

    /** Service + Offer markup for the setup options (prices from the catalogue). */
    public function packagesSchema(): array
    {
        $offers = collect($this->catalog()['packages'])->filter(fn ($p) => $p['setup_price_pence'] !== null)->map(fn ($p) => [
            '@type' => 'Offer', 'name' => $p['name'].' package', 'price' => number_format($p['setup_price_pence'] / 100, 2, '.', ''),
            'priceCurrency' => 'GBP', 'url' => 'https://rafflelabs.co.uk/pricing/#'.$p['key'],
            'description' => $p['description'] ?? null,
        ])->values()->all();

        return [
            '@type' => 'Service', 'name' => 'Prize competition website development', 'serviceType' => 'Raffle and prize competition website design and build',
            'provider' => ['@id' => 'https://rafflelabs.co.uk/#organization'], 'areaServed' => 'GB',
            'offers' => $offers,
        ];
    }

    private function fill(mixed $value): mixed
    {
        if (is_string($value)) {
            return strtr($value, $this->prices());
        }
        if (is_array($value)) {
            return array_map(fn ($v) => $this->fill($v), $value);
        }

        return $value;
    }
}
