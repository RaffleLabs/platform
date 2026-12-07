<x-sf.layout title="Set your password">
    <div class="w form-narrow" style="padding-top:48px">
        <form method="POST" action="{{ url('/welcome/'.$person->id) }}" class="card panel stack" style="--gap:16px">
            @csrf
            <input type="hidden" name="expires" value="{{ $expires }}">
            <input type="hidden" name="signature" value="{{ $signature }}">
            <h1 class="hf" style="font-size:26px">Welcome back, {{ $person->first_name }}</h1>
            <p class="mu">Your account has moved to our new site{{ $person->credit_pence > 0 ? ' with your '.\App\Pricing\Money::format($person->credit_pence).' balance' : '' }}. Choose a password to sign in.</p>
            <x-sf.field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 8 characters." required />
            <x-sf.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <button class="btn btn-lg btn-block">Save and sign in</button>
        </form>
    </div>
</x-sf.layout>
