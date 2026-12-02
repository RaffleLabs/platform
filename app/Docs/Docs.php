<?php

namespace App\Docs;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The help docs at /docs/: a knowledge base for operators on how to run their site on RaffleLabs.
 *
 * Each page is a Markdown file in resources/docs/{slug}.md starting with a small front matter block:
 *
 *     ---
 *     title: Create a competition
 *     description: One line for search results and the page intro.
 *     updated: 2026-12-02
 *     ---
 *
 * The sidebar order and sections live in resources/docs/_index.php. To add a page: write the file, add its slug
 * to the index, and it appears in the sidebar, search, sitemap and llms.txt. Markdown is GitHub-flavoured
 * (tables work). A blockquote starting with **Tip:**, **Note:** or **Important:** becomes a coloured callout.
 */
final class Docs
{
    /** @return array<string, array<string, string>> section title => [slug => sidebar title] */
    public function index(): array
    {
        return require resource_path('docs/_index.php');
    }

    /** @return list<string> every slug, in reading order */
    public function slugs(): array
    {
        return array_merge(...array_map('array_keys', array_values($this->index())));
    }

    public function exists(string $slug): bool
    {
        return in_array($slug, $this->slugs(), true) && is_file($this->file($slug));
    }

    /**
     * @return array{slug: string, title: string, description: string, updated: string, section: string, markdown: string,
     *               html: string, toc: list<array{id: string, text: string}>, text: string}
     */
    public function page(string $slug): array
    {
        $file = $this->file($slug);
        if (! is_file($file)) {
            throw new RuntimeException("No docs page {$slug}");
        }

        return Cache::remember('docs:'.$slug.':'.filemtime($file), 3600, function () use ($slug, $file) {
            $raw = (string) file_get_contents($file);
            if (! preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $raw, $m)) {
                throw new RuntimeException("{$slug}.md needs a front matter block");
            }
            $meta = [];
            foreach (explode("\n", $m[1]) as $line) {
                if (str_contains($line, ':')) {
                    [$k, $v] = array_map('trim', explode(':', $line, 2));
                    $meta[$k] = $v;
                }
            }
            $markdown = trim($m[2]);
            [$html, $toc] = $this->render($markdown);

            return [
                'slug' => $slug,
                'title' => $meta['title'] ?? Str::headline($slug),
                'description' => $meta['description'] ?? '',
                'updated' => $meta['updated'] ?? '',
                'section' => $this->sectionOf($slug),
                'markdown' => $markdown,
                'html' => $html,
                'toc' => $toc,
                'text' => trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? ''),
            ];
        });
    }

    /** @return array{0: ?string, 1: ?string} previous and next slugs in reading order */
    public function neighbours(string $slug): array
    {
        $all = $this->slugs();
        $i = array_search($slug, $all, true);

        return [$i > 0 ? $all[$i - 1] : null, $i !== false && $i < count($all) - 1 ? $all[$i + 1] : null];
    }

    /** What the search box looks through: title, section, headings and the text, for every page. */
    public function searchIndex(): array
    {
        return array_map(function (string $slug) {
            $p = $this->page($slug);

            return ['s' => $slug, 't' => $p['title'], 'c' => $p['section'], 'h' => array_column($p['toc'], 'text'), 'x' => Str::limit($p['text'], 1500, '')];
        }, array_values(array_filter($this->slugs(), fn ($s) => is_file($this->file($s)))));
    }

    public function sectionOf(string $slug): string
    {
        foreach ($this->index() as $section => $pages) {
            if (isset($pages[$slug])) {
                return $section;
            }
        }

        return '';
    }

    private function file(string $slug): string
    {
        return resource_path('docs/'.basename($slug).'.md');
    }

    /** @return array{0: string, 1: list<array{id: string, text: string}>} */
    private function render(string $markdown): array
    {
        $html = (string) Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // Callouts: > **Tip:** … / **Note:** … / **Important:** …
        $html = (string) preg_replace_callback('#<blockquote>\s*<p><strong>(Tip|Note|Important):</strong>#', fn ($m) => '<blockquote class="callout callout-'.strtolower($m[1]).'"><p><strong>'.$m[1].':</strong>', $html);

        // Anchors on h2 and h3, and the "On this page" list from the h2s.
        $toc = [];
        $used = [];
        $html = (string) preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function ($m) use (&$toc, &$used) {
            $text = trim(strip_tags($m[2]));
            $id = Str::slug($text) ?: 'section';
            $base = $id;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = "{$base}-{$n}";
            }
            $used[$id] = true;
            if ($m[1] === '2') {
                $toc[] = ['id' => $id, 'text' => $text];
            }

            return "<h{$m[1]} id=\"{$id}\"><a class=\"anchor\" href=\"#{$id}\" aria-hidden=\"true\" tabindex=\"-1\">#</a>{$m[2]}</h{$m[1]}>";
        }, $html);

        // Links to other sites open in a new tab; links to the dashboard stay put.
        $html = (string) preg_replace('#<a href="(https?://(?!rafflelabs\.co\.uk)[^"]+)">#', '<a href="$1" target="_blank" rel="noopener">', $html);

        return [$html, $toc];
    }
}
