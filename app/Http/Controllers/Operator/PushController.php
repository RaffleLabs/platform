<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\PushSubscription;
use App\Storefront\Push;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Promotions → Notifications: send a push notification to everyone who switched them on (at most every 3 hours). */
class PushController extends Controller
{
    public const GAP_HOURS = 3;

    public function index(Operator $operator): Response
    {
        return Inertia::render('operator/notifications', [
            'configured' => Push::configured(),
            'subscribers' => PushSubscription::count(),
            'lastSent' => Cache::get("push-sent:{$operator->id}"),
            'siteUrl' => rtrim($operator->url(), '/'),
        ]);
    }

    public function send(Request $request, Operator $operator, Push $push): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:160'],
            'path' => ['nullable', 'string', 'max:200', 'regex:#^/[^\s]*$#'],
        ], ['path.regex' => 'Use a page on your site, starting with /, e.g. /competitions/win-a-car.']);
        $key = "push-sent:{$operator->id}";
        if (($last = Cache::get($key)) && now()->subHours(self::GAP_HOURS)->lt($last)) {
            throw ValidationException::withMessages(['title' => 'You can send one notification every '.self::GAP_HOURS.' hours, so people keep them switched on.']);
        }
        $sent = $push->toEveryone($data['title'], $data['body'], $operator->url($data['path'] ?? '/'));
        Cache::put($key, now()->toIso8601String(), now()->addDay());

        return back()->with('success', "Sent to {$sent} ".($sent === 1 ? 'device' : 'devices').'.');
    }
}
