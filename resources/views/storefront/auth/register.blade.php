<x-sf.layout title="Create an account">
    <div class="w form-narrow" style="padding-top:48px;max-width:560px">
        <form method="POST" action="{{ url('/register') }}" class="card panel glow stack" style="--gap:16px">
            @csrf
            <div class="stack" style="--gap:6px"><h1 class="hf" style="font-size:28px">Create an account</h1><p class="mu">You need to be 18 or over and live in the UK to enter.</p></div>
            <div class="two">
                <x-sf.field name="first_name" label="First name" autocomplete="given-name" required />
                <x-sf.field name="last_name" label="Last name" autocomplete="family-name" required />
            </div>
            <x-sf.field name="email" label="Email" type="email" autocomplete="email" required />
            <div class="two">
                <x-sf.field name="date_of_birth" label="Date of birth" type="date" autocomplete="bday" required />
                <x-sf.field name="phone" label="Mobile (optional)" type="tel" autocomplete="tel" hint="Only used if you win." />
            </div>
            <div class="two">
                <x-sf.field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 8 characters." required />
                <x-sf.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            </div>
            <x-sf.field name="monthly_limit" label="Monthly spending limit (£, optional)" inputmode="decimal" placeholder="e.g. 50" hint="The most you can spend on entries each calendar month. You can change it any time in your account; 0 stops all spending." />
            <label class="check"><input type="checkbox" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in'))> Email me about new competitions and offers (unsubscribe any time)</label>
            <label class="check"><input type="checkbox" name="terms" value="1" required> I’m 18 or over and accept the <a class="link" href="{{ url('/terms') }}" target="_blank">terms</a> and <a class="link" href="{{ url('/privacy') }}" target="_blank">privacy policy</a></label>
            @error('terms')<span class="error">{{ $message }}</span>@enderror
            <button class="btn btn-lg btn-block">Create account</button>
            <p class="mu" style="text-align:center;font-size:14px">Already have one? <a class="link" href="{{ url('/login') }}">Log in</a></p>
        </form>
    </div>
</x-sf.layout>
