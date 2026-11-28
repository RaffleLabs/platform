<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\OrderLine;
use App\Models\Tenant\Winner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RaffleLabs\Verity\Facades\Verity;

class AccountController extends Controller
{
    /** My tickets: every competition entered, with its ticket numbers and instant-win results. */
    public function tickets(Request $request): View
    {
        $customer = $this->customer($request);
        $competitionIds = OrderLine::whereHas('order', fn ($q) => $q->where('customer_id', $customer->id))
            ->where('status', 'entered')->distinct()->pluck('competition_id');
        $competitions = Competition::with('verity')->whereIn('id', $competitionIds)->get()
            ->sortByDesc(fn (Competition $c) => $c->closes_at)->values();

        return view('storefront.account.tickets', [
            'customer' => $customer,
            'entries' => $competitions->map(fn (Competition $c) => [
                'competition' => $c,
                'tickets' => collect(Verity::entriesFor($c->verity_ref, $customer->ownerRef())),
            ]),
            'wins' => Winner::with('competition:id,title,slug')->where('customer_id', $customer->id)->latest('won_at')->get(),
        ]);
    }

    public function orders(Request $request): View
    {
        return view('storefront.account.orders', [
            'orders' => $this->customer($request)->orders()->with('lines.competition:id,title')->paginate(20),
        ]);
    }

    public function wallet(Request $request): View
    {
        $customer = $this->customer($request);

        return view('storefront.account.wallet', [
            'customer' => $customer,
            'transactions' => $customer->creditTransactions()->paginate(30),
        ]);
    }

    public function details(Request $request): View
    {
        return view('storefront.account.details', ['customer' => $this->customer($request)]);
    }

    public function updateDetails(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('customers', 'email')->ignore($customer->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'marketing_opt_in' => ['boolean'],
        ]);
        $customer->update($data + ['marketing_opt_in' => $request->boolean('marketing_opt_in')]);

        return back()->with('status', 'Details saved.');
    }

    private function customer(Request $request): Customer
    {
        return $request->user('customer');
    }
}
