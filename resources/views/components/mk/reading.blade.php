@props(['path', 'title' => 'Further reading'])
@php($links = $content->get('reading')[$path] ?? [])
@if ($links)
    <section class="s reading">
        <div class="w">
            <div class="sh left"><h2 class="d" style="font-size:24px">{{ $title }}</h2></div>
            <div class="g2">
                @foreach ($links as [$text, $href, $why])
                    <p class="cd pad tile"><a class="link reading-link" href="{{ $href }}">{{ $text }} →</a><span class="mu" style="display:block;margin-top:6px;font-size:14px">{{ $why }}</span></p>
                @endforeach
            </div>
        </div>
    </section>
@endif
