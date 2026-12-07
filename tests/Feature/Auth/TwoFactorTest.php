<?php

namespace Tests\Feature\Auth;

use App\Auth\Totp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_codes_match_the_rfc_6238_test_vector(): void
    {
        // RFC 6238 appendix B: secret "12345678901234567890" (base32 below), SHA-1, last 6 digits.
        $totp = new Totp;
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', $totp->code($secret, 59));
        $this->assertSame('081804', $totp->code($secret, 1111111109));
        $this->assertSame('005924', $totp->code($secret, 1234567890));
    }

    public function test_a_user_turns_it_on_and_then_needs_a_code_to_sign_in(): void
    {
        $user = User::factory()->create();
        $totp = new Totp;

        $this->actingAs($user)->post('/settings/two-factor')->assertRedirect('/settings/two-factor');
        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotNull($secret);
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->post('/settings/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $response = $this->post('/settings/two-factor/confirm', ['code' => $totp->code($secret)]);
        $response->assertSessionHas('two_factor_recovery_codes');
        $codes = session('two_factor_recovery_codes');
        $this->assertCount(8, $codes);
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        // The code that confirmed setup can't be used again; a recovery code works once.
        $this->post('/two-factor-challenge', ['code' => $totp->code($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['recovery_code' => strtoupper($codes[0])])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_the_challenge_needs_a_correct_password_first(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');
        $this->post('/two-factor-challenge', ['code' => '123456'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_turning_it_off_needs_the_password(): void
    {
        $user = $this->userWithTwoFactor();
        $this->actingAs($user)->delete('/settings/two-factor', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->delete('/settings/two-factor', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_rafflelabs_staff_must_set_it_up_before_using_the_admin(): void
    {
        config(['platform.require_admin_two_factor' => true]);
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();

        $this->actingAs($admin)->get('/admin')->assertRedirect('/settings/two-factor');

        $admin = $this->userWithTwoFactor($admin);
        $this->actingAs($admin)->get('/admin')->assertOk();
        // ...and can't turn it off.
        $this->delete('/settings/two-factor', ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }

    private function userWithTwoFactor(?User $user = null): User
    {
        $user ??= User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => (new Totp)->secret(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [hash('sha256', 'aaaaa-bbbbb')],
        ])->save();

        return $user;
    }
}
