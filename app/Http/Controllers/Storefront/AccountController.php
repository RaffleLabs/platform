<?php

namespace App\Http\Controllers\Storefront;

use App\Customers\CashWallet;
use App\Growth\MarketingSync;
use App\Growth\Membership;
use App\Http\Controllers\Controller;
use App\Models\Tenant\CashTransaction;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\OrderLine;
use App\Models\Tenant\Winner;
use App\Models\Tenant\Withdrawal;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Support\LocalTime;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            'cashOn' => (bool) app(CurrentOperator::class)->get()?->cash_wallet || $customer->cash_pence > 0,
            'cashTransactions' => CashTransaction::where('customer_id', $customer->id)->latest('id')->take(20)->get(),
            'withdrawals' => Withdrawal::where('customer_id', $customer->id)->where('status', 'requested')->get(),
        ]);
    }

    public function withdraw(Request $request, CashWallet $cash): RedirectResponse
    {
        $customer = $this->customer($request);
        $data = $request->validate([
            'amount' => ['required', new Pounds(10_000_000)],
            'account_name' => ['required', 'string', 'max:60'],
            'sort_code' => ['required', 'regex:/^\d{2}-?\d{2}-?\d{2}$/'],
            'account_number' => ['required', 'regex:/^\d{8}$/'],
        ], ['sort_code.regex' => 'Enter a 6-digit sort code, like 12-34-56.', 'account_number.regex' => 'Enter your 8-digit account number.']);
        if ($block = $customer->entryBlock()) {
            throw ValidationException::withMessages(['amount' => $block]);
        }
        $cash->requestWithdrawal($customer, (int) Money::parse($data['amount']), [
            'name' => $data['account_name'], 'sort_code' => preg_replace('/\D/', '', $data['sort_code']), 'account_number' => $data['account_number'],
        ]);

        return back()->with('status', 'Withdrawal requested. We’ll pay it to your bank and email you when it’s on its way.');
    }

    public function cashToCredit(Request $request, CashWallet $cash): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', new Pounds(10_000_000)]]);
        $cash->toSiteCredit($this->customer($request), (int) Money::parse($data['amount']));

        return back()->with('status', 'Moved to your site credit.');
    }

    public function details(Request $request): View
    {
        return view('storefront.account.details', ['customer' => $this->customer($request)]);
    }

    public function updateDetails(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]); // sign-in looks emails up in lower case
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('customers', 'email')->ignore($customer->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'marketing_opt_in' => ['boolean'],
            // Only asked for once, from customers moved across from another platform without one on file.
            'date_of_birth' => [$customer->date_of_birth === null ? 'required' : 'prohibited', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString(), 'after:1900-01-01'],
        ], ['date_of_birth.before_or_equal' => 'You need to be 18 or over to enter.']);
        if ($customer->date_of_birth !== null) {
            unset($data['date_of_birth']);
        }
        // Changing the email (and so where password resets go) needs the current password, so a moment's access
        // to someone's unlocked phone isn't enough to take over their account.
        if (strcasecmp($data['email'], $customer->email) !== 0 && ! Hash::check((string) $request->input('current_password'), $customer->password)) {
            throw ValidationException::withMessages(['current_password' => 'Enter your current password to change your email.']);
        }
        $customer->update($data + ['marketing_opt_in' => $request->boolean('marketing_opt_in')]);
        app(MarketingSync::class)->queue($customer);

        return back()->with('status', 'Details saved.');
    }

    /** Responsible play: a monthly spending limit (lowering is instant, raising waits 24 hours) and breaks. */
    public function limits(Request $request): View
    {
        $customer = $this->applyPendingLimit($this->customer($request));

        return view('storefront.account.limits', [
            'customer' => $customer,
            'spent' => $customer->spentThisMonth(),
            'referralUrl' => $this->operatorRewardsReferrals() ? url('/register?ref='.$customer->referral_code) : null,
        ]);
    }

    public function updateLimit(Request $request): RedirectResponse
    {
        $customer = $this->applyPendingLimit($this->customer($request));
        $data = $request->validate(['limit' => ['nullable', new Pounds(100_000_00)]]);
        $new = Money::parse($data['limit'] ?? null);
        $current = $customer->monthly_limit_pence;

        // Tighter takes effect now; looser (or removing it) only after a 24-hour cooling-off period.
        if ($new !== null && ($current === null || $new <= $current)) {
            $customer->forceFill(['monthly_limit_pence' => $new, 'pending_limit_pence' => null, 'limit_change_after' => null])->save();

            return back()->with('status', 'Your monthly limit is now '.Money::format($new).'.');
        }
        $customer->forceFill(['pending_limit_pence' => $new, 'limit_change_after' => now()->addDay()])->save();

        return back()->with('status', 'Your new limit starts in 24 hours, on '.LocalTime::human(now()->addDay()).'.');
    }

    public function takeABreak(Request $request): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', Rule::in(['1d', '7d', '30d', '6m'])]]);
        $until = match ($data['period']) {
            '1d' => now()->addDay(), '7d' => now()->addDays(7), '30d' => now()->addDays(30), '6m' => now()->addMonths(6),
        };
        $customer = $this->customer($request);
        // A break can be made longer but never shorter.
        if (! $customer->isTakingABreak() || $until->gt($customer->excluded_until)) {
            $customer->forceFill(['excluded_until' => $until])->save();
            $customer->notes()->create(['kind' => 'break', 'body' => 'Started a break until '.LocalTime::human($until).'.']);
            app(MarketingSync::class)->queue($customer); // off the operator's marketing list during the break
            app(Membership::class)->endNow($customer, 'paused because you’re taking a break');
        }

        return back()->with('status', 'You’re taking a break until '.LocalTime::human($customer->excluded_until).'. You won’t be able to enter until then.');
    }

    /**
     * Close the account for good (Voluntary Code 1.5). They can still sign in to see their tickets, orders and
     * any credit, but can't enter again or be sent marketing. Reopening is done by the operator, not the customer.
     */
    public function close(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:CLOSE']], ['confirm.in' => 'Type CLOSE to confirm.', 'confirm.required' => 'Type CLOSE to confirm.']);
        $customer = $this->customer($request);
        if (! $customer->isClosed()) {
            $customer->forceFill(['closed_at' => now(), 'marketing_opt_in' => false])->save();
            $customer->notes()->create(['kind' => 'closed', 'body' => 'Closed their account.']);
            app(MarketingSync::class)->queue($customer);
            app(Membership::class)->endNow($customer, 'cancelled because you closed your account');
        }

        return back()->with('status', 'Your account is closed. You can still sign in to see your tickets and orders.');
    }

    private function applyPendingLimit(Customer $customer): Customer
    {
        if ($customer->limit_change_after !== null && $customer->limit_change_after->isPast()) {
            $customer->forceFill(['monthly_limit_pence' => $customer->pending_limit_pence, 'pending_limit_pence' => null, 'limit_change_after' => null])->save();
        }

        return $customer;
    }

    private function operatorRewardsReferrals(): bool
    {
        return (int) (app(CurrentOperator::class)->get()?->referral_reward_pence ?? 0) > 0;
    }

    private function customer(Request $request): Customer
    {
        return $request->user('customer');
    }
}
