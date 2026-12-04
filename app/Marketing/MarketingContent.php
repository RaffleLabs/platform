<?php

namespace App\Marketing;

use App\Pricing\Catalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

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

    /** Moving to RaffleLabs (resources/content/migrations.php), with today's prices filled in. */
    public function migrations(?string $key = null): mixed
    {
        $value = require resource_path('content/migrations.php');

        return $this->fill($key === null ? $value : data_get($value, $key));
    }

    /** The oldest date we checked any other provider's published prices (UK date, e.g. "1 December 2026"). */
    public function pricesChecked(): string
    {
        $dates = array_merge(
            array_column($this->migrations('providers'), 'checked'),
            array_column($this->migrations('compare.sources'), 2),
        );

        return self::checkedOn(min($dates));
    }

    /** "2026-12-01" → "1 December 2026". */
    public static function checkedOn(string $iso): string
    {
        return Carbon::parse($iso)->format('j F Y');
    }

    /**
     * Guides (resources/content/guides.php), with the optional fields filled in: author, sources, legal notice flag,
     * keywords, a stable id per section (its slug unless set), the word count and the reading time worked out from it.
     */
    public function guides(?string $slug = null): mixed
    {
        $all = array_map(fn (array $g) => $this->normaliseGuide($g), $this->fill(require resource_path('content/guides.php')));
        // A section's 'more' names the guide that covers it in depth; it only shows once that guide exists.
        foreach ($all as $key => $g) {
            foreach ($g['sections'] as $i => $sec) {
                $more = $sec['more'] ?? null;
                $all[$key]['sections'][$i]['more'] = $more && isset($all[$more])
                    ? ['url' => '/guides/'.$more.'/', 'title' => $all[$more]['h1']]
                    : null;
            }
        }

        return $slug === null ? $all : ($all[$slug] ?? null);
    }

    /** The long-form case study for a portfolio entry (resources/content/case-studies.php), or null if it has none. */
    public function caseStudy(string $slug): ?array
    {
        return (require resource_path('content/case-studies.php'))[$slug] ?? null;
    }

    /** The glossary (resources/content/glossary.php), alphabetical by term. */
    public function glossary(): array
    {
        $terms = require resource_path('content/glossary.php');
        uasort($terms, fn ($a, $b) => strcasecmp($a['term'], $b['term']));

        return $terms;
    }

    /** An author from marketing.php → authors (name, role, one-line bio, profile links). */
    public function author(?string $key): ?array
    {
        return $key ? ($this->get('authors')[$key] ?? null) : null;
    }

    private function normaliseGuide(array $g): array
    {
        $g += ['author' => 'liam', 'sources' => [], 'legal' => false, 'keywords' => ['primary' => null, 'secondary' => []], 'cta' => null, 'faqs' => [], 'related' => []];
        $text = [$g['answer']];
        foreach ($g['sections'] as $i => $sec) {
            $g['sections'][$i]['id'] = $sec['id'] ?? Str::slug($sec['h']);
            array_push($text, $sec['h'], ...($sec['p'] ?? []), ...($sec['list'] ?? []), ...($sec['after'] ?? []));
            foreach ($sec['steps'] ?? [] as [$t, $d]) {
                array_push($text, $t, $d);
            }
            if (is_array($sec['table'] ?? null)) {
                array_push($text, ...array_merge(...$sec['table']['rows']));
            }
        }
        foreach ($g['faqs'] as [$q, $a]) {
            array_push($text, $q, $a);
        }
        $g['words'] = str_word_count(self::plain(implode(' ', $text)));
        $g['minutes'] = max(1, (int) ceil($g['words'] / 220));

        return $g;
    }

    /**
     * Monthly fees (pence, including VAT at 20%) at each order volume: RaffleLabs from the catalogue, others as published.
     *
     * @return array{volumes: list<int>, rows: list<array{label: string, ours: bool, costs: list<int>}>}
     */
    public function feeTable(): array
    {
        $compare = $this->migrations('compare');
        $gross = fn (int $pence, ?string $vat) => $vat === 'ex' ? (int) round($pence * 1.2) : $pence;
        $plan = $this->plan();
        $vat = $this->catalog()['vat_inclusive'] ? 'inc' : 'ex';
        $models = [];
        if ($plan && $plan['monthly_price_pence'] !== null && $plan['per_order_fee_pence'] !== null) {
            $models[] = ['label' => 'RaffleLabs', 'ours' => true, 'monthly' => $plan['monthly_price_pence'], 'monthly_vat' => $vat, 'per_order' => $plan['per_order_fee_pence'], 'per_order_vat' => $vat];
        }
        foreach ($compare['models'] as $m) {
            $models[] = $m + ['ours' => false];
        }

        return ['volumes' => $compare['volumes'], 'rows' => array_map(fn ($m) => [
            'label' => $m['label'],
            'ours' => $m['ours'],
            'costs' => array_map(fn ($n) => $gross($m['monthly'], $m['monthly_vat']) + $gross($n * $m['per_order'], $m['per_order_vat']), $compare['volumes']),
        ], $models)];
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

    /** Build packages (Starter, Growth, Bespoke: our main offer) or the pay-monthly setup options, from the catalogue. */
    public function packages(string $kind): array
    {
        return array_values(array_filter($this->catalog()['packages'], fn ($p) => ($p['kind'] ?? 'platform') === $kind));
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
            '{starter}' => $this->package('starter')['setup_price'] ?? 'Price coming soon',
            '{growth}' => $this->package('growth')['setup_price'] ?? 'Price coming soon',
            '{growth_was}' => $this->package('growth')['was_price'] ?? 'Price coming soon',
            '{hosting}' => $this->package('starter')['hosting_monthly'] ?? 'Price coming soon',
            '{rmg}' => collect($this->catalog()['addons'])->firstWhere('key', 'rmg_licensing')['price'] ?? 'Price coming soon',
        ];
    }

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
            '@type' => 'Question', 'name' => self::plain($f[0]), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => self::plain($f[1])],
        ], $faqs)];
    }

    /** Content text with **bold** and [links](/url), escaped and ready to print. External links open safely. */
    public static function inline(string $text): HtmlString
    {
        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html);
        $html = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function (array $m) {
            $external = str_starts_with($m[2], 'http');

            return '<a class="link" href="'.$m[2].'"'.($external ? ' rel="noopener" target="_blank"' : '').'>'.$m[1].'</a>';
        }, $html);

        return new HtmlString($html);
    }

    /** The same text without markup, for titles, meta tags and structured data. */
    public static function plain(string $text): string
    {
        return preg_replace(['/\*\*(.+?)\*\*/u', '/\[([^\]]+)\]\([^)\s]+\)/u'], ['$1', '$1'], $text);
    }

    /** The platform itself, as a web application with its monthly price (from the catalogue). */
    public function platformSchema(): array
    {
        $plan = $this->plan();
        $site = 'https://'.config('platform.marketing_host');
        $offer = $plan && $plan['monthly_price_pence'] !== null ? [
            '@type' => 'Offer',
            'price' => number_format($plan['monthly_price_pence'] / 100, 2, '.', ''),
            'priceCurrency' => 'GBP',
            'url' => $site.'/pricing/#monthly',
            'description' => 'Per month, plus '.($plan['per_order_fee'] ?? '').' per paid order. Every feature included.',
            'priceSpecification' => ['@type' => 'UnitPriceSpecification', 'price' => number_format($plan['monthly_price_pence'] / 100, 2, '.', ''), 'priceCurrency' => 'GBP', 'unitText' => 'MONTH', 'valueAddedTaxIncluded' => $this->catalog()['vat_inclusive']],
        ] : null;

        return array_filter([
            '@type' => 'SoftwareApplication',
            '@id' => $site.'/#platform',
            'name' => 'RaffleLabs',
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => 'Prize competition and raffle website platform',
            'operatingSystem' => 'Web',
            'url' => $site.'/platform/',
            'description' => 'A pay-monthly platform for UK prize competition and raffle websites: website builder, instant-win games, verifiable draws, site credit, card payments and responsible-play controls.',
            'featureList' => ['Website builder', 'Unlimited competitions', 'Instant wins and mini games', 'Verifiable draws (Verity)', 'Site credit and player wallets', 'Free postal entry', 'Spending limits and self-exclusion', 'Cashflows and DNA Payments', 'Discount codes and referrals', 'Reports'],
            'provider' => ['@id' => $site.'/#organization'],
            'offers' => $offer,
        ]);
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
