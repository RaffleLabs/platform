<?php

namespace App\Customers;

use App\Models\Tenant\Customer;
use App\Tenancy\CurrentOperator;

/**
 * The "set your password" link emailed to customers moved across from another platform. Signed with the app key
 * and the customer's current password hash, so it stops working once a password is set, and after 14 days.
 */
class WelcomeLink
{
    public const DAYS = 14;

    public function __construct(private CurrentOperator $current) {}

    public function make(Customer $customer): string
    {
        $expires = now()->addDays(self::DAYS)->getTimestamp();

        return rtrim((string) $this->current->get()?->url(), '/').'/welcome/'.$customer->id.'?'.http_build_query([
            'expires' => $expires, 'signature' => $this->signature($customer, $expires),
        ]);
    }

    public function valid(Customer $customer, int $expires, string $signature): bool
    {
        return $expires >= now()->getTimestamp() && hash_equals($this->signature($customer, $expires), $signature);
    }

    private function signature(Customer $customer, int $expires): string
    {
        $operator = $this->current->get()?->id;

        return hash_hmac('sha256', "welcome|{$operator}|{$customer->id}|{$customer->email}|{$customer->password}|{$expires}", (string) config('app.key'));
    }
}
