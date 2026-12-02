@php
    $site = 'https://'.config('platform.marketing_host');
    $article = array_filter([
        '@type' => 'TechArticle',
        'headline' => $page['title'],
        'description' => $page['description'],
        'dateModified' => $page['updated'] ?: null,
        'inLanguage' => 'en-GB',
        'mainEntityOfPage' => $site.$path,
        'articleSection' => $page['section'],
        'publisher' => ['@id' => $site.'/#organization'],
    ]);
@endphp
<x-mk.layout :title="$page['title'].' | RaffleLabs Docs'" :description="$page['description']" :path="$path" type="article"
    :breadcrumbs="[['Docs', '/docs/'], [$page['title'], $path]]" :schema="[$article]">
    <div class="w docs">
        @include('marketing.docs._side', ['docs' => $docs, 'current' => $page['slug']])
        <article class="docs-main">
            <p class="docs-eyebrow"><a href="/docs/">Docs</a> · {{ $page['section'] }}</p>
            <h1 class="d docs-h1">{{ $page['title'] }}</h1>
            @if ($page['description'])<p class="docs-lead mu">{{ $page['description'] }}</p>@endif
            <div class="docs-actions">
                <button type="button" class="btn docs-copy" data-docs-copy="/docs/{{ $page['slug'] }}.md">Copy page</button>
                <a class="link" href="/docs/{{ $page['slug'] }}.md">View as Markdown</a>
            </div>
            <div class="docs-body">{!! $page['html'] !!}</div>
            <nav class="docs-pager" aria-label="Previous and next">
                @if ($prev)<a class="cd pad" href="/docs/{{ $prev['slug'] }}/"><span class="su">Previous</span><b>← {{ $prev['title'] }}</b></a>@else<span></span>@endif
                @if ($next)<a class="cd pad docs-next" href="/docs/{{ $next['slug'] }}/"><span class="su">Next</span><b>{{ $next['title'] }} →</b></a>@endif
            </nav>
            <p class="su docs-foot">@if ($page['updated'])Updated <time datetime="{{ $page['updated'] }}">{{ \Illuminate\Support\Carbon::parse($page['updated'])->format('j F Y') }}</time>. @endif Can’t find what you need? <a class="link" href="/contact/">Ask us</a>.</p>
        </article>
        @if (count($page['toc']) > 1)
            <nav class="docs-toc" aria-label="On this page">
                <p class="docs-sec">On this page</p>
                <ul>@foreach ($page['toc'] as $h)<li><a href="#{{ $h['id'] }}">{{ $h['text'] }}</a></li>@endforeach</ul>
            </nav>
        @endif
    </div>
</x-mk.layout>
