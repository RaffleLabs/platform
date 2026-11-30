<?php

namespace App\Storefront;

use App\Models\Operator;
use Illuminate\Support\Str;

/**
 * The home page is a list of sections the operator adds, removes, reorders and edits in the website builder.
 * Each section is ['id', 'type', 'enabled', 'settings']. Everything coming from the builder goes through
 * sanitise(): unknown types are dropped, text is trimmed and length-limited (it is always escaped when shown),
 * links must be site paths or https URLs, and images must be this operator's uploads.
 */
final class Sections
{
    public const MAX = 24;

    /** type => [name, what it is, can appear more than once, default settings] */
    public const TYPES = [
        'hero' => ['Featured slider', 'Big slides of your featured competitions at the top of the page.', false, [
            'source' => 'featured', 'limit' => 5, 'autoplay' => true, 'style' => 'full', 'video' => '', 'countdown' => true,
        ]],
        'live_stats' => ['Live wins strip', 'Instant wins today and money paid out, with a button.', false, [
            'button_label' => 'Win one now',
        ]],
        'competitions' => ['Competitions grid', 'Your live competitions as cards, with quick filters.', true, [
            'eyebrow' => 'Pick a prize', 'heading' => 'Live competitions', 'filter' => 'all', 'limit' => 24, 'show_filters' => true,
        ]],
        'ending_soon' => ['Ending soon', 'A row of the competitions closing next.', true, [
            'eyebrow' => 'Last chance', 'heading' => 'Ending soon', 'limit' => 6,
        ]],
        'steps' => ['How it works', 'Three or four simple steps.', false, [
            'eyebrow' => 'How it works', 'heading' => 'Three steps to win',
            'items' => [
                ['title' => 'Pick a prize', 'body' => 'Choose a competition and how many tickets you want.'],
                ['title' => 'Get your numbers', 'body' => 'Your ticket numbers are yours the moment you pay. Instant wins reveal straight away.'],
                ['title' => 'Watch the draw', 'body' => 'Winners are drawn on the date shown, live, and every draw can be checked.'],
            ],
        ]],
        'winners' => ['Winners wall', 'Your latest winners and the total paid out.', false, [
            'eyebrow' => 'Our winners', 'heading' => 'Walk of fame', 'limit' => 6, 'show_total' => true, 'style' => 'carousel',
        ]],
        'live_feed' => ['Live activity', 'Real entries and instant wins as they happen, scrolling past.', false, [
            'eyebrow' => 'Happening now', 'heading' => 'Live activity',
        ]],
        'trustpilot' => ['Trustpilot reviews', 'Your Trustpilot rating and reviews, straight from Trustpilot.', false, [
            'eyebrow' => 'Reviews', 'heading' => 'Rated by our players', 'business_unit_id' => '', 'profile_url' => '',
        ]],
        'daily_spin' => ['Daily free spin', 'Invites players to spin the wheel for free site credit every day.', false, [
            'heading' => 'Spin to win, free, every day', 'body' => 'One free spin a day for site credit. No purchase needed.', 'button_label' => 'Spin now',
        ]],
        'verified' => ['Verified draws', 'Explains how draws are verified, with your latest draw certificate.', false, [
            'eyebrow' => 'Draw night', 'heading' => 'Every winner is drawn live and verified',
        ]],
        'trust' => ['Trust badges', 'Free postal entry, secure payments, 18+ and verified draws.', false, []],
        'faq' => ['FAQs', 'Questions and answers people can open.', true, [
            'eyebrow' => 'Questions', 'heading' => 'FAQs',
            'items' => [
                ['q' => 'How do I enter?', 'a' => 'Pick a competition, choose how many tickets you want and pay. Your ticket numbers are sent to you straight away.'],
                ['q' => 'When are the winners drawn?', 'a' => 'Each competition shows its draw date. If it sells out early, it is drawn early.'],
                ['q' => 'Can I enter for free?', 'a' => 'Yes. Every competition has a free postal entry route. See the free entry page for how.'],
                ['q' => 'How do I know the draw is fair?', 'a' => 'Every draw uses a public random number nobody can know in advance, and comes with a certificate anyone can check.'],
            ],
        ]],
        'text' => ['Text block', 'A heading, some words and an optional button.', true, [
            'eyebrow' => '', 'heading' => 'About us', 'body' => 'Tell your players who you are and what makes your competitions different.',
            'button_label' => '', 'button_link' => '', 'align' => 'left',
        ]],
        'banner' => ['Image banner', 'A wide image, with an optional link. Great for promotions.', true, [
            'image' => null, 'link' => '', 'alt' => '',
        ]],
        'cta' => ['Join banner', 'A call to action to create an account or browse.', true, [
            'heading' => 'Never miss a draw', 'body' => 'Create a free account to track your tickets, wins and site credit.',
            'button_label' => 'Join free', 'button_link' => '/register',
        ]],
    ];

    public const FILTERS = ['all', 'instant', 'ending', 'end_only', 'penny', 'featured'];

    public const HERO_SOURCES = ['featured', 'ending', 'newest'];

    /** @return list<array<string, mixed>> */
    public static function defaults(): array
    {
        return array_map(fn ($type) => self::make($type), ['hero', 'live_stats', 'competitions', 'live_feed', 'ending_soon', 'steps', 'winners', 'verified', 'faq', 'cta']);
    }

    /** @return array<string, mixed> */
    public static function make(string $type): array
    {
        return ['id' => Str::lower(Str::random(8)), 'type' => $type, 'enabled' => true, 'settings' => self::TYPES[$type][3]];
    }

    /**
     * @param  array<int, mixed>  $sections
     * @return list<array<string, mixed>>
     */
    public static function sanitise(array $sections, Operator $operator): array
    {
        $out = [];
        $seen = [];
        foreach (array_slice(array_values($sections), 0, self::MAX) as $section) {
            if (! is_array($section) || ! isset(self::TYPES[$section['type'] ?? null])) {
                continue;
            }
            $type = $section['type'];
            if (! self::TYPES[$type][2] && isset($seen[$type])) {
                continue;
            }
            $seen[$type] = true;
            $id = is_string($section['id'] ?? null) && preg_match('/^[a-z0-9]{4,16}$/', $section['id']) ? $section['id'] : Str::lower(Str::random(8));
            $given = is_array($section['settings'] ?? null) ? $section['settings'] : [];
            $out[] = [
                'id' => $id,
                'type' => $type,
                'enabled' => filter_var($section['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'settings' => self::settings($type, $given, $operator),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    private static function settings(string $type, array $in, Operator $operator): array
    {
        $d = self::TYPES[$type][3];
        $text = fn (string $k, int $max) => array_key_exists($k, $in) ? mb_substr(trim(strip_tags((string) ($in[$k] ?? ''))), 0, $max) : $d[$k];
        $int = fn (string $k, int $min, int $max) => isset($in[$k]) ? max($min, min($max, (int) $in[$k])) : $d[$k];
        $bool = fn (string $k) => array_key_exists($k, $in) ? filter_var($in[$k], FILTER_VALIDATE_BOOLEAN) : $d[$k];
        $enum = fn (string $k, array $options) => in_array($in[$k] ?? null, $options, true) ? $in[$k] : $d[$k];

        return match ($type) {
            'hero' => [
                'source' => $enum('source', self::HERO_SOURCES), 'limit' => $int('limit', 1, 8), 'autoplay' => $bool('autoplay'),
                'style' => $enum('style', ['full', 'split']), 'video' => self::video($in['video'] ?? null), 'countdown' => $bool('countdown'),
            ],
            'live_stats' => ['button_label' => $text('button_label', 30)],
            'competitions' => [
                'eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80),
                'filter' => self::filter($in['filter'] ?? null) ?? $d['filter'],
                'limit' => $int('limit', 1, 60), 'show_filters' => $bool('show_filters'),
            ],
            'ending_soon' => ['eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80), 'limit' => $int('limit', 1, 12)],
            'steps' => [
                'eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80),
                'items' => self::items($in['items'] ?? null, ['title' => 50, 'body' => 220], 2, 4) ?? $d['items'],
            ],
            'winners' => [
                'eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80), 'limit' => $int('limit', 3, 12),
                'show_total' => $bool('show_total'), 'style' => $enum('style', ['carousel', 'wall']),
            ],
            'live_feed' => ['eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80)],
            'trustpilot' => [
                'eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80),
                'business_unit_id' => is_string($in['business_unit_id'] ?? null) && preg_match('/^[a-f0-9]{24}$/i', trim($in['business_unit_id'])) ? strtolower(trim($in['business_unit_id'])) : '',
                'profile_url' => self::trustpilotUrl($in['profile_url'] ?? null),
            ],
            'daily_spin' => ['heading' => $text('heading', 80), 'body' => $text('body', 200), 'button_label' => $text('button_label', 30)],
            'verified' => ['eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80)],
            'trust' => [],
            'faq' => [
                'eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 80),
                'items' => self::items($in['items'] ?? null, ['q' => 160, 'a' => 1200], 1, 15) ?? $d['items'],
            ],
            'text' => [
                'eyebrow' => $text('eyebrow', 40), 'heading' => $text('heading', 100), 'body' => $text('body', 3000),
                'button_label' => $text('button_label', 30), 'button_link' => self::link($in['button_link'] ?? null),
                'align' => $enum('align', ['left', 'center']),
            ],
            'banner' => [
                'image' => self::image($in['image'] ?? null, $operator),
                'link' => self::link($in['link'] ?? null), 'alt' => $text('alt', 140),
            ],
            'cta' => [
                'heading' => $text('heading', 80), 'body' => $text('body', 300),
                'button_label' => $text('button_label', 30), 'button_link' => self::link($in['button_link'] ?? null) ?: $d['button_link'],
            ],
        };
    }

    /** 'all', a fixed filter, or 'category:<slug>'. */
    public static function filter(mixed $value): ?string
    {
        if (in_array($value, self::FILTERS, true)) {
            return $value;
        }

        return is_string($value) && preg_match('/^category:[a-z0-9-]{1,80}$/', $value) ? $value : null;
    }

    /** A path on the site ("/competitions") or an https link; anything else becomes empty. */
    public static function link(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return '';
        }
        if (preg_match('#^/(?!/)[A-Za-z0-9/_\-?=&.%\#]*$#', $value)) {
            return mb_substr($value, 0, 255);
        }

        return filter_var($value, FILTER_VALIDATE_URL) && str_starts_with(strtolower($value), 'https://') ? mb_substr($value, 0, 255) : '';
    }

    /** A video for the hero: an https link to an .mp4 or .webm file, or empty. */
    public static function video(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https://[^\s]+\.(mp4|webm)(\?[^\s]*)?$#i', $value) ? mb_substr($value, 0, 500) : '';
    }

    /** The operator's Trustpilot page (https://uk.trustpilot.com/review/…), or empty. */
    public static function trustpilotUrl(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('#^https://([a-z]{2}\.|www\.)?trustpilot\.com/review/[A-Za-z0-9.\-]+/?$#', $value) ? $value : '';
    }

    /** Only this operator's own section uploads. */
    public static function image(mixed $path, Operator $operator): ?string
    {
        return is_string($path) && preg_match('#^operators/'.$operator->id.'/sections/[A-Za-z0-9_\-]+\.(png|jpe?g|webp|gif|svg)$#', $path) ? $path : null;
    }

    /**
     * @param  array<string, int>  $fields  field => max length
     * @return list<array<string, string>>|null
     */
    private static function items(mixed $items, array $fields, int $min, int $max): ?array
    {
        if (! is_array($items)) {
            return null;
        }
        $out = [];
        foreach (array_slice(array_values($items), 0, $max) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $row = [];
            foreach ($fields as $f => $len) {
                $row[$f] = mb_substr(trim(strip_tags((string) ($item[$f] ?? ''))), 0, $len);
            }
            if (implode('', $row) !== '') {
                $out[] = $row;
            }
        }

        return count($out) >= $min ? $out : null;
    }

    /** The catalogue for the builder: type, name, description, repeatable, defaults. @return list<array<string, mixed>> */
    public static function catalogue(): array
    {
        return array_map(
            fn ($type, $t) => ['type' => $type, 'name' => $t[0], 'description' => $t[1], 'multiple' => $t[2], 'defaults' => $t[3]],
            array_keys(self::TYPES),
            self::TYPES,
        );
    }
}
