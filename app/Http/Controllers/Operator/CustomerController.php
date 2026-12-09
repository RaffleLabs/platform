<?php

namespace App\Http\Controllers\Operator;

use App\Customers\HarmSignals;
use App\Customers\InsufficientCredit;
use App\Customers\Wallet;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerNote;
use App\Models\Tenant\Order;
use App\Models\User;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Support\Csv;
use App\Support\LocalTime;
use App\Tenancy\OperatorDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request, Operator $operator, HarmSignals $signals): Response
    {
        $q = trim($request->string('q')->toString());
        $customers = Customer::query()
            ->withCount(['orders as orders_count' => fn ($o) => $o->where('status', 'fulfilled')])
            ->withSum(['orders as spent_pence' => fn ($o) => $o->where('status', 'fulfilled')], 'total_pence')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('email', 'like', "%{$q}%")
                ->orWhere('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn (Customer $c) => [
                'id' => $c->id, 'name' => $c->name(), 'email' => $c->email, 'credit_pence' => $c->credit_pence,
                'orders_count' => (int) $c->orders_count, 'spent_pence' => (int) $c->spent_pence,
                'marketing_opt_in' => $c->marketing_opt_in, 'created_at' => LocalTime::iso($c->created_at),
                'signals' => count($signals->for($c)), 'blocked' => $c->entryBlock() !== null,
            ]);

        return Inertia::render('operator/customers/index', ['customers' => $customers, 'filters' => ['q' => $q]]);
    }

    public function show(Operator $operator, Customer $customer, HarmSignals $signals): Response
    {
        return Inertia::render('operator/customers/show', [
            'wellbeing' => [
                'signals' => $signals->for($customer),
                'status' => match (true) {
                    $customer->isClosed() => 'closed', $customer->isRestricted() => 'restricted',
                    $customer->isTakingABreak() => 'break', default => 'ok',
                },
                'break_until' => LocalTime::iso($customer->excluded_until),
                'closed_at' => LocalTime::iso($customer->closed_at),
                'restricted_at' => LocalTime::iso($customer->restricted_at),
                'restriction_reason' => $customer->restriction_reason,
                'monthly_limit_pence' => $customer->monthly_limit_pence,
                'spent_this_month_pence' => $customer->spentThisMonth(),
                'notes' => $customer->notes()->take(50)->get()->map(fn (CustomerNote $n) => [
                    'id' => $n->id, 'kind' => $n->kind, 'body' => $n->body, 'created_at' => LocalTime::iso($n->created_at),
                    'by' => $n->user_id ? (User::find($n->user_id)?->name ?? 'A team member') : null,
                ]),
            ],
            'customer' => [
                'id' => $customer->id, 'name' => $customer->name(), 'email' => $customer->email, 'phone' => $customer->phone,
                'date_of_birth' => $customer->date_of_birth?->format('j M Y'), 'credit_pence' => $customer->credit_pence,
                'marketing_opt_in' => $customer->marketing_opt_in, 'created_at' => LocalTime::iso($customer->created_at),
                'last_login_at' => LocalTime::iso($customer->last_login_at), 'owner_ref' => $customer->ownerRef(),
            ],
            'orders' => $customer->orders()->withCount('lines')->take(50)->get()->map(fn (Order $o) => OrderController::row($o->setRelation('customer', null))),
            'credit' => $customer->creditTransactions()->take(50)->get()->map(fn (CreditTransaction $t) => [
                'id' => $t->id, 'amount_pence' => $t->amount_pence, 'reason' => $t->reason, 'note' => $t->note,
                'balance_after_pence' => $t->balance_after_pence, 'created_at' => LocalTime::iso($t->created_at),
            ]),
        ]);
    }

    /** Give or take site credit, with a note (shown to the customer in their credit history). */
    public function adjustCredit(Request $request, Operator $operator, Customer $customer, Wallet $wallet): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['add', 'remove'])],
            'amount' => ['required', new Pounds(100_000_00)],
            'note' => ['required', 'string', 'max:120'],
        ]);
        $pence = Money::parse($data['amount']);
        if (! $pence) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        try {
            $data['direction'] === 'add'
                ? $wallet->credit($customer, $pence, 'adjustment', 'admin:'.$request->user()->id, $data['note'])
                : $wallet->debit($customer, $pence, 'adjustment', 'admin:'.$request->user()->id, $data['note']);
        } catch (InsufficientCredit) {
            throw ValidationException::withMessages(['amount' => 'They don’t have that much credit.']);
        }

        return back()->with('success', 'Credit updated.');
    }

    /**
     * Pause a customer's entries after signs of harm (Voluntary Code 1.7). They can still sign in and see
     * their tickets and credit; the reason is kept privately with a note.
     */
    public function restrict(Request $request, Operator $operator, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], ['reason.min' => 'Say briefly why (at least 10 characters).']);
        $customer->forceFill(['restricted_at' => now(), 'restriction_reason' => $data['reason']])->save();
        $customer->notes()->create(['kind' => 'restricted', 'user_id' => $request->user()->id, 'body' => 'Entries paused: '.$data['reason']]);

        return back()->with('success', 'Entries paused for '.$customer->name().'.');
    }

    public function lift(Request $request, Operator $operator, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], ['reason.min' => 'Say briefly why (at least 10 characters).']);
        $customer->forceFill(['restricted_at' => null, 'restriction_reason' => null])->save();
        $customer->notes()->create(['kind' => 'lifted', 'user_id' => $request->user()->id, 'body' => 'Entries allowed again: '.$data['reason']]);

        return back()->with('success', 'Entries allowed again.');
    }

    /** A private record of a wellbeing check or conversation (Voluntary Code 1.6 and 1.7). */
    public function note(Request $request, Operator $operator, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $customer->notes()->create(['kind' => 'note', 'user_id' => $request->user()->id, 'body' => $data['body']]);

        return back()->with('success', 'Note saved.');
    }

    /** Customers who opted in to marketing, as CSV, for the operator's email tool. */
    public function exportMarketing(Operator $operator): StreamedResponse
    {
        // The body is streamed after the request has finished, so switch back into the operator's database.
        return response()->streamDownload(fn () => app(OperatorDatabase::class)->run($operator, function () {
            $out = fopen('php://output', 'w');
            Csv::put($out, ['first_name', 'last_name', 'email', 'joined']);
            // Nobody on a break, with a closed account or with entries restricted (Voluntary Code 1.5).
            Customer::where('marketing_opt_in', true)->orderBy('id')->each(function (Customer $c) use ($out) {
                if (! $c->canBeMarketedTo()) {
                    return;
                }
                Csv::put($out, [$c->first_name, $c->last_name, $c->email, $c->created_at?->toDateString()]);
            });
            fclose($out);
        }), $operator->slug.'-marketing-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
