<?php

namespace Tests\Feature\Storefront;

use App\Models\Tenant\Customer;
use App\Notifications\CustomerResetPassword;
use Illuminate\Support\Facades\Notification;

class AccountsTest extends StorefrontTestCase
{
    private function details(array $overrides = []): array
    {
        return $overrides + [
            'first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'Jo@Example.com', 'date_of_birth' => '1995-06-01',
            'password' => 'correct-horse', 'password_confirmation' => 'correct-horse', 'terms' => '1',
        ];
    }

    public function test_an_adult_can_sign_up_and_is_signed_in(): void
    {
        $this->post($this->url('/register'), $this->details())->assertRedirect($this->url('/account'));
        $this->assertAuthenticated('customer');
        $this->assertSame('jo@example.com', $this->inOperator($this->operator, fn () => Customer::sole()->email));
        $this->get($this->url('/account'))->assertOk()->assertSee('Hi Jo');
    }

    public function test_under_18s_cannot_sign_up(): void
    {
        $this->post($this->url('/register'), $this->details(['date_of_birth' => now()->subYears(17)->toDateString()]))
            ->assertSessionHasErrors(['date_of_birth' => 'You need to be 18 or over to enter.']);
        $this->assertGuest('customer');
    }

    public function test_customers_belong_to_one_site_only(): void
    {
        $this->customer(['email' => 'alex@example.com']);
        $this->makeOperator(['name' => 'Vault Nine', 'slug' => 'vaultnine']);

        // Same email, different operator: a separate account.
        $this->post('http://vaultnine.rafflelabs.test/login', ['email' => 'alex@example.com', 'password' => 'password123'])->assertSessionHasErrors('email');
        $this->post($this->url('/login'), ['email' => 'alex@example.com', 'password' => 'password123'])->assertRedirect($this->url('/account'));
    }

    public function test_sign_in_is_rate_limited(): void
    {
        $this->customer();
        foreach (range(1, 5) as $i) {
            $this->post($this->url('/login'), ['email' => 'alex@example.com', 'password' => 'wrong']);
        }
        $this->post($this->url('/login'), ['email' => 'alex@example.com', 'password' => 'password123'])->assertSessionHasErrors('email');
        $this->assertGuest('customer');
    }

    public function test_password_reset_emails_a_link_to_the_operators_site(): void
    {
        Notification::fake();
        $customer = $this->customer();
        $this->post($this->url('/forgot-password'), ['email' => 'alex@example.com'])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($customer, CustomerResetPassword::class, function (CustomerResetPassword $n) use (&$token, $customer) {
            $token = $n->token;

            return str_contains($n->toMail($customer)->actionUrl, 'https://northstar.rafflelabs.test/reset-password/');
        });
        $this->post($this->url('/reset-password'), ['token' => $token, 'email' => 'alex@example.com', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertRedirect($this->url('/login'));
        $this->post($this->url('/login'), ['email' => 'alex@example.com', 'password' => 'new-password-1'])->assertRedirect($this->url('/account'));
    }

    public function test_account_pages_need_signing_in(): void
    {
        $this->get($this->url('/account'))->assertRedirect($this->url('/login'));
        $this->get($this->url('/checkout'))->assertRedirect($this->url('/login'));
    }

    public function test_a_real_sign_in_session_reaches_checkout_and_the_account(): void
    {
        // Without actingAs: the session's customer must be loaded from the operator's database.
        $c = $this->competition();
        $this->customer();
        $this->post($this->url('/login'), ['email' => 'alex@example.com', 'password' => 'password123'])->assertRedirect($this->url('/account'));
        // Like a new request on a real server: the guard must load the customer from the session again.
        $this->app['auth']->forgetGuards();
        $this->get($this->url('/account'))->assertOk()->assertSee('Hi Alex');
        $this->app['auth']->forgetGuards();
        $this->post($this->url('/basket'), ['competition' => $c->id, 'quantity' => 1]);
        $this->get($this->url('/checkout'))->assertOk()->assertSee('Pay securely');
        $this->get($this->url('/login'))->assertRedirect($this->url('/account'));
    }
}
