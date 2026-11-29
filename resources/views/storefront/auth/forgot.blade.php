<x-sf.layout title="Reset your password">
    <div class="w form-narrow" style="padding-top:48px">
        <form method="POST" action="{{ url('/forgot-password') }}" class="card panel stack" style="--gap:16px">
            @csrf
            <h1 class="hf" style="font-size:26px">Reset your password</h1>
            <p class="mu">Enter your email and we’ll send you a link to choose a new password.</p>
            <x-sf.field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <button class="btn btn-lg btn-block">Send reset link</button>
            <a class="link" style="text-align:center;font-size:14px" href="{{ url('/login') }}">Back to sign in</a>
        </form>
    </div>
</x-sf.layout>
