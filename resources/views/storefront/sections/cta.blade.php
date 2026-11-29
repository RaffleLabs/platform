@unless ($customer && $s['button_link'] === '/register')
<section class="w section">
    <div class="cta-card" data-in>
        <div>
            <h2 class="hf sh-title">{{ $s['heading'] }}</h2>
            @if ($s['body'])<p class="mu" style="margin-top:10px;max-width:520px">{{ $s['body'] }}</p>@endif
        </div>
        @if ($s['button_label'])<a href="{{ $s['button_link'] }}" class="btn btn-lg btn-shine">{{ $s['button_label'] }} <x-sf.icon name="star" :size="14" /></a>@endif
    </div>
</section>
@endunless
