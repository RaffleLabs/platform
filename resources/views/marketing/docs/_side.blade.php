{{-- The docs sidebar: search and every page by section. On phones it folds into "Browse the docs". --}}
@props(['docs', 'current' => null])
<aside class="docs-side">
    <div class="docs-search" data-docs-search>
        <label for="docs-q" class="sr-only">Search the docs</label>
        <input id="docs-q" type="search" class="docs-q" placeholder="Search the docs" autocomplete="off" data-docs-q>
        <kbd class="docs-kbd" aria-hidden="true">/</kbd>
        <ul class="docs-results" data-docs-results hidden></ul>
    </div>
    <details class="docs-nav" open data-docs-nav data-fold>
        <summary>Browse the docs</summary>
        <nav aria-label="Docs">
            @foreach ($docs->index() as $section => $pages)
                <p class="docs-sec">{{ $section }}</p>
                <ul>
                    @foreach ($pages as $slug => $label)
                        <li><a href="/docs/{{ $slug }}/" @if ($slug === $current) aria-current="page" @endif>{{ $label }}</a></li>
                    @endforeach
                </ul>
            @endforeach
        </nav>
    </details>
</aside>
