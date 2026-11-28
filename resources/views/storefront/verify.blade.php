<x-sf.layout :title="'Verify '.$competition->title" active="results">
    <x-slot:head>
        <script type="module" src="{{ url('/vendor/verity/verify-page/verity-verify.js') }}"></script>
        <style>verity-verify{--verity-ok:#22c55e;--verity-bad:#ef4444;--verity-muted:var(--mu);--verity-font:var(--bf);display:block}</style>
    </x-slot:head>
    <div class="w">
        <div class="page-head stack" style="--gap:8px">
            <span class="lab">Verification</span>
            <h1 class="hf page-title">{{ $competition->title }}</h1>
            <p class="mu" style="max-width:680px">Your browser downloads this competition’s public record and checks it independently: the seed against the commitment published before sales, the instant-win table, the entry list, drand’s signature on the round, and the draw itself. Nothing on this page trusts our server’s word.</p>
            <p class="mono mu">{{ $ref }} · <a class="link" href="{{ url('/verify/'.$ref.'/record.json') }}">Download the record (JSON)</a></p>
        </div>
        <div class="card panel">
            @if (in_array($competition->status(), ['draft', 'scheduled']))
                <p class="mu">This competition hasn’t opened yet.</p>
            @else
                <verity-verify src="{{ url('/verify/'.$ref.'/record.json') }}"></verity-verify>
                <noscript><p class="mu">Turn on JavaScript to check the draw in your browser, or download the record and use Verity’s open-source verifier.</p></noscript>
            @endif
        </div>
    </div>
</x-sf.layout>
