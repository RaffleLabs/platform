@props(['type', 'button' => 'Send message', 'volume' => false, 'company' => false, 'message' => false, 'id' => 'enquiry'])
<form method="POST" action="/enquiries/" class="cd pad form" id="{{ $id }}">
    @csrf
    <input type="hidden" name="type" value="{{ $type }}">
    <input type="hidden" name="page" value="{{ request()->getPathInfo() }}">
    <div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="nickname" tabindex="-1" autocomplete="off"></label></div>
    @if (session('enquiry_sent') === $type)
        <div class="notice" role="status">Thanks, we’ve got your message and will be in touch shortly.</div>
    @endif
    <div class="two">
        <div class="field"><label for="{{ $id }}-first">First name</label><input id="{{ $id }}-first" class="input" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required>@error('first_name')<span class="error">{{ $message }}</span>@enderror</div>
        <div class="field"><label for="{{ $id }}-last">Last name</label><input id="{{ $id }}-last" class="input" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name"></div>
    </div>
    <div class="two">
        <div class="field"><label for="{{ $id }}-email">Email</label><input id="{{ $id }}-email" class="input" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>@error('email')<span class="error">{{ $message }}</span>@enderror</div>
        <div class="field"><label for="{{ $id }}-phone">Contact number</label><input id="{{ $id }}-phone" class="input" type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel"></div>
    </div>
    @if ($volume)
        <div class="field"><label for="{{ $id }}-volume">Average monthly processing volume</label>
            <select id="{{ $id }}-volume" class="input" name="volume" required><option value="">Choose…</option>@foreach ($content->get('volumes') as $v)<option @selected(old('volume') === $v)>{{ $v }}</option>@endforeach</select>
            @error('volume')<span class="error">{{ $message }}</span>@enderror
        </div>
    @endif
    @if ($company)
        <div class="two">
            <div class="field"><label for="{{ $id }}-company">Company name</label><input id="{{ $id }}-company" class="input" name="company" value="{{ old('company') }}" autocomplete="organization"></div>
            <div class="field"><label for="{{ $id }}-website">Website</label><input id="{{ $id }}-website" class="input" name="website" value="{{ old('website') }}" placeholder="https://"></div>
        </div>
    @endif
    @if ($message)
        <div class="field"><label for="{{ $id }}-message">Message</label><textarea id="{{ $id }}-message" class="input" name="message">{{ old('message') }}</textarea>@error('message')<span class="error">{{ $message }}</span>@enderror</div>
    @endif
    <p class="su" style="font-size:12px">By sending this you agree we can contact you about your enquiry. See our <a class="link" href="/privacy-policy/">privacy policy</a>.</p>
    <button type="submit" class="btn btn-lime btn-lg" style="justify-self:start">{{ $button }}</button>
</form>
