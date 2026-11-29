<?php

namespace App\Customers;

use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Customer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Site credit: every change goes through here so the balance and the ledger always agree. */
class Wallet
{
    public function credit(Customer $customer, int $pence, string $reason, ?string $reference = null, ?string $note = null): CreditTransaction
    {
        if ($pence <= 0) {
            throw new InvalidArgumentException('Credit must be positive.');
        }

        return $this->move($customer, $pence, $reason, $reference, $note);
    }

    /** @throws InsufficientCredit */
    public function debit(Customer $customer, int $pence, string $reason, ?string $reference = null, ?string $note = null): CreditTransaction
    {
        if ($pence <= 0) {
            throw new InvalidArgumentException('A debit must be positive.');
        }

        return $this->move($customer, -$pence, $reason, $reference, $note);
    }

    private function move(Customer $customer, int $pence, string $reason, ?string $reference, ?string $note): CreditTransaction
    {
        return DB::transaction(function () use ($customer, $pence, $reason, $reference, $note) {
            $locked = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $balance = $locked->credit_pence + $pence;
            if ($balance < 0) {
                throw new InsufficientCredit('Not enough site credit.');
            }
            $locked->forceFill(['credit_pence' => $balance])->save();
            $customer->setRawAttributes($locked->getAttributes(), true);

            return CreditTransaction::create([
                'customer_id' => $customer->id,
                'amount_pence' => $pence,
                'reason' => $reason,
                'reference' => $reference,
                'note' => $note,
                'balance_after_pence' => $balance,
            ]);
        });
    }
}
