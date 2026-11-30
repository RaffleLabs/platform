<x-sf.layout title="Page not found">
    <div class="w">
        <div class="card panel" style="text-align:center;padding:56px 24px;margin:40px auto;max-width:560px">
            <p class="sh-eyebrow" style="justify-content:center">Error 404</p>
            <h1 class="hf page-title" style="margin-top:8px">We can’t find that page</h1>
            <p class="mu" style="margin-top:10px">The link may be old, or the competition may have finished. Everything that’s live is on our competitions page.</p>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:22px">
                <a href="{{ url('/competitions') }}" class="btn">See live competitions</a>
                <a href="{{ url('/') }}" class="ghost" style="min-height:48px">Go to the homepage</a>
            </div>
        </div>
    </div>
</x-sf.layout>
