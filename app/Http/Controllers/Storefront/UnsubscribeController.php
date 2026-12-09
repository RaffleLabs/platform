<?php

namespace App\Http\Controllers\Storefront;

use App\Growth\MarketingSync;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** One-click unsubscribe from marketing emails (closing soon, basket reminders), from the link in each one. */
class UnsubscribeController extends Controller
{
    public static function url(Customer $customer): string
    {
        $operator = app(CurrentOperator::class)->get();

        return rtrim((string) $operator?->url(), '/').'/unsubscribe/'.$customer->id.'?signature='.self::signature($customer);
    }

    public function __invoke(Request $request, Customer $customer): View|Response
    {
        abort_unless(hash_equals(self::signature($customer), (string) $request->query('signature')), 403);
        $customer->forceFill(['marketing_opt_in' => false])->save();
        app(MarketingSync::class)->queue($customer);
        if ($request->isMethod('post')) {
            return response('', 204); // a mail app's one-click unsubscribe: no page to show
        }

        return view('storefront.unsubscribed');
    }

    private static function signature(Customer $customer): string
    {
        $operator = app(CurrentOperator::class)->get()?->id;

        return substr(hash_hmac('sha256', "unsubscribe|{$operator}|{$customer->id}|{$customer->email}", (string) config('app.key')), 0, 40);
    }
}
