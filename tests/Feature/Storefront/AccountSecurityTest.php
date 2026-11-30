<?php

namespace Tests\Feature\Storefront;

class AccountSecurityTest extends StorefrontTestCase
{
    public function test_changing_email_needs_the_current_password(): void
    {
        $customer = $this->customer(['email' => 'jo@example.com']);
        $form = ['first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'thief@example.com'];

        $this->signIn($customer)->put($this->url('/account/details'), $form)->assertSessionHasErrors('current_password');
        $this->put($this->url('/account/details'), $form + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->inOperator($this->operator, fn () => $this->assertSame('jo@example.com', $customer->fresh()->email));

        // Other details don't need it.
        $this->put($this->url('/account/details'), ['first_name' => 'Joanne', 'last_name' => 'Bloggs', 'email' => 'jo@example.com'])->assertSessionHasNoErrors();
        $this->put($this->url('/account/details'), $form + ['current_password' => 'password123'])->assertSessionHasNoErrors();
        $this->inOperator($this->operator, fn () => $this->assertSame('thief@example.com', $customer->fresh()->email));
    }
}
