<?php

namespace App\Customers;

use App\Models\Tenant\CashTransaction;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The cash wallet (operators.cash_wallet on): cash instant wins are paid into it, and the customer can withdraw
 * it to their bank or move it to site credit. Kept separate from site credit, which can only be spent on entries.
 *
 * Withdrawals: the customer asks (the amount leaves their balance at once, so it can't be spent twice), the
 * operator pays it from their own bank and marks it paid, or rejects it and the money goes back. Bank details
 * are kept encrypted and deleted once the withdrawal is handled.
 */
class CashWallet
{
    public const MIN_WITHDRAWAL_PENCE = 500;

    public function __construct(private Wallet $credit) {}

    public function credit(Customer $customer, int $pence, string $reason, ?string $reference = null, ?string $note = null): CashTransaction
    {
        if ($pence <= 0) {
            throw new InvalidArgumentException('Cash must be positive.');
        }

        return $this->move($customer, $pence, $reason, $reference, $note);
    }

    /** @param array{name:string, sort_code:string, account_number:string} $bank */
    public function requestWithdrawal(Customer $customer, int $pence, array $bank): Withdrawal
    {
        if ($pence < self::MIN_WITHDRAWAL_PENCE) {
            throw ValidationException::withMessages(['amount' => 'The smallest withdrawal is £'.number_format(self::MIN_WITHDRAWAL_PENCE / 100, 2).'.']);
        }

        return DB::transaction(function () use ($customer, $pence, $bank) {
            $withdrawal = Withdrawal::create(['customer_id' => $customer->id, 'amount_pence' => $pence, 'payout_details' => $bank]);
            $this->move($customer, -$pence, 'withdrawal', 'withdrawal:'.$withdrawal->id, 'Withdrawal to your bank');

            return $withdrawal;
        });
    }

    public function markPaid(Withdrawal $withdrawal, int $userId, ?string $note): void
    {
        DB::transaction(function () use ($withdrawal, $userId, $note) {
            $locked = $this->lockRequested($withdrawal);
            $locked->forceFill(['status' => 'paid', 'handled_by' => $userId, 'handled_at' => now(), 'note' => $note, 'payout_details' => null])->save();
            $withdrawal->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function reject(Withdrawal $withdrawal, int $userId, string $note): void
    {
        DB::transaction(function () use ($withdrawal, $userId, $note) {
            $locked = $this->lockRequested($withdrawal);
            $locked->forceFill(['status' => 'rejected', 'handled_by' => $userId, 'handled_at' => now(), 'note' => $note, 'payout_details' => null])->save();
            $withdrawal->setRawAttributes($locked->getAttributes(), true);
            $this->move($locked->customer, $locked->amount_pence, 'withdrawal_returned', 'withdrawal:'.$locked->id, $note);
        });
    }

    /** The withdrawal, locked, if it is still waiting: two people pressing at once can't both pay or both return it. */
    private function lockRequested(Withdrawal $withdrawal): Withdrawal
    {
        $locked = Withdrawal::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
        abort_unless($locked->status === 'requested', 409, 'This withdrawal has already been handled.');

        return $locked;
    }

    /** Move cash into site credit (one way: site credit can't become cash). */
    public function toSiteCredit(Customer $customer, int $pence): void
    {
        if ($pence <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount.']);
        }
        DB::transaction(function () use ($customer, $pence) {
            $this->move($customer, -$pence, 'to_credit', null, 'Moved to site credit');
            $this->credit->credit($customer, $pence, 'adjustment', null, 'Moved from your cash balance');
        });
    }

    private function move(Customer $customer, int $pence, string $reason, ?string $reference, ?string $note): CashTransaction
    {
        return DB::transaction(function () use ($customer, $pence, $reason, $reference, $note) {
            $locked = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $balance = $locked->cash_pence + $pence;
            if ($balance < 0) {
                throw ValidationException::withMessages(['amount' => 'That’s more than your cash balance.']);
            }
            $locked->forceFill(['cash_pence' => $balance])->save();
            $customer->setRawAttributes($locked->getAttributes(), true);

            return CashTransaction::create([
                'customer_id' => $customer->id, 'amount_pence' => $pence, 'reason' => $reason,
                'reference' => $reference, 'note' => $note, 'balance_after_pence' => $balance,
            ]);
        });
    }
}
