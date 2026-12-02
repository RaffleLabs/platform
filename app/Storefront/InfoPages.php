<?php

namespace App\Storefront;

use App\Models\Operator;
use App\Models\Tenant\Page;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The storefront's info pages. Each shows the standard wording (resources/views/storefront/info/standard) until the
 * operator writes their own in the dashboard (Markdown, stored in the operator's `pages` table). Some essentials are
 * always added whatever the wording: the postal entry address, and the tracking services the site uses.
 */
final class InfoPages
{
    /** slug => [title, intro, what it's for] */
    public const PAGES = [
        'how-it-works' => ['How it works', 'Pick a competition, choose your tickets, and you’re in the draw.', 'How entering and drawing works.'],
        'faq' => ['FAQs', null, 'Answers to common questions.'],
        'postal-entry' => ['Free postal entry', 'You can enter any of our competitions for free, with exactly the same chance of winning as a paid entry.', 'How to enter for free by post. Your postal address is always added at the end.'],
        'terms' => ['Terms and conditions', null, 'The rules for every competition on your site.'],
        'privacy' => ['Privacy policy', null, 'How you handle customers’ personal data. Any tracking you’ve set up is always listed at the end.'],
        'responsible-play' => ['Responsible play', 'Competitions should be fun. Only spend what you can afford.', 'Safer play tips and the tools in each customer’s account.'],
        'complaints' => ['Complaints', 'If something’s gone wrong, tell us and we’ll put it right.', 'How customers complain and how you resolve it (prize draw code 1.2).'],
        'player-protection' => ['Our commitments to players', 'How we keep our competitions fair, open and safe to play.', 'Every protection on your site, in one place (prize draw code 3.4).'],
    ];

    /** The operator's own Markdown for a page, if they've written one (older sites kept terms and privacy in the theme). */
    public static function custom(string $slug, Operator $operator): ?string
    {
        if (Schema::hasTable('pages') && ($body = Page::where('slug', $slug)->value('body'))) {
            return $body;
        }
        $legacy = in_array($slug, ['terms', 'privacy'], true) ? trim((string) (($operator->theme ?? [])[$slug] ?? '')) : '';

        return $legacy !== '' ? $legacy : null;
    }

    /** Markdown to safe HTML: no raw HTML, no javascript: links. */
    public static function html(string $markdown): string
    {
        $html = (string) Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // The storefront's heading style, and external links opening in a new tab.
        $html = preg_replace('#<h([1-4])>#', '<h$1 class="hf">', $html);

        return preg_replace('#<a href="(https?://[^"]+)">#', '<a class="link" href="$1" target="_blank" rel="noopener">', (string) $html) ?? '';
    }

    /** The standard wording as rendered HTML, for this operator. */
    public static function standardHtml(string $slug, Operator $operator): string
    {
        return view("storefront.info.standard.{$slug}", ['operator' => $operator])->render();
    }

    /** The standard wording as Markdown, so an operator can start from it. Only the tags our pages use. */
    public static function standardMarkdown(string $slug, Operator $operator): string
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<?xml encoding="utf-8"?><div>'.self::standardHtml($slug, $operator).'</div>', LIBXML_NOERROR);
        $root = $doc->getElementsByTagName('div')->item(0);
        $out = [];
        foreach ($root?->childNodes ?? [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $text = trim(self::inline($node));
            match (strtolower($node->tagName)) {
                'h1', 'h2' => $out[] = '## '.$text,
                'h3', 'h4' => $out[] = '### '.$text,
                'ul', 'ol' => $out[] = implode("\n", array_map(
                    fn ($li) => '- '.trim(self::inline($li)),
                    iterator_to_array($node->getElementsByTagName('li')),
                )),
                default => $text !== '' ? $out[] = $text : null,
            };
        }

        return implode("\n\n", $out)."\n";
    }

    private static function inline(DOMNode $node): string
    {
        $s = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $s .= preg_replace('/\s+/', ' ', $child->textContent);
            } elseif ($child instanceof DOMElement) {
                $inner = self::inline($child);
                $s .= match (strtolower($child->tagName)) {
                    'a' => '['.trim($inner).']('.$child->getAttribute('href').')',
                    'strong', 'b' => '**'.trim($inner).'**',
                    'em', 'i' => '*'.trim($inner).'*',
                    'br' => "  \n",
                    default => $inner,
                };
            }
        }

        return $s;
    }
}
