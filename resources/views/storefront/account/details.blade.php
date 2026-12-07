<x-sf.layout title="Your details">
    <div class="w">
        <x-sf.account-nav active="details" />
        <form method="POST" action="{{ url('/account/details') }}" class="card panel stack" style="--gap:16px;max-width:620px">
            @csrf @method('PUT')
            <div class="two">
                <x-sf.field name="first_name" label="First name" :value="$customer->first_name" required />
                <x-sf.field name="last_name" label="Last name" :value="$customer->last_name" required />
            </div>
            <x-sf.field name="email" label="Email" type="email" :value="$customer->email" required />
            <x-sf.field name="phone" label="Mobile" type="tel" :value="$customer->phone" />
            @if ($customer->date_of_birth === null)
                <x-sf.field name="date_of_birth" label="Date of birth" type="date" autocomplete="bday" required hint="We need this once before your first entry: you must be 18 or over." />
            @endif
            <x-sf.field name="current_password" label="Current password" type="password" autocomplete="current-password" hint="Only needed if you’re changing your email." />
            <label class="check"><input type="checkbox" name="marketing_opt_in" value="1" @checked($customer->marketing_opt_in)> Email me about new competitions and offers</label>
            <button class="btn" style="align-self:flex-start">Save details</button>
        </form>
    </div>
</x-sf.layout>
