<?php

namespace App\Http\Controllers\Operator;

use App\Competitions\CompetitionPresenter;
use App\Competitions\PublishCompetition;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Category;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Pricing\Money;
use App\Rules\Pounds;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;

class CompetitionController extends Controller
{
    public function index(Request $request, Operator $operator): Response
    {
        $filter = $request->string('status')->toString();
        $competitions = Competition::with('verity', 'category')
            ->when($request->boolean('archived'), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw('verity_ref is null desc')->orderByDesc('closes_at')
            ->get()
            ->map(fn (Competition $c) => CompetitionPresenter::row($c))
            ->when($filter !== '', fn ($rows) => $rows->where('status', $filter)->values());

        return Inertia::render('operator/competitions/index', [
            'competitions' => $competitions,
            'filters' => ['status' => $filter, 'archived' => $request->boolean('archived')],
        ]);
    }

    public function create(Operator $operator): Response
    {
        return Inertia::render('operator/competitions/form', [
            'competition' => null,
            'categories' => Category::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Operator $operator): RedirectResponse
    {
        $data = $this->validated($request, null);
        $competition = DB::transaction(function () use ($data, $request, $operator) {
            $competition = Competition::create($this->fields($data) + ['slug' => $this->uniqueSlug($data['title'])]);
            $this->syncPrizes($competition, $data['prizes'] ?? []);
            $this->storeImage($request, $operator, $competition);

            return $competition;
        });

        return to_route('operator.competitions.show', [$operator, $competition])->with('success', 'Draft saved. Publish it when you’re ready.');
    }

    public function show(Operator $operator, Competition $competition): Response
    {
        $competition->load('verity', 'prizes', 'winners', 'category');

        return Inertia::render('operator/competitions/show', [
            'competition' => CompetitionPresenter::detail($competition, $operator),
        ]);
    }

    public function edit(Operator $operator, Competition $competition): Response
    {
        $competition->load('prizes');

        return Inertia::render('operator/competitions/form', [
            'competition' => CompetitionPresenter::form($competition, $operator),
            'categories' => Category::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Operator $operator, Competition $competition): RedirectResponse
    {
        $data = $this->validated($request, $competition);
        DB::transaction(function () use ($data, $competition, $request, $operator) {
            $fields = $this->fields($data);
            if ($competition->isPublished()) {
                // The terms and prizes are Verity's now: only the listing can change.
                $fields = array_diff_key($fields, array_flip([...Competition::TERMS, 'draw_mode']));
                $fields['title'] = $competition->title;
            } else {
                $this->syncPrizes($competition, $data['prizes'] ?? []);
            }
            $competition->update($fields);
            $this->storeImage($request, $operator, $competition);
        });

        return to_route('operator.competitions.show', [$operator, $competition])->with('success', 'Saved.');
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

    public function archive(Operator $operator, Competition $competition): RedirectResponse
    {
        $competition->forceFill(['archived_at' => $competition->archived_at ? null : now()])->save();

        return back()->with('success', $competition->archived_at ? 'Hidden from your site.' : 'Shown on your site again.');
    }

    public function destroy(Operator $operator, Competition $competition): RedirectResponse
    {
        if ($competition->isPublished()) {
            throw ValidationException::withMessages(['competition' => 'A published competition can’t be deleted. Hide it from your site instead.']);
        }
        if ($competition->image_path) {
            Storage::disk(config('platform.media_disk'))->delete($competition->image_path);
        }
        $competition->delete();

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
            'sale_price' => ['nullable', new Pounds(100_000)],
            'sale_ends_at' => ['nullable', 'date'],
            'bundles' => ['array', 'max:6'],
            'bundles.*.quantity' => ['required', 'integer', 'min:2', 'max:5000'],
            'bundles.*.price' => ['required', new Pounds(10_000_000)],
            'image' => ['nullable', 'image', 'max:5120'],
            'prizes' => ['array', 'max:200'],
            'prizes.*.id' => ['nullable', 'integer'],
            'prizes.*.kind' => ['required', Rule::in([CompetitionPrize::END, CompetitionPrize::INSTANT])],
            'prizes.*.name' => ['required', 'string', 'max:120'],
            'prizes.*.description' => ['nullable', 'string', 'max:2000'],
            'prizes.*.value' => ['nullable', new Pounds],
            'prizes.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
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
                'position' => $i,
            ];
            $prize = ! empty($p['id']) ? $competition->prizes()->whereKey($p['id'])->first() : null;
            $prize ? $prize->update($attrs) : $prize = $competition->prizes()->create($attrs);
            $keep[] = $prize->id;
        }
        $competition->prizes()->whereNotIn('id', $keep)->delete();
    }

    private function storeImage(Request $request, Operator $operator, Competition $competition): void
    {
        if (! $request->hasFile('image')) {
            return;
        }
        $disk = Storage::disk(config('platform.media_disk'));
        $old = $competition->image_path;
        $path = $request->file('image')->store("operators/{$operator->id}/competitions", config('platform.media_disk'));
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
