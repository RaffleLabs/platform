@if ($s['business_unit_id'] || $s['profile_url'])
<section class="w section">
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']" />
    <div class="card tp-card" data-in>
        @if ($s['business_unit_id'])
            {{-- Trustpilot's own widget: their stars, score and reviews, straight from Trustpilot. --}}
            <div class="trustpilot-widget" data-locale="en-GB" data-template-id="54ad5defc6454f065c28af8b" data-businessunit-id="{{ $s['business_unit_id'] }}"
                 data-style-height="240px" data-style-width="100%" data-theme="{{ $theme->isLight() ? 'light' : 'dark' }}" data-stars="4,5">
                <a href="{{ $s['profile_url'] ?: 'https://uk.trustpilot.com/' }}" target="_blank" rel="noopener">See our reviews on Trustpilot</a>
            </div>
            <script async src="https://widget.trustpilot.com/bootstrap/v5/tp.widget.bootstrap.min.js"></script>
        @else
            <div class="row between wrap" style="--gap:14px">
                <span class="tp-mark"><span class="tp-star">★</span> Trustpilot</span>
                <a class="btn" href="{{ $s['profile_url'] }}" target="_blank" rel="noopener">Read our reviews</a>
            </div>
        @endif
    </div>
</section>
@endif
