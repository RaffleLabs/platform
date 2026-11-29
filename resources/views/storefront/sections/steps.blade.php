<section class="w section">
    <div class="steps-card" data-in>
        <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']" center />
        <ol class="steps2" style="--n:{{ count($s['items']) }}">
            @foreach ($s['items'] as $i => $item)
                <li data-in style="--d:{{ $i * 0.08 }}s">
                    <span class="steps2-n"><x-sf.icon :name="['pointer', 'ticket', 'trophy', 'star'][$i] ?? 'star'" :size="20" /></span>
                    <span class="steps2-k">Step {{ $i + 1 }}</span>
                    <b class="hf">{{ $item['title'] }}</b>
                    <p class="mu">{{ $item['body'] }}</p>
                </li>
            @endforeach
        </ol>
        <div style="text-align:center;margin-top:26px"><a href="{{ url('/competitions') }}" class="btn">Enter now <x-sf.icon name="arrow" :size="15" /></a></div>
    </div>
</section>
