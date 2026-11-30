<section class="w section">
    <div class="card drawnight" data-in>
        <div class="stack" style="--gap:16px">
            <span class="sh-eyebrow"><x-sf.icon name="star" :size="13" />{{ $s['eyebrow'] }}</span>
            <h2 class="hf" style="font-size:clamp(26px,3.6vw,40px)">{{ $s['heading'] }}</h2>
            <p class="mu" style="max-width:520px">Entries are sealed when a competition closes. The winning number comes from a public random source nobody controls, and every draw comes with a certificate you can check yourself.</p>
            @if ($nextLive)
                <div class="countdown" data-countdown="{{ $nextLive->closesIso() }}" role="timer" aria-label="Time to the next live draw" style="max-width:420px">
                    @foreach (['d' => 'Days', 'h' => 'Hrs', 'm' => 'Mins', 's' => 'Secs'] as $u => $label)
                        <div><b class="hf" data-unit="{{ $u }}">00</b><span>{{ $label }}</span></div>
                    @endforeach
                </div>
            @endif
            <div class="row wrap">
                @if ($nextLive)<a href="{{ $nextLive->url() }}" class="btn">Next draw: {{ \Illuminate\Support\Str::limit($nextLive->competition->title, 32) }}</a>@endif
                <a href="{{ url('/results') }}" class="ghost">See all results</a>
            </div>
        </div>
        @if ($lastDraw)
            <a href="{{ url('/verify/'.$lastDraw->verity_ref) }}" class="cert">
                <span class="row between"><span class="tag tag-tint"><x-sf.icon name="shield" :size="12" />Draw certificate</span><span class="mu" style="font-size:12px">{{ \App\Support\LocalTime::human($lastDraw->verity->drawn_at) }}</span></span>
                <b class="hf" style="font-size:18px">{{ $lastDraw->title }}</b>
                <dl>
                    <div><dt>Entries sealed</dt><dd class="mono">{{ number_format($lastDraw->verity->entries_count ?? 0) }}</dd></div>
                    @if ($lastDraw->verity->beacon_round)<div><dt>Random source</dt><dd class="mono">drand round {{ number_format($lastDraw->verity->beacon_round) }}</dd></div>@endif
                    @if ($lastDrawWinner)<div><dt>Winning ticket</dt><dd class="mono">#{{ number_format($lastDrawWinner->ticket_number) }}</dd></div>@endif
                    <div><dt>Certificate</dt><dd class="mono">verify/{{ $lastDraw->verity_ref }}</dd></div>
                </dl>
            </a>
        @endif
    </div>
</section>
