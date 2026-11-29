<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Category;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\Winner;
use App\Storefront\Listing;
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
        $lastDraw = Competition::with('verity', 'prizes')->listed()->get()
            ->filter(fn (Competition $c) => $c->status() === 'drawn' && $c->verity?->drawn_at)
            ->sortByDesc(fn (Competition $c) => $c->verity->drawn_at)->first();
        $nextLive = $open->filter(fn (Listing $l) => $l->competition->draw_mode === 'live')->sortBy(fn (Listing $l) => $l->closesIso())->first();

        return view('storefront.home', [
            'featured' => $open->first(fn (Listing $l) => $l->competition->is_featured) ?? $open->first(),
            'endingSoon' => $open->sortBy(fn (Listing $l) => $l->closesIso())->take(3)->values(),
            'all' => $open,
            'recentWinners' => Winner::with('competition:id,title,slug')->where('claim_status', '!=', 'forfeited')->latest('won_at')->take(6)->get(),
            'stats' => [
                'paid' => (int) (clone $won)->sum('prize_value_pence'),
                'winners' => (clone $won)->count(),
                'draws' => Competition::listed()->get()->filter(fn (Competition $c) => $c->status() === 'drawn')->count(),
                'live' => $open->count(),
            ],
            'lastDraw' => $lastDraw,
            'lastDrawWinner' => $lastDraw ? Winner::where('competition_id', $lastDraw->id)->where('kind', 'end')->orderBy('position')->first() : null,
            'nextLive' => $nextLive,
        ]);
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
            'winners' => (clone $won)->with('competition:id,title,slug,image_path,verity_ref')->latest('won_at')->paginate(30),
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
            ->filter(fn (Competition $c) => in_array($c->status(), ['drawn', 'closed', 'void'], true))
            ->sortByDesc(fn (Competition $c) => $c->verity?->drawn_at ?? $c->closes_at)->values();

        return view('storefront.results', [
            'competitions' => $drawn,
            'winners' => Winner::whereIn('competition_id', $drawn->pluck('id'))->where('kind', 'end')->orderBy('position')->get()->groupBy('competition_id'),
        ]);
    }

    public function info(string $page): View
    {
        abort_unless(view()->exists("storefront.info.{$page}"), 404);

        return view("storefront.info.{$page}");
    }

    /** @return Collection<int, Listing> */
    private function open(): Collection
    {
        $all = Competition::with('verity', 'prizes', 'category')->listed()
            ->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('closes_at')->get();

        return Listing::many($all->filter(fn (Competition $c) => in_array($c->status(), ['live', 'sold_out'], true)));
    }
}
