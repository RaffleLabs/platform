<x-sf.layout title="Choose a new password">
    <div class="w form-narrow" style="padding-top:48px">
        <form method="POST" action="{{ url('/reset-password') }}" class="card panel stack" style="--gap:16px">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <h1 class="hf" style="font-size:26px">Choose a new password</h1>
            <x-sf.field name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
            <x-sf.field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 8 characters." required />
            <x-sf.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <button class="btn btn-lg btn-block">Save password</button>
        </form>
    </div>
</x-sf.layout>
