<?php

namespace App\Http\Controllers\Operator;

use App\Customers\CashWallet;
use App\Http\Controllers\Controller;
use App\Mail\WithdrawalHandled;
use App\Models\Operator;
use App\Models\Tenant\Withdrawal;
use App\Storefront\Mailer;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Customers' cash withdrawals: pay them from your bank, then mark them paid (or reject, returning the money). */
class WithdrawalController extends Controller
{
    public function index(Operator $operator): Response
    {
        $rows = Withdrawal::with('customer:id,first_name,last_name,email,cash_pence')
            ->orderByRaw("CASE WHEN status = 'requested' THEN 0 ELSE 1 END")->latest('id')->take(200)->get();

        return Inertia::render('operator/withdrawals', [
            'enabled' => (bool) $operator->cash_wallet,
            'withdrawals' => $rows->map(fn (Withdrawal $w) => [
                'id' => $w->id, 'amount_pence' => $w->amount_pence, 'status' => $w->status, 'note' => $w->note,
                'created_at' => LocalTime::iso($w->created_at), 'handled_at' => LocalTime::iso($w->handled_at),
                'customer' => $w->customer ? ['id' => $w->customer->id, 'name' => $w->customer->name(), 'email' => $w->customer->email] : null,
                'bank' => $w->status === 'requested' ? $w->payout_details : null,
            ]),
        ]);
    }

    public function settings(Request $request, Operator $operator): RedirectResponse
    {
        $operator->forceFill(['cash_wallet' => $request->boolean('enabled')])->save();

        return back()->with('success', $operator->cash_wallet
            ? 'Cash wallet on: cash instant wins are paid into customers’ cash balances.'
            : 'Cash wallet off: cash instant wins are yours to pay out, as before. Existing balances can still be withdrawn.');
    }

    public function paid(Request $request, Operator $operator, Withdrawal $withdrawal, CashWallet $cash, Mailer $mailer): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:190']]);
        $cash->markPaid($withdrawal, $request->user()->id, $data['note'] ?? null);
        $mailer->send($withdrawal->customer->email, new WithdrawalHandled($withdrawal->fresh('customer')));

        return back()->with('success', 'Marked as paid. We’ve emailed the customer.');
    }

    public function reject(Request $request, Operator $operator, Withdrawal $withdrawal, CashWallet $cash, Mailer $mailer): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:190']]);
        $cash->reject($withdrawal, $request->user()->id, $data['note']);
        $mailer->send($withdrawal->customer->email, new WithdrawalHandled($withdrawal->fresh('customer')));

        return back()->with('success', 'Rejected. The money is back in their cash balance and we’ve emailed them.');
    }
}
