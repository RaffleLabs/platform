<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RaffleLabs\Verity\Facades\Verity;

class OrderController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        abort_unless($order->customer_id === $request->user('customer')->id, 404);
        $order->load('lines.competition.verity', 'lines.competition.prizes');
        $owner = $request->user('customer')->ownerRef();

        $lines = $order->lines->map(function ($line) use ($owner) {
            $entries = $line->status === 'entered'
                ? collect(Verity::entriesFor($line->competition->verity_ref, $owner))->where('group', $line->entry_reference)->values()
                : collect();

            return [
                'line' => $line,
                'entries' => $entries,
                'hasInstant' => $line->competition->prizes->contains('kind', 'instant'),
                'unrevealed' => $entries->where('revealed', false)->count(),
            ];
        });

        return view('storefront.order', ['order' => $order, 'lines' => $lines]);
    }

    /** "Reveal all": play the order's instant-win entries. Outcomes come from Verity, then the page animates them. */
    public function reveal(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->customer_id === $request->user('customer')->id, 404);
        $results = [];
        foreach ($order->lines()->with('competition.prizes')->where('status', 'entered')->get() as $line) {
            if (! $line->competition->prizes->contains('kind', 'instant')) {
                continue;
            }
            // Verity plays a batch at a time; keep going until the order's tickets are all revealed.
            do {
                $batch = Verity::playGroup($line->entry_reference);
            } while ($batch['remaining'] > 0 && $batch['played'] > 0);
            foreach ($batch['entries'] as $r) {
                $results[] = ['ticket' => (int) $r['ticket'], 'won' => (bool) $r['won'], 'prize' => $r['won'] ? ['name' => $r['prize']['name'], 'value_pence' => $r['prize']['value_pence']] : null];
            }
        }

        return response()->json(['results' => $results]);
    }
}
