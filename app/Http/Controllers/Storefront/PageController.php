<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Category;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\Winner;
use App\Storefront\InfoPages;
use App\Storefront\Listing;
use App\Storefront\StorefrontStats;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use RaffleLabs\Verity\Facades\Verity;

class PageController extends Controller
{
    public function home(): View
    {
        $open = $this->open();
        $won = Winner::where('claim_status', '!=', 'forfeited');
        $listed = Competition::with('verity', 'prizes')->listed()->get();
        $lastDraw = $listed->filter(fn (Competition $c) => $c->status() === 'drawn' && $c->verity?->drawn_at)
            ->sortByDesc(fn (Competition $c) => $c->verity->drawn_at)->first();

        return view('storefront.home', [
            'all' => $open,
            'slides' => fn (string $source, int $limit) => $this->slides($open, $source, $limit),
            'recentWinners' => Winner::with('competition:id,title,slug,image_path,verity_ref', 'customer:id,first_name,last_name')
                ->where('claim_status', '!=', 'forfeited')->latest('won_at')->take(12)->get(),
            'stats' => [
                'paid' => (int) (clone $won)->sum('prize_value_pence'),
                'winners' => (clone $won)->count(),
                'instant_today' => app(StorefrontStats::class)->instantWinsToday(),
                'draws' => $listed->filter(fn (Competition $c) => $c->status() === 'drawn')->count(),
                'live' => $open->count(),
            ],
            'tiles' => $this->tiles($open),
            'categories' => Category::orderBy('sort_order')->get(),
            'lastDraw' => $lastDraw,
            'lastDrawWinner' => $lastDraw ? Winner::where('competition_id', $lastDraw->id)->where('kind', 'end')->orderBy('position')->first() : null,
            'nextLive' => $open->filter(fn (Listing $l) => $l->competition->draw_mode === 'live')->sortBy(fn (Listing $l) => $l->closesIso())->first(),
        ]);
    }

    /** @return Collection<int, Listing> */
    private function slides(Collection $open, string $source, int $limit): Collection
    {
        $sorted = match ($source) {
            'ending' => $open->sortBy(fn (Listing $l) => $l->closesIso()),
            'newest' => $open->sortByDesc(fn (Listing $l) => $l->competition->published_at),
            default => $open->filter(fn (Listing $l) => $l->competition->is_featured)->whenEmpty(fn () => $open),
        };

        return $sorted->take($limit)->values();
    }

    /**
     * Quick filter tiles over the competitions grid, with counts (the reference design's "All comps / Ending soon /
     * Penny plays / End draws only / Instant wins").
     *
     * @return list<array<string, mixed>>
     */
    private function tiles(Collection $open): array
    {
        $soon = $open->filter(fn (Listing $l) => Listing::isEndingSoon($l));
        $instant = $open->filter(fn (Listing $l) => $l->instantWinCount() > 0);
        $penny = $open->filter(fn (Listing $l) => $l->unitPence() > 0 && $l->unitPence() <= 25);
        $endOnly = $open->filter(fn (Listing $l) => $l->instantWinCount() === 0);
        $next = $soon->sortBy(fn (Listing $l) => $l->closesIso())->first() ?? $open->sortBy(fn (Listing $l) => $l->closesIso())->first();

        return array_values(array_filter([
            ['key' => 'all', 'label' => 'All comps', 'icon' => 'star', 'count' => $open->count(), 'note' => 'live now', 'images' => $this->thumbs($open)],
            ['key' => 'ending', 'label' => 'Ending soon', 'icon' => 'clock', 'count' => $soon->count(), 'countdown' => $next?->closesIso(), 'images' => $this->thumbs($soon)],
            ['key' => 'penny', 'label' => 'Penny plays', 'icon' => 'coins', 'count' => $penny->count(), 'note' => 'from '.($penny->min(fn (Listing $l) => $l->unitPence()) ?? 0).'p', 'images' => $this->thumbs($penny)],
            ['key' => 'end_only', 'label' => 'End draws only', 'icon' => 'trophy', 'count' => $endOnly->count(), 'note' => 'one big draw', 'images' => $this->thumbs($endOnly)],
            ['key' => 'instant', 'label' => 'Instant wins', 'icon' => 'bolt', 'count' => $instant->count(), 'note' => number_format($instant->sum(fn (Listing $l) => $l->instantWinCount())).' to win', 'images' => $this->thumbs($instant)],
        ], fn ($t) => $t['key'] === 'all' || $t['count'] > 0));
    }

    /** @return list<array{0: ?string, 1: Listing}> */
    private function thumbs(Collection $listings): array
    {
        return $listings->take(3)->map(fn (Listing $l) => [$l->image(), $l])->values()->all();
    }

    public function competitions(Request $request): View
    {
        $category = $request->string('category')->toString();
        $instant = $request->boolean('instant');
        $open = $this->open()
            ->when($category !== '', fn ($c) => $c->filter(fn (Listing $l) => $l->competition->category?->slug === $category))
            ->when($instant, fn ($c) => $c->filter(fn (Listing $l) => $l->instantWinCount() > 0))
            ->values();

        return view('storefront.competitions', [
            'listings' => $open,
            'categories' => Category::orderBy('sort_order')->get(),
            'category' => $category,
            'instant' => $instant,
        ]);
    }

    public function competition(Competition $competition): View
    {
        abort_if(! $competition->isPublished() || $competition->archived_at !== null, 404);
        $competition->load('verity', 'prizes', 'category');
        $listing = new Listing($competition);

        $wonByPrize = Winner::where('competition_id', $competition->id)->where('kind', 'instant')
            ->selectRaw('prize_name, count(*) as won')->groupBy('prize_name')->pluck('won', 'prize_name');

        return view('storefront.competition', [
            'listing' => $listing,
            'c' => $competition,
            'endPrizes' => $competition->prizes->where('kind', CompetitionPrize::END)->values(),
            'instantPrizes' => $competition->prizes->where('kind', CompetitionPrize::INSTANT)->values(),
            'wonByPrize' => $wonByPrize,
            'winners' => Winner::where('competition_id', $competition->id)->where('kind', 'end')->orderBy('position')->get(),
            'taken' => $competition->ticket_allocation === 'chosen' && $listing->isOnSale() && $competition->max_tickets <= 2000
                ? Verity::takenNumbers($competition->verity_ref) : null,
        ]);
    }

    public function winners(): View
    {
        $won = Winner::where('claim_status', '!=', 'forfeited');

        return view('storefront.winners', [
            'winners' => (clone $won)->with('competition:id,title,slug,image_path,verity_ref', 'customer:id,first_name,last_name')->latest('won_at')->paginate(30),
            'stats' => [
                'paid' => (int) (clone $won)->sum('prize_value_pence'),
                'winners' => (clone $won)->count(),
                'draws' => (clone $won)->where('kind', 'end')->count(),
                'instant' => (clone $won)->where('kind', 'instant')->count(),
            ],
        ]);
    }

    public function results(): View
    {
        $drawn = Competition::with('verity', 'prizes')->listed()->get()
            ->filter(fn (Competition $c) => in_array($c->status(), ['drawn', 'closed', 'void', 'cancelled'], true))
            ->sortByDesc(fn (Competition $c) => $c->verity?->drawn_at ?? $c->closes_at)->values();

        return view('storefront.results', [
            'competitions' => $drawn,
            'winners' => Winner::whereIn('competition_id', $drawn->pluck('id'))->where('kind', 'end')->orderBy('position')->get()->groupBy('competition_id'),
        ]);
    }

    public function info(string $page): View
    {
        abort_unless(isset(InfoPages::PAGES[$page]), 404);
        [$title, $intro] = InfoPages::PAGES[$page];
        $operator = app(CurrentOperator::class)->get();

        return view('storefront.info.page', [
            'slug' => $page, 'title' => $title, 'intro' => $intro,
            'custom' => InfoPages::custom($page, $operator),
        ]);
    }

    /** @return Collection<int, Listing> */
    private function open(): Collection
    {
        $all = Competition::with('verity', 'prizes', 'category')->listed()
            ->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('closes_at')->get();

        return Listing::many($all->filter(fn (Competition $c) => in_array($c->status(), ['live', 'sold_out'], true)));
    }
}
