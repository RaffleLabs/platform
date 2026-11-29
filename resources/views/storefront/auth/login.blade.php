<x-sf.layout title="Sign in">
    <div class="w form-narrow" style="padding-top:48px">
        <form method="POST" action="{{ url('/login') }}" class="card panel glow stack" style="--gap:16px">
            @csrf
            <h1 class="hf" style="font-size:28px">Sign in</h1>
            <x-sf.field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-sf.field name="password" label="Password" type="password" autocomplete="current-password" required />
            <div class="row between wrap">
                <label class="check"><input type="checkbox" name="remember" value="1" checked> Keep me signed in</label>
                <a class="link" style="font-size:13px" href="{{ url('/forgot-password') }}">Forgot password?</a>
            </div>
            <button class="btn btn-lg btn-block">Sign in</button>
            <p class="mu" style="text-align:center;font-size:14px">New here? <a class="link" href="{{ url('/register') }}">Create an account</a></p>
        </form>
    </div>
</x-sf.layout>
