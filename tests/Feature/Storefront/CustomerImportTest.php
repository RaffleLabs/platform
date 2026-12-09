<?php

namespace Tests\Feature\Storefront;

use App\Customers\WelcomeLink;
use App\Mail\AccountMoved;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

class CustomerImportTest extends StorefrontTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->operator->users()->attach($this->owner->id, ['role' => 'owner']);
    }

    private function upload(string $csv, string $source = 'rafflex'): CustomerImport
    {
        $file = UploadedFile::fake()->createWithContent('customers.csv', $csv);
        $this->actingAs($this->owner)->post('http://localhost/sites/northstar/customers/import', ['file' => $file, 'source' => $source])
            ->assertSessionHasNoErrors()->assertRedirect();

        return $this->inOperator($this->operator, fn () => CustomerImport::latest('id')->firstOrFail());
    }

    public function test_customers_and_balances_come_across_from_a_rafflex_export(): void
    {
        $this->customer(['email' => 'existing@example.com']);
        $import = $this->upload("\xEF\xBB\xBFEmail,First Name,Last Name,Wallet Balance,Date of Birth,Marketing\n"
            ."jo@example.com,Jo,Bloggs,£12.50,14/02/1988,yes\n"
            ."EXISTING@example.com,Ex,Isting,50,01/01/1980,yes\n"
            ."kid@example.com,Kid,Young,5,01/01/2015,no\n"
            ."not-an-email,No,Email,1,,\n"
            ."sam@example.com,Sam,Lee,,,no\n");

        // Columns are recognised from their names.
        $this->assertEquals(['email' => 0, 'first_name' => 1, 'last_name' => 2], array_intersect_key($import->mapping, array_flip(['email', 'first_name', 'last_name'])));
        $this->assertSame(3, $import->mapping['balance']);

        $this->actingAs($this->owner)->post("http://localhost/sites/northstar/customers/import/{$import->id}/run", [
            'mapping' => $import->mapping, 'send_invites' => true,
        ])->assertSessionHasNoErrors();

        $this->inOperator($this->operator, function () use ($import) {
            $import->refresh();
            $this->assertSame(['done', 2, 3, 1250], [$import->status, $import->created_count, $import->skipped_count, $import->credit_pence]);

            $jo = Customer::where('email', 'jo@example.com')->firstOrFail();
            $this->assertSame([1250, '1988-02-14', true, 'rafflex'], [$jo->credit_pence, $jo->date_of_birth->toDateString(), $jo->marketing_opt_in, $jo->imported_from]);
            $this->assertSame('import', $jo->creditTransactions()->first()->reason);

            $sam = Customer::where('email', 'sam@example.com')->firstOrFail();
            $this->assertNull($sam->date_of_birth);
            $this->assertFalse($sam->marketing_opt_in);
            $this->assertStringContainsString('date of birth', (string) $sam->entryBlock());

            $this->assertSame(0, Customer::where('email', 'existing@example.com')->firstOrFail()->credit_pence); // never doubled
            $this->assertFalse(Customer::where('email', 'kid@example.com')->exists());
        });
        Mail::assertSent(AccountMoved::class, 2);
    }

    public function test_the_welcome_link_sets_a_password_once(): void
    {
        $customer = $this->inOperator($this->operator, fn () => Customer::create([
            'first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'password' => 'x'.str_repeat('y', 40), 'date_of_birth' => null,
        ]));
        $link = $this->inOperator($this->operator, fn () => app(WelcomeLink::class)->make($customer));
        $this->assertStringStartsWith('https://northstar.rafflelabs.test/welcome/', $link);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

        $this->get($this->url("/welcome/{$customer->id}?expires={$q['expires']}&signature={$q['signature']}"))->assertOk()->assertSee('Welcome back, Jo');
        $this->post($this->url("/welcome/{$customer->id}"), $q + ['password' => 'newpassword1', 'password_confirmation' => 'newpassword1'])
            ->assertRedirect('/account');
        $this->assertAuthenticatedAs($customer->fresh(), 'customer');

        // Used: the same link no longer works.
        $this->post($this->url('/logout'));
        $this->get($this->url("/welcome/{$customer->id}?expires={$q['expires']}&signature={$q['signature']}"))->assertRedirect('/forgot-password');
    }

    public function test_imported_customers_add_their_date_of_birth_once(): void
    {
        $customer = $this->inOperator($this->operator, fn () => Customer::create([
            'first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'password' => 'password123', 'date_of_birth' => null,
        ]));
        $this->signIn($customer)->put($this->url('/account/details'), ['first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'date_of_birth' => now()->subYears(15)->toDateString()])
            ->assertSessionHasErrors('date_of_birth');
        $this->put($this->url('/account/details'), ['first_name' => 'Jo', 'last_name' => 'Bloggs', 'email' => 'jo@example.com', 'date_of_birth' => '1985-06-01'])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->inOperator($this->operator, fn () => $customer->refresh()->entryBlock()));
    }
}
