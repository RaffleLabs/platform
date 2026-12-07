<?php

namespace App\Storefront;

use App\Models\Operator;
use App\Models\Tenant\Customer;
use Illuminate\Support\Facades\DB;

/**
 * The automatic customer emails an operator can switch on or off (operators.emails), and a record of what each
 * customer has been sent (customer_emails) so nobody gets the same email twice.
 *
 * welcome and draw_results are about the customer's own account and entries, so they go to everyone.
 * closing_soon and basket_reminder are marketing: only to customers who opted in and aren't on a break,
 * closed or restricted (Customer::canBeMarketedTo, prize draw code 1.5).
 */
class Emails
{
    public const KINDS = [
        'welcome' => ['Welcome', 'When someone creates an account: how your site works, free entry and their account.', true],
        'draw_results' => ['Draw results', 'After each draw, to everyone who entered: the winning ticket, and whether they won.', true],
        'closing_soon' => ['Closing soon', 'Once a day at most, to customers who opted in to marketing: competitions closing in the next 3 hours.', false],
        'basket_reminder' => ['Basket reminder', 'An hour after someone leaves tickets in their basket, to customers who opted in to marketing.', false],
    ];

    public static function on(Operator $operator, string $kind): bool
    {
        return (bool) (($operator->emails ?? [])[$kind] ?? self::KINDS[$kind][2]);
    }

    /** @return array<string, bool> */
    public static function settings(Operator $operator): array
    {
        return collect(self::KINDS)->mapWithKeys(fn ($v, $kind) => [$kind => self::on($operator, $kind)])->all();
    }

    /** Records the email as sent; false if it was already sent (so the caller doesn't send it again). */
    public static function claim(Customer $customer, string $kind, string $key = ''): bool
    {
        return DB::table('customer_emails')->insertOrIgnore([
            'customer_id' => $customer->id, 'kind' => $kind, 'key' => mb_substr($key, 0, 64), 'sent_at' => now(),
        ]) === 1;
    }
}
