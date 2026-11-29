<?php

namespace App\Storefront;

use App\Models\Operator;
use Illuminate\Support\Facades\Storage;

/**
 * An operator's storefront look: one brand colour plus page, card and text colours, a heading style, a body
 * font and shape options (the "RaffleLabs storefront" design). Stored in operators.theme; edited in the site
 * builder. Everything has a default, so a new site looks finished.
 */
final class Theme
{
    public const DEFAULTS = [
        'brand' => '#7c5cff',
        'background' => '#07080c',
        'cards' => '#0f1117',
        'text' => '#ffffff',
        'muted' => '#9aa0ae',
        'heading_style' => 'wide',
        'body_font' => 'inter',
        'corners' => 'rounded',
        'pill_buttons' => false,
        'glow' => true,
        'logo_path' => null,
        'announcement' => 'Free postal entry on every competition · 18+ · Play responsibly',
        'tagline' => 'Big prizes, small entries, every draw verified.',
        'socials' => [],
    ];

    /** CSS font stack, style, weight, transform, letter-spacing. */
    public const HEADINGS = [
        'wide' => ['"Unbounded", sans-serif', 'normal', '700', 'none', '-0.02em', 'Unbounded:wght@600;700;800'],
        'italic' => ['"Kanit", sans-serif', 'italic', '800', 'uppercase', '0', 'Kanit:ital,wght@1,800'],
        'rounded' => ['"Lilita One", sans-serif', 'normal', '400', 'none', '0.01em', 'Lilita+One'],
        'condensed' => ['"Bebas Neue", sans-serif', 'normal', '400', 'uppercase', '0.02em', 'Bebas+Neue'],
    ];

    public const BODY_FONTS = [
        'inter' => ['Inter, sans-serif', 'Inter:wght@400;500;600;700;800'],
        'manrope' => ['Manrope, sans-serif', 'Manrope:wght@500;600;700;800'],
        'outfit' => ['Outfit, sans-serif', 'Outfit:wght@400;500;600;700;800'],
    ];

    public const CORNERS = ['sharp' => [6, 4], 'rounded' => [18, 12], 'extra' => [28, 18]];

    /** @param array<string, mixed> $values */
    private function __construct(private array $values) {}

    /** The look only (never text), so a preview link can't put words on someone's site. */
    public const VISUAL = ['brand', 'background', 'cards', 'text', 'muted', 'heading_style', 'body_font', 'corners', 'pill_buttons', 'glow'];

    public static function for(Operator $operator, ?array $preview = null): self
    {
        $saved = array_intersect_key((array) ($operator->theme ?? []), self::DEFAULTS);
        $values = array_merge(self::DEFAULTS, array_filter($saved, fn ($v) => $v !== null));
        if ($preview) {
            $values = array_merge($values, self::sanitise(array_intersect_key($preview, array_flip(self::VISUAL))));
        }

        return new self($values);
    }

    /**
     * Keeps only valid theme values (colours as #hex, known options).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function sanitise(array $input): array
    {
        $out = [];
        foreach (['brand', 'background', 'cards', 'text', 'muted'] as $k) {
            if (isset($input[$k]) && self::isColour($input[$k])) {
                $out[$k] = strtolower($input[$k]);
            }
        }
        foreach (['heading_style' => self::HEADINGS, 'body_font' => self::BODY_FONTS, 'corners' => self::CORNERS] as $k => $options) {
            if (isset($input[$k]) && is_string($input[$k]) && isset($options[$input[$k]])) {
                $out[$k] = $input[$k];
            }
        }
        foreach (['pill_buttons', 'glow'] as $k) {
            if (array_key_exists($k, $input)) {
                $out[$k] = filter_var($input[$k], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /** Readable text on the brand colour: near-black on light brands, white on dark ones. */
    public static function ink(string $hex): string
    {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2];
        }
        if (! preg_match('/^[0-9a-f]{6}$/i', $h)) {
            return '#ffffff';
        }
        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($h, $i, 2)) / 255, [0, 2, 4]);

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) > 0.55 ? '#05070a' : '#ffffff';
    }

    public static function isColour(mixed $value): bool
    {
        return is_string($value) && (bool) preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value);
    }

    /** The CSS custom properties the storefront stylesheet reads. */
    public function cssVariables(): string
    {
        $colour = fn (string $k) => self::isColour($this->values[$k]) ? $this->values[$k] : self::DEFAULTS[$k];
        $h = self::HEADINGS[$this->values['heading_style']] ?? self::HEADINGS['wide'];
        $b = self::BODY_FONTS[$this->values['body_font']] ?? self::BODY_FONTS['inter'];
        [$r, $rs] = self::CORNERS[$this->values['corners']] ?? self::CORNERS['rounded'];
        $glow = (bool) $this->values['glow'];
        $vars = [
            '--b' => $colour('brand'),
            '--bink' => self::ink($colour('brand')),
            '--bg' => $colour('background'),
            '--sf' => $colour('cards'),
            '--tx' => $colour('text'),
            '--mu' => $colour('muted'),
            '--hf' => $h[0], '--hs' => $h[1], '--hw' => $h[2], '--ht' => $h[3], '--hl' => $h[4],
            '--bf' => $b[0],
            '--r' => $r.'px', '--rs' => $rs.'px',
            '--rb' => $this->values['pill_buttons'] ? '999px' : $rs.'px',
            '--gs' => $glow ? '0 0 30px -10px' : '0 0 0 0',
            '--ts' => $glow ? '0 0 20px' : '0 0 0',
        ];

        return implode(';', array_map(fn ($k, $v) => "{$k}:{$v}", array_keys($vars), $vars));
    }

    public function fontsUrl(): string
    {
        $h = self::HEADINGS[$this->values['heading_style']] ?? self::HEADINGS['wide'];
        $b = self::BODY_FONTS[$this->values['body_font']] ?? self::BODY_FONTS['inter'];

        // Kanit is always loaded too: the generated prize artwork uses it whatever the heading style.
        $families = array_unique([$h[5], $b[1], 'Kanit:ital,wght@1,800', 'JetBrains+Mono:wght@500']);

        return 'https://fonts.googleapis.com/css2?family='.implode('&family=', $families).'&display=swap';
    }

    public function isLight(): bool
    {
        return self::ink(self::isColour($this->values['background']) ? $this->values['background'] : self::DEFAULTS['background']) !== '#ffffff';
    }

    public function logoUrl(): ?string
    {
        return $this->values['logo_path'] ? Storage::disk(config('platform.media_disk'))->url($this->values['logo_path']) : null;
    }
}
