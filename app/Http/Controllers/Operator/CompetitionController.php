<?php

namespace App\Http\Controllers\Operator;

use App\Competitions\CancelCompetition;
use App\Competitions\CompetitionPresenter;
use App\Competitions\PublishCompetition;
use App\Competitions\ResultPost;
use App\Http\Controllers\Controller;
use App\Media\Uploads;
use App\Models\Operator;
use App\Models\Tenant\Category;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Models\Tenant\PostalEntry;
use App\Orders\RefundOrder;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Storefront\Games;
use App\Storefront\Theme;
use App\Support\Csv;
use App\Support\LocalTime;
use App\Tenancy\OperatorDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompetitionController extends Controller
{
    /** Stages the list is split into (AdminCompetitions), and the competition statuses in each. */
    public const TABS = [
        'live' => ['live', 'sold_out', 'paused'],
        'scheduled' => ['scheduled'],
        'draft' => ['draft'],
        'to_draw' => ['closed', 'drawing'],
        'ended' => ['drawn', 'carried', 'void', 'cancelled'],
    ];

    public function index(Request $request, Operator $operator): Response
    {
        $all = Competition::with('verity', 'category')->withCount(['prizes as instant_count' => fn ($q) => $q->where('kind', 'instant')])->get();
        $turnover = OrderLine::where('status', 'entered')->selectRaw('competition_id, SUM(total_pence) as t')->groupBy('competition_id')->pluck('t', 'competition_id');

        $tabOf = function (Competition $c): string {
            if ($c->archived_at !== null) {
                return 'archived';
            }
            $status = $c->status();
            foreach (self::TABS as $tab => $statuses) {
                if (in_array($status, $statuses, true)) {
                    return $tab;
                }
            }

            return 'ended';
        };
        $grouped = $all->groupBy($tabOf);
        $counts = collect(array_keys(self::TABS + ['archived' => []]))->mapWithKeys(fn ($t) => [$t => $grouped->get($t, collect())->count()]);

        // Old links used ?status=…; send them to the matching tab.
        $legacy = ['live' => 'live', 'sold_out' => 'live', 'draft' => 'draft', 'scheduled' => 'scheduled', 'closed' => 'to_draw', 'drawn' => 'ended'];
        $tab = $request->string('tab')->toString() ?: ($legacy[$request->string('status')->toString()] ?? null) ?: ($request->boolean('archived') ? 'archived' : null);
        if (! $counts->has($tab)) {
            $tab = $counts['live'] > 0 ? 'live' : ($counts->filter()->keys()->first() ?? 'live');
        }
        $search = trim($request->string('q')->toString());

        $rows = $grouped->get($tab, collect())
            ->when($search !== '', fn ($c) => $c->filter(fn (Competition $x) => Str::contains(Str::lower($x->title.' '.$x->verity_ref), Str::lower($search))))
            ->sortBy(fn (Competition $c) => match ($tab) {
                'live', 'scheduled', 'to_draw' => $c->closes_at?->timestamp ?? PHP_INT_MAX,
                default => -($c->updated_at?->timestamp ?? 0),
            })
            ->map(fn (Competition $c) => CompetitionPresenter::row($c) + [
                'turnover_pence' => (int) ($turnover[$c->id] ?? 0),
                'instant_count' => (int) $c->instant_count,
                'slug' => $c->slug,
                'draw_mode' => $c->draw_mode,
                'opens_at' => LocalTime::iso($c->opens_at),
            ])
            ->values();

        return Inertia::render('operator/competitions/index', [
            'competitions' => $rows,
            'tab' => $tab,
            'counts' => $counts,
            'search' => $search,
        ]);
    }

    public function create(Operator $operator): Response
    {
        return Inertia::render('operator/competitions/form', [
            'competition' => null,
            'categories' => Category::orderBy('sort_order')->get(['id', 'name']),
            'games' => $this->games($operator),
        ]);
    }

    public function store(Request $request, Operator $operator, PublishCompetition $publish): RedirectResponse
    {
        $this->authorisePublishIfAsked($request, $operator);
        $data = $this->validated($request, null);
        $competition = DB::transaction(function () use ($data, $request, $operator) {
            $competition = Competition::create($this->fields($data) + ['slug' => $this->uniqueSlug($data['title'])]);
            $this->syncPrizes($competition, $data['prizes'] ?? []);
            $this->storeImage($request, $operator, $competition);

            return $competition;
        });

        return $this->publishIfAsked($request, $operator, $competition, $publish)
            ?? to_route('operator.competitions.show', [$operator, $competition])->with('success', 'Draft saved. Publish it when you’re ready.');
    }

    /** Only owners and admins publish; checked before anything is saved. */
    private function authorisePublishIfAsked(Request $request, Operator $operator): void
    {
        if ($request->boolean('publish_now')) {
            $this->authoriseAdmin($request, $operator);
        }
    }

    private function authoriseAdmin(Request $request, Operator $operator): void
    {
        $user = $request->user();
        abort_unless($user->isPlatformAdmin() || in_array($user->roleAt($operator), ['owner', 'admin'], true), 403);
    }

    /** The builder's Publish button saves the draft, then publishes it. If it can't be published yet, the draft stays saved. */
    private function publishIfAsked(Request $request, Operator $operator, Competition $competition, PublishCompetition $publish): ?RedirectResponse
    {
        if (! $request->boolean('publish_now') || $competition->isPublished()) {
            return null;
        }
        try {
            $publish($competition);
        } catch (ValidationException $e) {
            return to_route('operator.competitions.edit', [$operator, $competition])->withErrors($e->errors())
                ->with('success', 'Draft saved, but it can’t be published yet.');
        }

        return to_route('operator.competitions.show', [$operator, $competition])->with('success', $competition->opens_at?->isFuture()
            ? 'Published. It goes on sale '.LocalTime::human($competition->opens_at).'.'
            : 'Published and on sale. The draw is now locked in.');
    }

    public function show(Operator $operator, Competition $competition): Response
    {
        $competition->load('verity', 'prizes', 'winners.customer:id,first_name,last_name,email', 'category');

        $lines = OrderLine::where('order_lines.competition_id', $competition->id)->where('order_lines.status', 'entered');

        return Inertia::render('operator/competitions/show', [
            'competition' => CompetitionPresenter::detail($competition, $operator),
            'resultPost' => $competition->status() === 'drawn' ? ['caption' => app(ResultPost::class)->caption($operator, $competition), 'image' => "/sites/{$operator->slug}/competitions/{$competition->id}/result.png"] : null,
            'stats' => [
                'turnover_pence' => (int) (clone $lines)->sum('order_lines.total_pence'),
                'orders' => (clone $lines)->distinct()->count('order_lines.order_id'),
                'entrants' => (int) (clone $lines)->join('orders', 'orders.id', '=', 'order_lines.order_id')->distinct()->count('orders.customer_id'),
            ],
            'liveScreenUrl' => $competition->isPublished() ? $operator->url('/draws/'.$competition->verity_ref.'/live') : null,
            'postal' => [
                'count' => PostalEntry::where('competition_id', $competition->id)->count(),
                'recent' => PostalEntry::where('competition_id', $competition->id)->latest('id')->take(10)->get()
                    ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name(), 'postcode' => $p->postcode, 'ticket_number' => $p->ticket_number,
                        'received_on' => $p->received_on->format('j M Y'), 'has_account' => $p->customer_id !== null]),
            ],
        ]);
    }

    public function edit(Operator $operator, Competition $competition): Response
    {
        $competition->load('prizes');

        return Inertia::render('operator/competitions/form', [
            'competition' => CompetitionPresenter::form($competition, $operator),
            'categories' => Category::orderBy('sort_order')->get(['id', 'name']),
            'games' => $this->games($operator),
        ]);
    }

    public function update(Request $request, Operator $operator, Competition $competition, PublishCompetition $publish): RedirectResponse
    {
        $this->authorisePublishIfAsked($request, $operator);
        if ($competition->isPublished()) {
            $this->authoriseAdmin($request, $operator); // staff edit drafts only
        }
        $data = $this->validated($request, $competition);
        DB::transaction(function () use ($data, $competition, $request, $operator) {
            $fields = $this->fields($data);
            if ($competition->isPublished()) {
                // The terms and prizes are Verity's now: only the listing can change.
                $fields = array_diff_key($fields, array_flip([...Competition::TERMS, 'draw_mode', 'is_mystery_box']));
                $fields['title'] = $competition->title;
            } else {
                $this->syncPrizes($competition, $data['prizes'] ?? []);
            }
            $competition->update($fields);
            $this->storeImage($request, $operator, $competition);
        });

        return $this->publishIfAsked($request, $operator, $competition->refresh(), $publish)
            ?? to_route('operator.competitions.show', [$operator, $competition])->with('success', 'Saved.');
    }

    public function publish(Operator $operator, Competition $competition, PublishCompetition $publish): RedirectResponse
    {
        $publish($competition);

        return back()->with('success', $competition->opens_at?->isFuture()
            ? 'Published. It goes on sale '.LocalTime::human($competition->opens_at).'.'
            : 'Published and on sale. The draw is now locked in.');
    }

    /** Close now and draw on the next drand round, for a draw shown live on stream (Verity spec §16.3). */
    public function liveDraw(Request $request, Operator $operator, Competition $competition): RedirectResponse
    {
        abort_unless($competition->isPublished(), 404);
        $this->verity(fn () => Verity::liveDraw($competition->verity_ref, 'Closed for the live draw by '.$operator->name));

        return back()->with('success', 'Entries are closed. The winner is drawn in about a minute: keep this page open.');
    }

    public function closeEarly(Request $request, Operator $operator, Competition $competition): RedirectResponse
    {
        abort_unless($competition->isPublished(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:15', 'max:300']], [
            'reason.min' => 'Give a reason of at least 15 characters. It is shown publicly on the verification page.',
        ]);
        // Nobody has entered, so there is nothing to draw: Verity cancels (voids) it instead, with the same public reason.
        if (Verity::void($competition->verity_ref, $data['reason'])) {
            return back()->with('success', 'Cancelled. Nobody had entered, so there is nothing to draw or refund.');
        }
        $this->verity(fn () => Verity::close($competition->verity_ref, $data['reason']));

        return back()->with('success', 'Closed. It is drawn automatically on the committed drand round.');
    }

    public function extend(Request $request, Operator $operator, Competition $competition): RedirectResponse
    {
        abort_unless($competition->isPublished(), 404);
        $data = $request->validate([
            'closes_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:15', 'max:300'],
        ], ['reason.min' => 'Give a reason of at least 15 characters. It is shown publicly on the verification page.']);
        $until = LocalTime::fromInput($data['closes_at']);
        $this->verity(fn () => Verity::extend($competition->verity_ref, $until, $data['reason']));
        $competition->forceFill(['closes_at' => $until])->save();

        return back()->with('success', 'Closing time moved to '.LocalTime::human($until).'.');
    }

    /** Cancel before the draw and refund everyone (App\Competitions\CancelCompetition). */
    public function cancel(Request $request, Operator $operator, Competition $competition, CancelCompetition $cancel): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:15', 'max:300'],
            'method' => ['required', Rule::in(RefundOrder::METHODS)],
            'confirm' => ['accepted'],
        ], [
            'reason.min' => 'Give a reason of at least 15 characters. It is shown publicly and in the refund emails.',
            'confirm.accepted' => 'Tick the box to confirm. Cancelling can’t be undone.',
        ]);
        $cancel->start($operator, $competition, trim($data['reason']), $data['method']);

        return back()->with('success', 'Cancelled. Sales have stopped and everyone who entered is being refunded and emailed. This page shows the progress.');
    }

    /** A new draft with the same listing, prizes, pricing and length, ready to run again. */
    public function duplicate(Operator $operator, Competition $competition): RedirectResponse
    {
        $competition->load('prizes');
        $copy = DB::transaction(function () use ($operator, $competition) {
            $start = $competition->opens_at ?? $competition->published_at ?? $competition->created_at;
            $length = $competition->closes_at && $start && $competition->closes_at->gt($start)
                ? (int) $start->diffInSeconds($competition->closes_at) : 7 * 86400;
            $copy = $competition->replicate(['verity_ref', 'published_at', 'archived_at', 'cancelled_at', 'cancel_reason', 'cancel_refund_method', 'cancel_report', 'slug', 'image_path', 'gallery']);
            $copy->forceFill([
                'slug' => $this->uniqueSlug($competition->title),
                'opens_at' => null,
                'closes_at' => now()->addSeconds($length)->startOfHour()->addHour(),
                'is_featured' => false,
                'image_path' => $this->copyMedia($operator, $competition->image_path),
                'gallery' => collect((array) $competition->gallery)->map(fn ($p) => $this->copyMedia($operator, $p))->filter()->values()->all() ?: null,
            ])->save();
            foreach ($competition->prizes as $prize) {
                $copy->prizes()->create($prize->only(['kind', 'name', 'description', 'value_pence', 'quantity', 'prize_type', 'position'])
                    + ['image_path' => $this->copyMedia($operator, $prize->image_path)]);
            }

            return $copy;
        });

        return to_route('operator.competitions.edit', [$operator, $copy])->with('success', 'Copied as a new draft. Check the dates, then publish.');
    }

    /** Everyone entered, ticket by ticket, for the operator's own records and live draws. */
    public function entries(Operator $operator, Competition $competition): StreamedResponse
    {
        abort_unless($competition->isPublished(), 404);

        return response()->streamDownload(fn () => app(OperatorDatabase::class)->run($operator, function () use ($competition) {
            $out = fopen('php://output', 'w');
            Csv::put($out, ['ticket', 'name', 'email', 'source', 'order', 'entry_code', 'entered_at']);
            $verityId = Verity::competition($competition->verity_ref)->id;
            // Reading Verity's tables is allowed; writing to them never is (INTEGRATION.md §16).
            $rows = DB::table('verity_entries as e')->join('verity_entry_groups as g', 'g.id', '=', 'e.entry_group_id')
                ->where('e.competition_id', $verityId)->orderBy('e.number')
                ->select('e.number', 'e.source', 'g.owner_ref', 'g.host_ref', 'g.owner_tag', 'g.created_at');
            $customers = [];
            $orders = [];
            $rows->chunk(2000, function ($chunk) use ($out, &$customers, &$orders) {
                $ids = $chunk->map(fn ($r) => str_starts_with($r->owner_ref, 'customer:') ? (int) substr($r->owner_ref, 9) : null)->filter()->unique()->diff(array_keys($customers));
                Customer::whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'email'])->each(function ($c) use (&$customers) {
                    $customers[$c->id] = $c;
                });
                $orderIds = $chunk->map(fn ($r) => preg_match('/^order:(\d+):/', (string) $r->host_ref, $m) ? (int) $m[1] : null)->filter()->unique()->diff(array_keys($orders));
                Order::whereIn('id', $orderIds)->pluck('reference', 'id')->each(function ($ref, $id) use (&$orders) {
                    $orders[$id] = $ref;
                });
                foreach ($chunk as $r) {
                    $c = str_starts_with($r->owner_ref, 'customer:') ? ($customers[(int) substr($r->owner_ref, 9)] ?? null) : null;
                    $orderId = preg_match('/^order:(\d+):/', (string) $r->host_ref, $m) ? (int) $m[1] : null;
                    Csv::put($out, [
                        $r->number,
                        $c ? $c->name() : ($r->source === 'postal' ? 'Postal entry' : ''),
                        $c?->email ?? '',
                        $r->source,
                        $orderId ? ($orders[$orderId] ?? '') : '',
                        $r->owner_tag,
                        LocalTime::human(Carbon::parse($r->created_at)),
                    ]);
                }
            });
            fclose($out);
        }), $competition->slug.'-entries-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** The ready-made results post image (App\Competitions\ResultPost). */
    public function resultImage(Operator $operator, Competition $competition, ResultPost $post): \Illuminate\Http\Response
    {
        abort_unless($competition->status() === 'drawn', 404);

        return response($post->image($operator, $competition), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="'.$competition->slug.'-winner.png"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function copyMedia(Operator $operator, ?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = Storage::disk(config('platform.media_disk'));
        if (! $disk->exists($path)) {
            return null;
        }
        $copy = "operators/{$operator->id}/competitions/".Str::random(24).'.'.pathinfo($path, PATHINFO_EXTENSION);

        return $disk->copy($path, $copy) ? $copy : null;
    }

    public function archive(Operator $operator, Competition $competition): RedirectResponse
    {
        $competition->forceFill(['archived_at' => $competition->archived_at ? null : now()])->save();

        return back()->with('success', $competition->archived_at ? 'Hidden from your site.' : 'Shown on your site again.');
    }

    public function destroy(Operator $operator, Competition $competition): RedirectResponse
    {
        // Drafts only (staff may delete their own drafts); prize and gallery photos go with it.
        if ($competition->isPublished()) {
            throw ValidationException::withMessages(['competition' => 'A published competition can’t be deleted. Hide it from your site instead.']);
        }
        $disk = Storage::disk(config('platform.media_disk'));
        $photos = array_filter([$competition->image_path, ...(array) $competition->gallery, ...$competition->prizes()->pluck('image_path')->all()]);
        $competition->delete();
        $disk->delete($photos);

        return to_route('operator.competitions.index', $operator)->with('success', 'Draft deleted.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Competition $competition): array
    {
        $published = $competition?->isPublished() ?? false;
        $data = $request->validate([
            'title' => [$published ? 'nullable' : 'required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:20000'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'ticket_price' => [$published ? 'nullable' : 'required', new Pounds(100_000)],
            'max_tickets' => [$published ? 'nullable' : 'required', 'integer', 'min:1', 'max:5000000'],
            'max_per_person' => ['nullable', 'integer', 'min:1', 'max:5000000'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => [$published ? 'nullable' : 'required', 'date'],
            'draw_mode' => ['nullable', Rule::in(Competition::DRAW_MODES)],
            'ticket_allocation' => ['nullable', Rule::in(Competition::ALLOCATIONS)],
            'cash_alternative' => ['nullable', new Pounds],
            'is_featured' => ['boolean'],
            'is_mystery_box' => ['boolean'],
            'instant_game' => ['nullable', Rule::in(Games::revealOptions())],
            'instant_game_skin' => ['nullable', 'string', 'max:20'],
            'sale_price' => ['nullable', new Pounds(100_000)],
            'sale_ends_at' => ['nullable', 'date'],
            'bundles' => ['array', 'max:6'],
            'bundles.*.quantity' => ['required', 'integer', 'min:2', 'max:5000'],
            'bundles.*.price' => ['required', new Pounds(10_000_000)],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:5120'],
            'gallery_keep' => ['array', 'max:8'],
            'gallery_keep.*' => ['string', 'max:255'],
            'gallery_new' => ['array', 'max:8'],
            'gallery_new.*' => ['image', 'mimes:png,jpg,jpeg,webp,gif', 'max:5120'],
            'gallery_changed' => ['boolean'],
            'prizes' => ['array', 'max:200'],
            'prizes.*.id' => ['nullable', 'integer'],
            'prizes.*.kind' => ['required', Rule::in([CompetitionPrize::END, CompetitionPrize::INSTANT])],
            'prizes.*.name' => ['required', 'string', 'max:120'],
            'prizes.*.description' => ['nullable', 'string', 'max:2000'],
            'prizes.*.value' => ['nullable', new Pounds],
            'prizes.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'prizes.*.prize_type' => ['nullable', Rule::in(['item', 'cash', 'credit'])],
            'publish_now' => ['boolean'],
        ], [
            'prizes.*.name.required' => 'Every prize needs a name.',
            'prizes.*.quantity.min' => 'Each prize needs a quantity of at least 1.',
        ]);
        $price = $published ? $competition->ticket_price_pence : (Money::parse($data['ticket_price'] ?? null) ?? 0);
        $sale = Money::parse($data['sale_price'] ?? null);
        if ($sale !== null && $sale >= $price) {
            throw ValidationException::withMessages(['sale_price' => 'A sale price has to be lower than the ticket price.']);
        }
        foreach ($data['bundles'] ?? [] as $i => $b) {
            if (Money::parse($b['price']) >= (int) $b['quantity'] * ($sale ?? $price)) {
                throw ValidationException::withMessages(["bundles.{$i}.price" => 'A bundle has to cost less than buying the tickets one by one.']);
            }
        }
        $closes = LocalTime::fromInput($data['closes_at'] ?? null);
        $opens = LocalTime::fromInput($data['opens_at'] ?? null);
        if (! $published && $opens && $closes && $opens->gte($closes)) {
            throw ValidationException::withMessages(['opens_at' => 'The launch time must be before the closing time.']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    /** The games a competition can use, and the site's default (Design → Engage). */
    private function games(Operator $operator): array
    {
        return ['options' => Games::forPicker(), 'site_default' => Theme::for($operator)->get('reveal_style')];
    }

    private function fields(array $data): array
    {
        return [
            'title' => $data['title'] ?? null,
            'subtitle' => $data['subtitle'] ?? null,
            'description' => $data['description'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'ticket_price_pence' => Money::parse($data['ticket_price'] ?? null) ?? 0,
            'max_tickets' => (int) ($data['max_tickets'] ?? 0),
            'max_per_person' => $data['max_per_person'] ?? null,
            'opens_at' => LocalTime::fromInput($data['opens_at'] ?? null),
            'closes_at' => LocalTime::fromInput($data['closes_at'] ?? null),
            'draw_mode' => $data['draw_mode'] ?? 'auto',
            'ticket_allocation' => $data['ticket_allocation'] ?? 'random',
            'cash_alternative_pence' => Money::parse($data['cash_alternative'] ?? null),
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'is_mystery_box' => (bool) ($data['is_mystery_box'] ?? false),
            'instant_game' => $data['instant_game'] ?? null,
            'instant_game_skin' => Games::isGame($data['instant_game'] ?? null) ? Games::skin($data['instant_game'], $data['instant_game_skin'] ?? null) : null,
            'sale_price_pence' => Money::parse($data['sale_price'] ?? null),
            'sale_ends_at' => LocalTime::fromInput($data['sale_ends_at'] ?? null),
            'bundles' => collect($data['bundles'] ?? [])->map(fn ($b) => ['quantity' => (int) $b['quantity'], 'price_pence' => Money::parse($b['price'])])
                ->sortBy('quantity')->values()->all() ?: null,
        ];
    }

    /** @param list<array<string, mixed>> $prizes */
    private function syncPrizes(Competition $competition, array $prizes): void
    {
        $keep = [];
        foreach (array_values($prizes) as $i => $p) {
            $attrs = [
                'kind' => $p['kind'],
                'name' => trim($p['name']),
                'description' => $p['description'] ?? null,
                'value_pence' => Money::parse($p['value'] ?? null) ?? 0,
                'quantity' => (int) $p['quantity'],
                'prize_type' => $p['prize_type'] ?? 'item',
                'position' => $i,
            ];
            $prize = ! empty($p['id']) ? $competition->prizes()->whereKey($p['id'])->first() : null;
            $prize ? $prize->update($attrs) : $prize = $competition->prizes()->create($attrs);
            $keep[] = $prize->id;
        }
        $competition->prizes()->whereNotIn('id', $keep)->delete();
    }

    /**
     * Extra photos under the main image (up to 8). The form sends the ones it keeps, in order, plus new uploads;
     * photos left out are deleted. Only when gallery_changed is sent, so other saves leave the gallery alone.
     */
    private function storeGallery(Request $request, Operator $operator, Competition $competition): void
    {
        if (! $request->boolean('gallery_changed')) {
            return;
        }
        $current = (array) $competition->gallery;
        $keep = array_values(array_intersect((array) $request->input('gallery_keep', []), $current));
        $new = [];
        foreach ((array) $request->file('gallery_new', []) as $file) {
            if (count($keep) + count($new) >= 8) {
                break;
            }
            $new[] = Uploads::image($file, "operators/{$operator->id}/competitions", 1600);
        }
        $disk = Storage::disk(config('platform.media_disk'));
        foreach (array_diff($current, $keep) as $gone) {
            $disk->delete($gone);
        }
        $competition->forceFill(['gallery' => array_merge($keep, $new) ?: null])->save();
    }

    private function storeImage(Request $request, Operator $operator, Competition $competition): void
    {
        $this->storeGallery($request, $operator, $competition);
        if (! $request->hasFile('image')) {
            return;
        }
        $disk = Storage::disk(config('platform.media_disk'));
        $old = $competition->image_path;
        $path = Uploads::image($request->file('image'), "operators/{$operator->id}/competitions", 1600);
        $competition->forceFill(['image_path' => $path])->save();
        if ($old) {
            $disk->delete($old);
        }
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug(preg_replace('/[£$€]/u', '', $title)) ?: 'competition';
        $slug = $base;
        for ($i = 2; Competition::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** Verity refuses with a plain-English reason: show it on the form. */
    private function verity(callable $call): mixed
    {
        try {
            return $call();
        } catch (VerityException $e) {
            throw ValidationException::withMessages(['competition' => $e->getMessage()]);
        }
    }
}
