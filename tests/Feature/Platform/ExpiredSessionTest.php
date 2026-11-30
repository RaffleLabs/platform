<?php

namespace Tests\Feature\Platform;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

class ExpiredSessionTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    public function test_an_expired_form_goes_back_with_a_message_and_what_was_typed(): void
    {
        $operator = $this->makeOperator();
        $this->app->instance(ValidateCsrfToken::class, new class extends ValidateCsrfToken
        {
            public function __construct() {}

            public function handle($request, \Closure $next)
            {
                throw new TokenMismatchException('CSRF token mismatch.');
            }
        });

        $this->from($operator->url('login'))->post($operator->url('login'), ['email' => 'jo@example.com', 'password' => 'secret'])
            ->assertRedirect($operator->url('login'))
            ->assertSessionHasErrors('session')
            ->assertSessionHasInput('email', 'jo@example.com')
            ->assertSessionMissing('_old_input.password');
    }
}
