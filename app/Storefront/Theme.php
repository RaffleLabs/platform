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
        'accent' => '#ffd23d',
        'background' => '#07080c',
        'cards' => '#0f1117',
        'text' => '#ffffff',
        'muted' => '#9aa0ae',
        'heading_style' => 'italic',
        'heading_italic' => null, // null: the font's own default
        'heading_upper' => null,
        'body_font' => 'inter',
        'corners' => 'rounded',
        'pill_buttons' => true,
        'glow' => true,
        'button_style' => 'solid',
        'card_style' => 'bordered',
        'image_ratio' => 'square',
        'mobile_columns' => 1,
        'background_style' => 'glow',
        'container' => 'normal',
        'ticker' => [],
        'ticker_scroll' => true,
        'show_wins_today' => true,
        'mobile_bar' => true,
        'sections' => null, // null: Sections::defaults()
        'logo_path' => null,
        'announcement' => 'Free postal entry on every competition · 18+ · Play responsibly',
        'tagline' => 'Big prizes, small entries, every draw verified.',
        'socials' => [],
    ];

    /**
     * Heading fonts: CSS stack, italic by default, weight, capitals by default, letter-spacing, Google Fonts family,
     * name shown in the builder.
     */
    public const HEADINGS = [
        'italic' => ['"Kanit", sans-serif', true, '800', true, '0', 'Kanit:ital,wght@0,700;0,800;1,700;1,800', 'Kanit'],
        'wide' => ['"Unbounded", sans-serif', false, '700', false, '-0.02em', 'Unbounded:wght@600;700;800', 'Unbounded'],
        'rounded' => ['"Lilita One", sans-serif', false, '400', false, '0.01em', 'Lilita+One', 'Lilita One'],
        'condensed' => ['"Bebas Neue", sans-serif', false, '400', true, '0.02em', 'Bebas+Neue', 'Bebas Neue'],
        'anton' => ['"Anton", sans-serif', false, '400', true, '0.01em', 'Anton', 'Anton'],
        'barlow' => ['"Barlow Condensed", sans-serif', true, '800', true, '0.01em', 'Barlow+Condensed:ital,wght@0,700;0,800;1,700;1,800', 'Barlow Condensed'],
        'archivo' => ['"Archivo Black", sans-serif', false, '400', false, '-0.01em', 'Archivo+Black', 'Archivo Black'],
        'montserrat' => ['"Montserrat", sans-serif', false, '900', false, '-0.02em', 'Montserrat:ital,wght@0,800;0,900;1,800;1,900', 'Montserrat'],
        'poppins' => ['"Poppins", sans-serif', false, '800', false, '-0.02em', 'Poppins:ital,wght@0,700;0,800;1,700;1,800', 'Poppins'],
        'rubik' => ['"Rubik", sans-serif', false, '800', false, '-0.02em', 'Rubik:ital,wght@0,700;0,800;1,700;1,800', 'Rubik'],
        'bricolage' => ['"Bricolage Grotesque", sans-serif', false, '800', false, '-0.03em', 'Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800', 'Bricolage Grotesque'],
        'sora' => ['"Sora", sans-serif', false, '800', false, '-0.03em', 'Sora:wght@700;800', 'Sora'],
        'space' => ['"Space Grotesk", sans-serif', false, '700', false, '-0.03em', 'Space+Grotesk:wght@600;700', 'Space Grotesk'],
        'oswald' => ['"Oswald", sans-serif', false, '700', true, '0.01em', 'Oswald:wght@600;700', 'Oswald'],
        'teko' => ['"Teko", sans-serif', false, '600', true, '0.02em', 'Teko:wght@500;600;700', 'Teko'],
        'russo' => ['"Russo One", sans-serif', false, '400', false, '0', 'Russo+One', 'Russo One'],
        'righteous' => ['"Righteous", sans-serif', false, '400', false, '0', 'Righteous', 'Righteous'],
        'bungee' => ['"Bungee", sans-serif', false, '400', true, '0', 'Bungee', 'Bungee'],
        'luckiest' => ['"Luckiest Guy", sans-serif', false, '400', true, '0.03em', 'Luckiest+Guy', 'Luckiest Guy'],
        'titan' => ['"Titan One", sans-serif', false, '400', false, '0.01em', 'Titan+One', 'Titan One'],
    ];

    /** Body fonts: CSS stack, Google Fonts family, name shown in the builder. */
    public const BODY_FONTS = [
        'inter' => ['Inter, sans-serif', 'Inter:wght@400;500;600;700;800', 'Inter'],
        'manrope' => ['Manrope, sans-serif', 'Manrope:wght@500;600;700;800', 'Manrope'],
        'outfit' => ['Outfit, sans-serif', 'Outfit:wght@400;500;600;700;800', 'Outfit'],
        'poppins' => ['Poppins, sans-serif', 'Poppins:wght@400;500;600;700;800', 'Poppins'],
        'dm_sans' => ['"DM Sans", sans-serif', 'DM+Sans:wght@400;500;600;700;800', 'DM Sans'],
        'jakarta' => ['"Plus Jakarta Sans", sans-serif', 'Plus+Jakarta+Sans:wght@400;500;600;700;800', 'Plus Jakarta Sans'],
        'figtree' => ['Figtree, sans-serif', 'Figtree:wght@400;500;600;700;800', 'Figtree'],
        'nunito' => ['Nunito, sans-serif', 'Nunito:wght@400;600;700;800', 'Nunito'],
        'rubik' => ['Rubik, sans-serif', 'Rubik:wght@400;500;600;700;800', 'Rubik'],
        'montserrat' => ['Montserrat, sans-serif', 'Montserrat:wght@400;500;600;700;800', 'Montserrat'],
        'lato' => ['Lato, sans-serif', 'Lato:wght@400;700;900', 'Lato'],
        'work_sans' => ['"Work Sans", sans-serif', 'Work+Sans:wght@400;500;600;700;800', 'Work Sans'],
    ];

    public const CORNERS = ['sharp' => [6, 4], 'rounded' => [18, 12], 'extra' => [28, 18]];

    /** Look options shown as data attributes on the page (the stylesheet styles each value). */
    public const OPTIONS = [
        'button_style' => ['solid', 'gradient', 'outline'],
        'card_style' => ['bordered', 'glass', 'flat', 'raised'],
        'image_ratio' => ['square', 'portrait', 'landscape'],
        'background_style' => ['plain', 'glow', 'grid'],
        'container' => ['normal', 'wide'],
    ];

    public const BOOLEANS = ['pill_buttons', 'glow', 'ticker_scroll', 'show_wins_today', 'mobile_bar'];

    /** @param array<string, mixed> $values */
    private function __construct(private array $values) {}

    /**
     * The theme for a site: saved values over the defaults. A builder preview (already sanitised, from the cache)
     * replaces the saved values for that page view, except the logo, which only changes when saved.
     *
     * @param  array<string, mixed>|null  $preview
     */
    public static function for(Operator $operator, ?array $preview = null): self
    {
        $saved = array_intersect_key((array) ($operator->theme ?? []), self::DEFAULTS);
        $values = array_merge(self::DEFAULTS, array_filter($saved, fn ($v) => $v !== null));
        if ($preview) {
            $values = array_merge($values, array_intersect_key($preview, self::DEFAULTS), ['logo_path' => $values['logo_path']]);
        }
        $values['sections'] = Sections::sanitise(is_array($values['sections']) ? $values['sections'] : Sections::defaults(), $operator);

        return new self($values);
    }

    /**
     * Keeps only valid theme values (colours as #hex, known options).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function sanitise(array $input, ?Operator $operator = null): array
    {
        $out = [];
        foreach (['brand', 'accent', 'background', 'cards', 'text', 'muted'] as $k) {
            if (isset($input[$k]) && self::isColour($input[$k])) {
                $out[$k] = strtolower($input[$k]);
            }
        }
        foreach (['heading_style' => self::HEADINGS, 'body_font' => self::BODY_FONTS, 'corners' => self::CORNERS] as $k => $options) {
            if (isset($input[$k]) && is_string($input[$k]) && isset($options[$input[$k]])) {
                $out[$k] = $input[$k];
            }
        }
        foreach (self::OPTIONS as $k => $options) {
            if (isset($input[$k]) && in_array($input[$k], $options, true)) {
                $out[$k] = $input[$k];
            }
        }
        foreach (self::BOOLEANS as $k) {
            if (array_key_exists($k, $input)) {
                $out[$k] = filter_var($input[$k], FILTER_VALIDATE_BOOLEAN);
            }
        }
        foreach (['heading_italic', 'heading_upper'] as $k) {
            if (array_key_exists($k, $input)) {
                $out[$k] = $input[$k] === null ? null : filter_var($input[$k], FILTER_VALIDATE_BOOLEAN);
            }
        }
        if (isset($input['mobile_columns']) && in_array((int) $input['mobile_columns'], [1, 2], true)) {
            $out['mobile_columns'] = (int) $input['mobile_columns'];
        }
        if (array_key_exists('ticker', $input) && is_array($input['ticker'])) {
            $out['ticker'] = array_values(array_slice(array_filter(array_map(
                fn ($m) => is_string($m) ? mb_substr(trim(strip_tags($m)), 0, 90) : '',
                $input['ticker'],
            )), 0, 8));
        }
        if (array_key_exists('sections', $input) && is_array($input['sections']) && $operator !== null) {
            $out['sections'] = Sections::sanitise($input['sections'], $operator);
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

    /** Heading font settings: [stack, italic, weight, capitals, letter-spacing, family, name]. */
    private function heading(): array
    {
        return self::HEADINGS[$this->values['heading_style']] ?? self::HEADINGS['italic'];
    }

    public function headingItalic(): bool
    {
        return $this->values['heading_italic'] ?? $this->heading()[1];
    }

    public function headingUpper(): bool
    {
        return $this->values['heading_upper'] ?? $this->heading()[3];
    }

    private function colour(string $k): string
    {
        return self::isColour($this->values[$k] ?? null) ? $this->values[$k] : self::DEFAULTS[$k];
    }

    /** The CSS custom properties the storefront stylesheet reads. */
    public function cssVariables(): string
    {
        $h = $this->heading();
        $b = self::BODY_FONTS[$this->values['body_font']] ?? self::BODY_FONTS['inter'];
        [$r, $rs] = self::CORNERS[$this->values['corners']] ?? self::CORNERS['rounded'];
        $glow = (bool) $this->values['glow'];
        $vars = [
            '--b' => $this->colour('brand'),
            '--bink' => self::ink($this->colour('brand')),
            '--ac' => $this->colour('accent'),
            '--acink' => self::ink($this->colour('accent')),
            '--bg' => $this->colour('background'),
            '--sf' => $this->colour('cards'),
            '--tx' => $this->colour('text'),
            '--mu' => $this->colour('muted'),
            '--hf' => $h[0], '--hs' => $this->headingItalic() ? 'italic' : 'normal', '--hw' => $h[2],
            '--ht' => $this->headingUpper() ? 'uppercase' : 'none', '--hl' => $h[4],
            '--bf' => $b[0],
            '--r' => $r.'px', '--rs' => $rs.'px',
            '--rb' => $this->values['pill_buttons'] ? '999px' : $rs.'px',
            '--gs' => $glow ? '0 0 30px -10px' : '0 0 0 0',
            '--ts' => $glow ? '0 0 20px' : '0 0 0',
        ];

        return implode(';', array_map(fn ($k, $v) => "{$k}:{$v}", array_keys($vars), $vars));
    }

    /** Data attributes for the look options and mobile layout. */
    public function dataAttributes(): string
    {
        $attrs = [];
        foreach (array_keys(self::OPTIONS) as $k) {
            $value = in_array($this->values[$k] ?? null, self::OPTIONS[$k], true) ? $this->values[$k] : self::DEFAULTS[$k];
            $attrs[] = 'data-'.str_replace('_', '-', $k).'="'.e($value).'"';
        }
        $attrs[] = 'data-mobile-columns="'.((int) $this->values['mobile_columns'] === 2 ? 2 : 1).'"';
        $attrs[] = 'data-glow="'.($this->values['glow'] ? 'on' : 'off').'"';

        return implode(' ', $attrs);
    }

    /** @return list<string> */
    public function tickerMessages(): array
    {
        $messages = array_values(array_filter((array) $this->values['ticker'], 'is_string'));

        return $messages ?: array_values(array_filter([(string) $this->values['announcement']]));
    }

    /** @return list<array<string, mixed>> */
    public function sections(): array
    {
        return $this->values['sections'];
    }

    public function fontsUrl(): string
    {
        $b = self::BODY_FONTS[$this->values['body_font']] ?? self::BODY_FONTS['inter'];

        // Kanit is always loaded too: the generated prize artwork uses it whatever the heading style.
        $families = array_unique([$this->heading()[5], $b[1], 'Kanit:ital,wght@1,800', 'JetBrains+Mono:wght@500']);

        return 'https://fonts.googleapis.com/css2?family='.implode('&family=', $families).'&display=swap';
    }

    public function isLight(): bool
    {
        return self::ink($this->colour('background')) !== '#ffffff';
    }

    public function logoUrl(): ?string
    {
        return $this->values['logo_path'] ? Storage::disk(config('platform.media_disk'))->url($this->values['logo_path']) : null;
    }
}
