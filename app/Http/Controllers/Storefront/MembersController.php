<?php

namespace App\Http\Controllers\Storefront;

use App\Growth\Membership;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Membership as MembershipModel;
use App\Models\Tenant\MembershipPlan;
use App\Payments\PaymentFailed;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The members' club on the operator's site: the plans, joining, and managing a membership. */
class MembersController extends Controller
{
    public function __construct(private CurrentOperator $current, private Membership $membership) {}

    public function index(Request $request): View
    {
        $plans = MembershipPlan::where('is_active', true)->orderBy('sort_order')->orderBy('price_pence')->get();
        abort_if($plans->isEmpty(), 404);
        $customer = $request->user('customer');

        return view('storefront.members', [
            'plans' => $plans,
            'current' => $customer ? MembershipModel::with('plan')->where('customer_id', $customer->id)->whereIn('status', ['active', 'past_due'])->first() : null,
            'supported' => Membership::supported($this->current->get()),
        ]);
    }

    public function join(Request $request, MembershipPlan $plan): RedirectResponse
    {
        try {
            $url = $this->membership->start($this->current->get(), $request->user('customer'), $plan, url('/members/return'));
        } catch (PaymentFailed $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    public function return(Request $request): RedirectResponse
    {
        $m = MembershipModel::where('customer_id', $request->user('customer')->id)->latest('id')->firstOrFail();
        $ok = $this->membership->complete($this->current->get(), $m);
        if (! $ok && $m->refresh()->status === 'pending') {
            // Not settled yet: memberships:renew finishes it within the hour, and the welcome email says so.
            return redirect('/account/membership')->with('status', 'We’re just confirming your payment. You’ll get an email as soon as you’re in.');
        }

        return $ok
            ? redirect('/account/membership')->with('status', 'Welcome to the club! Your first credit is in your account.')
            : redirect('/members')->withErrors(['plan' => 'The payment didn’t go through, so you haven’t been charged. Please try again.']);
    }

    public function testPay(Request $request, MembershipModel $membership): View
    {
        abort_unless($membership->customer_id === $request->user('customer')->id && $membership->gateway === 'test' && $membership->status === 'pending', 404);

        return view('storefront.members-test-pay', ['membership' => $membership->load('plan')]);
    }

    public function completeTestPay(Request $request, MembershipModel $membership): RedirectResponse
    {
        abort_unless($membership->customer_id === $request->user('customer')->id && $membership->gateway === 'test' && $membership->status === 'pending', 404);
        $ok = $this->membership->complete($this->current->get(), $membership, (string) $request->input('outcome'));

        return $ok
            ? redirect('/account/membership')->with('status', 'Welcome to the club! Your first credit is in your account.')
            : redirect('/members')->withErrors(['plan' => 'The payment was declined, so you haven’t joined.']);
    }

    public function account(Request $request): View
    {
        $customer = $request->user('customer');

        return view('storefront.account.membership', [
            'customer' => $customer,
            'membership' => MembershipModel::with('plan', 'payments')->where('customer_id', $customer->id)->latest('id')->first(),
            'hasPlans' => MembershipPlan::where('is_active', true)->exists(),
        ]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $m = MembershipModel::where('customer_id', $request->user('customer')->id)->whereIn('status', ['active', 'past_due'])->firstOrFail();
        $this->membership->cancel($m);

        return back()->with('status', 'Cancelled. You’ll keep your membership until '.$m->current_period_ends_at->timezone('Europe/London')->format('j F').' and won’t be charged again.');
    }

    public function resume(Request $request): RedirectResponse
    {
        $m = MembershipModel::where('customer_id', $request->user('customer')->id)->whereIn('status', ['active', 'past_due'])->firstOrFail();
        $this->membership->resume($m);

        return back()->with('status', 'Your membership will carry on.');
    }
}
