@props(['only' => null, 'title' => 'What our clients say', 'lead' => null])
@php
    $all = $content->get('testimonials');
    $portfolio = $content->get('portfolio');
    $items = $only ? array_intersect_key($all, array_flip((array) $only)) : $all;
@endphp
@if ($items)
    <section class="s" aria-labelledby="tq-{{ $id = 't'.substr(md5(implode(',', array_keys($items))), 0, 6) }}">
        <div class="w">
            <div class="sh"><span class="pill">Client testimonials</span><h2 class="d" id="tq-{{ $id }}">{{ $title }}</h2>@if ($lead)<p class="mu">{{ $lead }}</p>@endif</div>
            <div @class(['tq-grid', 'tq-one' => count($items) === 1])>
                @foreach ($items as $slug => $quote)
                    <figure class="cd pad tq">
                        <blockquote><p>“{{ $quote }}”</p></blockquote>
                        <figcaption>
                            <span class="tq-name">{{ $portfolio[$slug]['name'] ?? $slug }}</span>
                            @isset($portfolio[$slug])<a class="link" href="/portfolio/{{ $slug }}/">{{ $portfolio[$slug]['name'] }} case study</a>@endisset
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif
