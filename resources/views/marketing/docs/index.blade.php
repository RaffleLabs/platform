<x-mk.layout title="RaffleLabs Docs: Help for Running Your Competition Site"
    description="Step-by-step help for running a prize competition site on RaffleLabs: setting up, competitions, instant wins, draws, payments, your website and the prize draw code."
    :path="$path" :breadcrumbs="[['Docs', '/docs/']]">
    <section class="page-hero docs-hero">
        <div class="w">
            <span class="pill">Docs</span>
            <h1 class="d">How to run your site on RaffleLabs</h1>
            <p class="lead mu">Everything you need, from your first competition to your thousandth draw. Search, or pick a section below.</p>
        </div>
    </section>
    <div class="w docs docs-home">
        @include('marketing.docs._side', ['docs' => $docs, 'current' => null])
        <div class="docs-main">
            <div class="cd pad docs-start">
                <h2 class="d">New to RaffleLabs?</h2>
                <p class="mu">Start with <a class="link" href="/docs/{{ $docs->slugs()[0] }}/">Getting started</a>. It takes you from signing up to your site going live, in the order that works best.</p>
            </div>
            <div class="docs-sections">
                @foreach ($docs->index() as $section => $pages)
                    <section class="cd pad">
                        <h2 class="d">{{ $section }}</h2>
                        <ul>
                            @foreach ($pages as $slug => $label)
                                <li><a href="/docs/{{ $slug }}/">{{ $label }}</a></li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</x-mk.layout>
