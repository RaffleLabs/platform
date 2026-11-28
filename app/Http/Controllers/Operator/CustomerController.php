<?php

namespace App\Http\Controllers\Operator;

use App\Customers\InsufficientCredit;
use App\Customers\Wallet;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Pricing\Money;
use App\Rules\Pounds;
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
    public function index(Request $request, Operator $operator): Response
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
            ]);

        return Inertia::render('operator/customers/index', ['customers' => $customers, 'filters' => ['q' => $q]]);
    }

    public function show(Operator $operator, Customer $customer): Response
    {
        return Inertia::render('operator/customers/show', [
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

    /** Customers who opted in to marketing, as CSV, for the operator's email tool. */
    public function exportMarketing(Operator $operator): StreamedResponse
    {
        // The body is streamed after the request has finished, so switch back into the operator's database.
        return response()->streamDownload(fn () => app(OperatorDatabase::class)->run($operator, function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['first_name', 'last_name', 'email', 'joined']);
            Customer::where('marketing_opt_in', true)->orderBy('id')->each(function (Customer $c) use ($out) {
                fputcsv($out, [$c->first_name, $c->last_name, $c->email, $c->created_at?->toDateString()]);
            });
            fclose($out);
        }), $operator->slug.'-marketing-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
