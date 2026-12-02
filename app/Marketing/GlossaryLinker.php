<?php

namespace App\Marketing;

use Illuminate\Support\HtmlString;

/**
 * Links the first mention of each glossary term in a guide to its entry on /glossary/. One linker per page:
 * it remembers which terms it has already linked. Only plain text is touched, never text inside a link,
 * and a guide's own subject term isn't linked from that guide.
 */
final class GlossaryLinker
{
    /** @var array<string, string> lower-case phrase => term slug, longest phrases first */
    private array $phrases = [];

    /** @var array<string, true> */
    private array $used = [];

    /** @param list<string> $skip term slugs not to link on this page */
    public function __construct(array $terms, array $skip = [])
    {
        foreach ($terms as $slug => $t) {
            if (in_array($slug, $skip, true)) {
                continue;
            }
            foreach ($t['match'] as $phrase) {
                $this->phrases[mb_strtolower($phrase)] = $slug;
            }
        }
        uksort($this->phrases, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    }

    public function link(HtmlString|string $html): HtmlString
    {
        if ($this->phrases === []) {
            return new HtmlString((string) $html);
        }
        $parts = preg_split('/(<[^>]+>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $inLink = 0;
        foreach ($parts as $i => $part) {
            if ($part[0] === '<') {
                if (preg_match('#^<a\b#i', $part)) {
                    $inLink++;
                } elseif (preg_match('#^</a>#i', $part)) {
                    $inLink = max(0, $inLink - 1);
                }

                continue;
            }
            if ($inLink === 0) {
                $parts[$i] = $this->linkText($part);
            }
        }

        return new HtmlString(implode('', $parts));
    }

    private function linkText(string $text): string
    {
        foreach ($this->phrases as $phrase => $slug) {
            if (isset($this->used[$slug])) {
                continue;
            }
            $pattern = '/(?<![\p{L}\p{N}-])('.preg_quote($phrase, '/').')(?![\p{L}\p{N}-])/iu';
            if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                $this->used[$slug] = true;
                [$found, $at] = $m[1];
                $link = '<a class="gloss" href="/glossary/#'.$slug.'">'.$found.'</a>';

                // Link the rest of this text too, in case it mentions another term.
                return $this->linkText(substr($text, 0, $at)).$link.$this->linkText(substr($text, $at + strlen($found)));
            }
        }

        return $text;
    }
}
