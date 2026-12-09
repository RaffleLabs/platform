<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Pricing\Money;
use App\Storefront\Games;
use App\Storefront\Theme;
use App\Storefront\Upsells;
use App\Tenancy\CurrentOperator;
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

        $theme = Theme::for(app(CurrentOperator::class)->get());
        $lines = $order->lines->map(function ($line) use ($owner, $order, $theme) {
            $entries = $line->status === 'entered'
                ? collect(Verity::entriesFor($line->competition->verity_ref, $owner))->where('group', $line->entry_reference)->values()
                : collect();
            // A cancelled competition's tickets are being refunded: nothing left to play.
            $hasInstant = $line->competition->prizes->contains('kind', 'instant') && $line->competition->cancelled_at === null;
            $unrevealed = $entries->where('revealed', false);

            return [
                'line' => $line,
                'entries' => $entries,
                'hasInstant' => $hasInstant,
                'unrevealed' => $unrevealed->count(),
                'game' => $hasInstant && $unrevealed->isNotEmpty() ? $this->game($line, $theme, $order, $unrevealed->pluck('entry')->all()) : null,
            ];
        });

        $upsells = $order->isComplete()
            ? app(Upsells::class)->offer(app(CurrentOperator::class)->get(), 'order', $order->lines->pluck('competition_id')->all())
            : collect();

        return view('storefront.order', ['order' => $order, 'lines' => $lines, 'upsells' => $upsells]);
    }

    /**
     * What the game on the order page needs (resources/js/storefront-games.tsx), or null for the simple tiles reveal.
     * The competition's own game wins over the site's default. Ticket ids are Verity entry ids ("e123").
     *
     * @param  list<int>  $entryIds
     */
    private function game(OrderLine $line, Theme $theme, Order $order, array $entryIds): ?array
    {
        $c = $line->competition;
        $game = $c->instant_game ?: $theme->get('reveal_style');
        if (! Games::isGame($game)) {
            return null;
        }
        $skin = $c->instant_game ? $c->instant_game_skin : $theme->get('game_skin');
        $tiers = $c->prizes->where('kind', CompetitionPrize::INSTANT)->whereNotNull('verity_key')->sortByDesc('value_pence')->values()
            ->map(fn (CompetitionPrize $p, int $i) => array_filter([
                'id' => $p->verity_key, 'name' => $p->name, 'rank' => $i + 1,
                'valueLabel' => $p->value_pence ? Money::format((int) $p->value_pence) : null,
                'valuePence' => in_array($p->prize_type, ['cash', 'credit'], true) ? (int) $p->value_pence : null,
            ], fn ($v) => $v !== null))->all();

        return [
            'game' => $game, 'skin' => Games::skin($game, $skin), 'brandColor' => $theme->get('brand'),
            'colorMode' => self::isDark((string) $theme->get('background')) ? 'dark' : 'light',
            'tiers' => $tiers, 'ticketIds' => array_map(fn ($id) => 'e'.$id, $entryIds),
            'playUrl' => url('/orders/'.$order->reference.'/play/'.$line->id), 'sound' => true,
        ];
    }

    private static function isDark(string $hex): bool
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        [$r, $g, $b] = array_map('hexdec', str_split(str_pad($hex, 6, '0'), 2));

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) < 128;
    }

    /**
     * The game's engine adapter: plays one order line's instant-win entries through Verity and returns each
     * requested ticket's result. Safe to repeat: Verity only reveals an entry once and then reports it as played.
     */
    public function play(Request $request, Order $order, int $line): JsonResponse
    {
        abort_unless($order->customer_id === $request->user('customer')->id, 404);
        $orderLine = $order->lines()->with('competition.prizes')->where('status', 'entered')->findOrFail($line);
        abort_unless($orderLine->competition->prizes->contains('kind', 'instant'), 404);
        // Being cancelled and refunded: a played entry could no longer be withdrawn.
        abort_if($orderLine->competition->cancelled_at !== null, 409, 'This competition has been cancelled and refunded.');
        $wanted = collect((array) $request->input('ticketIds', []))->filter(fn ($id) => is_string($id) && preg_match('/^e\d+$/', $id))->flip();

        do {
            $batch = Verity::playGroup($orderLine->entry_reference);
        } while ($batch['remaining'] > 0 && $batch['played'] > 0);

        $results = collect($batch['entries'])->filter(fn ($e) => $wanted->has('e'.$e['entry']))->map(fn ($e) => [
            'ticketId' => 'e'.$e['entry'],
            'ticketNumber' => (int) $e['ticket'],
            'outcome' => $e['won'] && $e['prize'] ? ['kind' => 'win', 'prizeTierId' => $e['prize']['key']] : ['kind' => 'lose'],
        ])->values();

        return response()->json(['results' => $results]);
    }

    /** "Reveal all": play the order's instant-win entries. Outcomes come from Verity, then the page animates them. */
    public function reveal(Request $request, Order $order): JsonResponse
    {
        abort_unless($order->customer_id === $request->user('customer')->id, 404);
        $results = [];
        foreach ($order->lines()->with('competition.prizes')->where('status', 'entered')->get() as $line) {
            if (! $line->competition->prizes->contains('kind', 'instant') || $line->competition->cancelled_at !== null) {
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
