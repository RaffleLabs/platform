<section class="w section">
    <div class="trust-row" data-in>
        @foreach ([['shield', 'Verified draws', 'Every result can be checked'], ['mail', 'Free postal entry', 'On every competition'], ['lock', 'Secure payments', 'Card details never touch this site'], ['user', '18+ UK only', 'Play responsibly']] as [$ic, $t, $b])
            <div class="trust-item"><span class="tile-ic"><x-sf.icon :name="$ic" :size="18" /></span><span><b>{{ $t }}</b><span class="mu">{{ $b }}</span></span></div>
        @endforeach
    </div>
</section>
