<?php

namespace RaffleLabs\Verity;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\EntryGroup;
use RaffleLabs\Verity\Models\Hunt;
use RaffleLabs\Verity\Models\HuntPick;
use RaffleLabs\Verity\Models\InstantAddition;
use RaffleLabs\Verity\Models\Redraw;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Services\AuditLog;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Services\EntryAllocator;
use RaffleLabs\Verity\Services\Hunts;
use RaffleLabs\Verity\Services\InstantAdditions;
use RaffleLabs\Verity\Services\InstantBoosts;
use RaffleLabs\Verity\Services\InstantWins;
use RaffleLabs\Verity\Services\Publisher;
use RaffleLabs\Verity\Services\Redraws;
use RaffleLabs\Verity\Support\CodeFingerprint;
use RaffleLabs\Verity\Support\PrizeChoice;
use RaffleLabs\Verity\Support\PublicAudit;
use RaffleLabs\Verity\Support\Verification;
use RaffleLabs\Verity\Tenancy\Tenancy;
use RaffleLabs\Verity\Tenancy\TenantRunner;

/**
 * The integration API: everything a host application calls. Available as the Verity facade or by
 * injecting this class. The host keeps its users, payments, basket, emails and UI; it gives the engine an
 * opaque owner reference per entrant (e.g. "user:42") and listens to the engine's events.
 *
 * Every method throws RaffleLabs\Verity\Engine\VerityException with a sentence suitable to show an
 * operator when it refuses. See INTEGRATION.md for the full walk-through.
 */
class VerityEngine
{
    /** The options addEntries() takes; anything else is refused. */
    public const ENTRY_OPTIONS = ['source', 'host_ref', 'label', 'ordered_at', 'total_pence', 'numbers', 'ranking'];

    public function __construct(
        private Publisher $publisher,
        private EntryAllocator $allocator,
        private DrawService $draws,
        private Redraws $redraws,
        private InstantWins $instant,
        private InstantAdditions $additions,
        private Hunts $hunts,
        private InstantBoosts $boosts,
    ) {}

    // ----- competitions -----

    /**
     * Create and publish a competition: its seed is made and committed to, its instant-win table fixed,
     * its drand round planned, all on the audit chain. Nothing about its terms changes afterwards.
     *
     * @param  array<string, mixed>  $terms  title, max_tickets, closes_at (required); ticket_price_pence, max_per_person,
     *                                       min_entries, carry_days, opens_at, publish_at, ticket_allocation (random|sequential|chosen), ref, slug, meta
     * @param  array<int, array{name:string, value_pence?:int, meta?:array<string, mixed>}>  $endPrizes  drawn prizes, 1st first
     * @param  array<int, array{name:string, quantity:int, value_pence?:int, meta?:array<string, mixed>}>  $instantPrizes
     * @param  bool  $live  false = a draft (goes live with goLive(), or at publish_at via verity:process-due)
     */
    public function publish(array $terms, array $endPrizes = [], array $instantPrizes = [], bool $live = true): Competition
    {
        return $this->publisher->publish($terms, $instantPrizes, $endPrizes, $live);
    }

    public function goLive(Competition|string $competition): Competition
    {
        return $this->publisher->goLive($this->competition($competition));
    }

    public function find(string $refOrSlug): ?Competition
    {
        return Competition::query()->where('ref', $refOrSlug)->orWhere('slug', $refOrSlug)->first();
    }

    public function competition(Competition|string $competition): Competition
    {
        if ($competition instanceof Competition) {
            return $competition->fresh() ?? $competition; // never act on a stale copy
        }

        return $this->find($competition) ?? throw new VerityException("No competition {$competition}.");
    }

    // ----- entries -----

    /**
     * Allocate entries for an owner. Call it from the host's fulfilment, after payment is confirmed, in the
     * same database transaction as marking the host's order fulfilled, with host_ref = the order id so a
     * retry allocates nothing twice.
     *
     * @param  array{source?:string, host_ref?:string, label?:string, ordered_at?:mixed, total_pence?:int}  $options
     */
    public function addEntries(Competition|string $competition, string $ownerRef, int $quantity, array $options = []): EntryGroup
    {
        // Ticket numbers are the engine's choice (spec §9), except in a competition published with chosen numbers
        // (§9.1, never with instant wins), where `numbers` names them. Any option the API doesn't know, a "number"
        // say, is refused rather than ignored, so a host can't believe it chose one.
        if ($unknown = array_diff(array_keys($options), self::ENTRY_OPTIONS)) {
            throw new VerityException('Unknown entry option(s): '.implode(', ', $unknown).'. Ticket numbers are chosen by the engine, or with the numbers option in a competition published with chosen numbers.');
        }

        return $this->allocator->add($this->competition($competition), $ownerRef, $quantity, $options);
    }

    /**
     * A free postal entry: an equal chance, recorded as source postal.
     *
     * @param  array<string, mixed>  $options
     */
    public function addPostalEntry(Competition|string $competition, string $ownerRef, array $options = []): EntryGroup
    {
        return $this->addEntries($competition, $ownerRef, 1, ['source' => 'postal'] + $options);
    }

    /** Take a group's entries out while its competition is still open (the host refunded it). */
    public function withdrawEntries(EntryGroup|string $group, string $reason): EntryGroup
    {
        $group = $group instanceof EntryGroup ? $group : EntryGroup::query()->where('reference', $group)->orWhere('host_ref', $group)->firstOrFail();

        return $this->allocator->withdraw($group, $reason);
    }

    /**
     * An owner's entries in a competition, for the host's "my tickets" page. Outcomes only for played entries.
     *
     * @return array<int, array<string, mixed>>
     */
    public function entriesFor(Competition|string $competition, string $ownerRef): array
    {
        $c = $this->competition($competition);

        return Entry::query()->with(['group', 'instantTicket.prize'])->where('verity_entries.competition_id', $c->id)
            ->whereHas('group', fn ($q) => $q->where('owner_ref', $ownerRef))->orderBy('number')->get()
            ->map(fn (Entry $e) => InstantWins::present($e) + [
                'group' => $e->group->reference, 'owner_tag' => $e->group->owner_tag, 'label' => $e->label, 'label_seq' => $e->label_seq, 'source' => $e->source,
            ])->values()->all();
    }

    /**
     * The numbers already taken in a competition published with chosen numbers (spec §9.1), ascending, so a
     * number picker can grey them out. Refused for any other competition (its numbers are the engine's choice).
     *
     * @return list<int>
     */
    public function takenNumbers(Competition|string $competition): array
    {
        $c = $this->competition($competition);
        if ($c->ticket_allocation !== 'chosen') {
            throw new VerityException("{$c->ref} doesn't let entrants choose their numbers.");
        }

        return array_values(DB::table('verity_entries')->where('competition_id', $c->id)->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->all());
    }

    // ----- close, draw, redraw -----

    /**
     * Close now. Normally verity:process-due closes at closing time; closing before it (and before selling
     * out) needs a public reason, recorded first (competition.closed_early).
     */
    public function close(Competition|string $competition, ?string $reason = null, bool $drawNow = false): Competition
    {
        $c = $this->competition($competition);
        if ($c->closes_at->isFuture() && $c->tickets_sold < $c->max_tickets) {
            if (mb_strlen(trim((string) $reason)) < 15) {
                throw new VerityException('Closing before the advertised time needs a public reason (at least 15 characters).');
            }
            DB::transaction(function () use ($c, $reason) {
                AuditLog::record('competition.closed_early', ['competition' => $c->ref, 'reason' => mb_substr(trim((string) $reason), 0, 300),
                    'closes_at' => $c->closes_at->copy()->utc()->format('Y-m-d\TH:i:s\Z')], $c);
                $c->update(['public_notice' => mb_substr(trim((string) $reason), 0, 300)]);
            });
        }

        return $this->draws->close($c, $drawNow);
    }

    /**
     * "Close & draw now" (spec §16.1), for a draw on a livestream: close at once (an early close needs its
     * public reason, as close() does) and commit to the first drand round safely after the close, about a
     * minute away, instead of the round planned at publish. verity:process-due draws it once the round is
     * out. The advertised closing time stays as the backstop if nobody presses the button.
     */
    public function closeAndDrawNow(Competition|string $competition, ?string $reason = null): Competition
    {
        return $this->close($competition, $reason, true);
    }

    /**
     * A live draw (spec §16.3): "close & draw now", then draw the moment the committed drand round is out (a
     * queued DrawWhenReady job, delayed to the round's time), so a livestream reveals the winner seconds after
     * the button rather than at the next scheduler run. Show progress with liveDrawStatus(). Needs a queue
     * worker for the instant draw; without one, liveDrawStatus() (polled by the live page) or verity:process-due
     * draws it.
     */
    public function liveDraw(Competition|string $competition, ?string $reason = null): Competition
    {
        $c = $this->closeAndDrawNow($competition, $reason);
        if ($c->status === 'closed' && $c->beacon_round && $c->draw_method === Competition::METHOD_VERITY) {
            $delay = max(0, Engine\Drand::roundTime((int) $c->beacon_round) - now()->getTimestamp()) + 1;
            Jobs\DrawWhenReady::dispatch($c->ref, Tenancy::key())->delay(now()->addSeconds($delay));
        }

        return $c;
    }

    /**
     * Where a draw is, for a live page (a countdown, then the "spin" that lands on the winning ticket): status,
     * the committed drand round and the seconds until it's out, and once drawn the winning tickets in position
     * order. With $drawIfDue (the default), a poll after the round is out draws it there and then, through the
     * same DrawService::draw() as the scheduler (once only; a concurrent poll finds it drawn). Nothing here
     * chooses or reveals anything early: before the draw there is no winner to show.
     *
     * @return array{competition:string, status:string, draw_method:string, beacon_round:?int, round_time:?string,
     *     seconds_to_round:?int, drawn:bool, winners:list<array{position:int, ticket:int, owner_ref:string, prize:string}>, verify_url:string}
     */
    public function liveDrawStatus(Competition|string $competition, bool $drawIfDue = true): array
    {
        $c = $this->competition($competition);
        $round = $c->beacon_round ? (int) $c->beacon_round : null;
        $roundTime = $round && $c->beacon_source === 'drand-quicknet' ? Engine\Drand::roundTime($round) : null;
        if ($drawIfDue && $c->status === 'closed' && $c->draw_method === Competition::METHOD_VERITY
            && ($roundTime === null || $roundTime <= now()->getTimestamp())) {
            try {
                $c = $this->draws->draw($c);
            } catch (Services\BeaconNotReady) {
                // not out yet by this server's clock: the next poll tries again
            } catch (\Throwable $e) {
                report($e); // e.g. drand unreachable: the scheduler keeps trying and alerts if it stays stuck
            }
            $c->refresh();
        }
        $drawn = in_array($c->status, ['drawn', 'finished'], true);
        $winners = $drawn
            ? array_values(Winner::query()->with('entry')->where('competition_id', $c->id)->where('type', 'main')->orderBy('position')->get()
                ->map(fn (Winner $w) => ['position' => (int) $w->position, 'ticket' => (int) $w->entry->number, 'owner_ref' => (string) $w->owner_ref, 'prize' => (string) $w->prize_name])
                ->all())
            : [];

        return [
            'competition' => $c->ref,
            'status' => $c->status,
            'draw_method' => (string) $c->draw_method,
            'beacon_round' => $round,
            'round_time' => $roundTime === null ? null : gmdate('Y-m-d\TH:i:s\Z', $roundTime),
            'seconds_to_round' => $roundTime === null ? null : max(0, $roundTime - now()->getTimestamp()),
            'drawn' => $drawn,
            'winners' => $winners,
            'verify_url' => rtrim((string) config('verity.verify_url'), '/').'/'.$c->ref,
        ];
    }

    /**
     * One installation for many operators (spec §19): every operator has its own database (its own competitions,
     * guards and audit chain); $runner switches between them for the scheduled commands and queued jobs, and
     * $configure returns an operator's own settings (config('verity') keys in dot notation), applied while that
     * operator is active. For web requests, the platform's tenancy middleware calls Tenancy::enter($key).
     *
     * @param  (callable(string): array<string, mixed>)|null  $configure
     */
    public function useTenants(?TenantRunner $runner, ?callable $configure = null): void
    {
        Tenancy::use($runner);
        Tenancy::configureUsing($configure);
    }

    /** Name or change an external draw's random number tool, until the close seals it (spec §16.2). */
    public function setExternalTool(Competition $competition, string $name, string $url, string $by = ''): Competition
    {
        return $this->draws->setExternalTool($competition, $name, $url, $by);
    }

    /**
     * Record an external draw's result (spec §16.2): the winning ticket the host drew on its livestream, from
     * the entry list close() sealed. On the audit chain with the livestream link and the entry fingerprint.
     */
    public function recordExternalResult(Competition|string $competition, int $ticket, string $livestreamUrl, string $by = ''): Competition
    {
        return $this->draws->recordExternal($this->competition($competition), $ticket, $livestreamUrl, $by);
    }

    /** A live competition with no entries at all: void, nothing is drawn. */
    public function void(Competition|string $competition, string $reason = 'no entries'): bool
    {
        return $this->draws->voidIfEmpty($this->competition($competition), $reason);
    }

    /** Move a live competition's closing time later, with a public reason (the only change to terms allowed). */
    public function extend(Competition|string $competition, \DateTimeInterface $until, string $reason): Competition
    {
        return $this->draws->extend($this->competition($competition), $until, $reason);
    }

    /**
     * Draw a closed competition now (verity:process-due does this as soon as its round is out).
     *
     * @throws Services\BeaconNotReady while the committed drand round isn't published yet
     */
    public function draw(Competition|string $competition): Competition
    {
        return $this->draws->draw($this->competition($competition));
    }

    /**
     * Forfeit an end-draw winner and schedule a redraw (protocol R2): the replacement is drawn from a drand
     * round still in the future, once it's out (verity:process-due). Null when no redraw is possible and the
     * prize was left unawarded instead. The host decides whether a winner is forfeited (claims, ID, approvals).
     */
    public function redraw(Winner $winner, string $reason, string $by = '', string $approvedBy = ''): ?Redraw
    {
        return $this->redraws->schedule($winner, $reason, $by, $approvedBy);
    }

    /** Forfeit an end-draw winner with no redraw: the prize is unawarded (draw.forfeited). */
    public function forfeit(Winner $winner, string $reason, string $by = '', string $approvedBy = ''): Winner
    {
        return $this->redraws->forfeit($winner, $reason, $by, $approvedBy);
    }

    /** Run a scheduled redraw now if its round is out (verity:process-due does this every minute). */
    public function runRedraw(Redraw $redraw): Redraw
    {
        return $this->redraws->run($redraw);
    }

    // ----- instant wins -----

    /**
     * Add instant prizes to a competition that is on sale (spec §17, VERITY-ADD-1). Only adds: the original table and
     * every ticket already sold stay exactly as they are. The excluded numbers (every ticket issued and every winning
     * number so far) and a drand round still in the future are committed first, on the audit chain; the new numbers
     * are drawn from that round once it's out, on numbers nobody holds. Waits up to $waitSeconds for the round; if it
     * isn't out by then the addition stays committed and verity:process-due seals it.
     *
     * @param  array<int, array<string, mixed>>  $prizes  name, quantity, value_pence (meta optional), in slot order
     */
    public function addInstantPrizes(Competition|string $competition, array $prizes, string $reason, string $by = '', int $waitSeconds = 30): InstantAddition
    {
        return $this->additions->add($this->competition($competition), $prizes, $reason, $by, $waitSeconds);
    }

    /** Seal a committed addition now if its round is out (verity:process-due does this every minute). */
    public function sealInstantAddition(InstantAddition $addition): InstantAddition
    {
        return $this->additions->seal($addition);
    }

    // ----- hunts (spec §18) -----

    /**
     * Seal a hunt board for a competition before any ticket is issued (VERITY-HUNT-1): a seed of its own fixes which
     * prize is behind each number 1 … N, N being the quantity of the $symbol instant prize. Only the seed's SHA-256,
     * the prize list and N are published until reveal().
     *
     * @param  array<int, array<string, mixed>>  $prizes  name, value_pence (meta optional), one per symbol
     */
    public function createHunt(Competition|string $competition, string $symbol, array $prizes, string $by = ''): Hunt
    {
        return $this->hunts->create($this->competition($competition), $symbol, $prizes, $by);
    }

    /**
     * The holder of the played symbol win on $ticket picks $number: the prize behind it is returned and recorded,
     * nothing else of the map. The host pays it.
     *
     * @return array{number:int, ticket:int, prize:int, name:string, value_pence:int, meta:mixed, owner_ref:string, pick:HuntPick}
     */
    public function pickHuntNumber(Competition|string $competition, int $number, int $ticket, ?string $claimRef = null, string $by = ''): array
    {
        return $this->hunts->pick($this->competition($competition), $number, $ticket, $claimRef, $by);
    }

    /**
     * Boosted instant wins (spec §22): for a set time the named instant prizes pay more, by a multiplier in basis
     * points (20000 = double) or a fixed amount added. Which tickets win never changes; tickets issued while the
     * boost runs are paid the boosted value. Announced on the audit chain before it starts; never edited or
     * withdrawn, and boosts on the same prize can't overlap. $startsAt null = straight away (the next second).
     *
     * @param  list<string>  $prizeKeys  instant prize keys (p1, p2 …)
     */
    public function boostInstantPrizes(Competition|string $competition, array $prizeKeys, ?int $multiplierBp, ?int $addPence, ?\DateTimeInterface $startsAt, \DateTimeInterface $endsAt, string $reason, string $by): object
    {
        return $this->boosts->boost($this->competition($competition), $prizeKeys, $multiplierBp, $addPence, $startsAt, $endsAt, $reason, $by);
    }

    /**
     * Prize Choice (spec §21): the options entrants rank (end prizes of the same name are one option), with how many
     * of each there are. Pass an order's ranking to addEntries as `ranking` (option numbers, best first).
     *
     * @return list<array{option: int, name: string, value_pence: int, quantity: int}>
     */
    public function prizeOptions(Competition|string $competition): array
    {
        $c = $this->competition($competition);
        if (! $c->prize_choice) {
            throw new VerityException("{$c->ref} doesn't offer a choice of prizes.");
        }

        return PrizeChoice::optionsOf($c);
    }

    /** Publish the hunt seed and so the whole map: once the competition is off sale and no more picks are due. */
    public function revealHunt(Competition|string $competition): Hunt
    {
        return $this->hunts->reveal($this->competition($competition));
    }

    public function hunt(Competition|string $competition): ?Hunt
    {
        return Hunt::query()->where('competition_id', $this->competition($competition)->id)->first();
    }

    /** @return array<string, mixed> */
    public function play(Entry|int $entry): array
    {
        $entry = $entry instanceof Entry ? $entry : Entry::query()->findOrFail($entry);
        InstantWins::assertPlayable($entry);

        return $this->instant->play($entry);
    }

    /** @return array<string, mixed>|null */
    public function playNext(Competition|string $competition, string $ownerRef): ?array
    {
        return $this->instant->playNext($this->competition($competition), $ownerRef);
    }

    /** @return array{entries: array<int, array<string, mixed>>, played: int, remaining: int} */
    public function playGroup(EntryGroup|string $group, int $max = InstantWins::BATCH): array
    {
        $group = $group instanceof EntryGroup ? $group : EntryGroup::query()->where('reference', $group)->orWhere('host_ref', $group)->firstOrFail();

        return $this->instant->playGroup($group, $max);
    }

    // ----- what is published -----

    /**
     * The public verification record (spec §7), with the competition's audit events. Return it as JSON from
     * the host's own route, or turn on the package's routes (VERITY_ROUTES). A draft has none.
     *
     * @return array<string, mixed>
     */
    public function verification(Competition|string $competition, bool $withAudit = true): array
    {
        $c = $this->competition($competition);
        if ($c->status === 'draft') {
            throw new VerityException("{$c->ref} isn't published yet.");
        }

        // A finished competition's record only changes with a new audit event (a forfeit, a redraw), a new
        // witness, an edit to the row (its public notice) or a new engine version: cache it under all four, so a
        // big draw's record (its whole entry list) isn't rebuilt for every visitor.
        $ttl = (int) config('verity.record_cache_seconds', 86400);
        if ($ttl <= 0 || ! in_array($c->status, ['drawn', 'carried', 'void'], true)) {
            return Verification::record($c, $withAudit);
        }
        $key = Tenancy::cacheKey('verity.record:'.$c->ref.':'.hash('sha256', implode('|', [
            (int) $withAudit,
            (int) AuditEvent::query()->where('competition_id', $c->id)->max('seq'),
            (int) DB::table('verity_close_witnesses')->where('competition_id', $c->id)->max('id'),
            (string) $c->getRawOriginal('updated_at'),
            CodeFingerprint::version(),
        ])));

        return Cache::remember($key, $ttl, fn () => Verification::record($c, $withAudit));
    }

    /**
     * Audit events as published (withheld fields nulled): one competition's, or the latest across all.
     *
     * @return array<int, array<string, mixed>>
     */
    public function auditEvents(Competition|string|null $competition = null, int $limit = 200): array
    {
        $q = AuditEvent::query()->orderByDesc('seq');
        if ($competition !== null) {
            $q->where('competition_id', $this->competition($competition)->id);
        }

        return PublicAudit::events($q->limit(max(1, min(1000, $limit)))->get()->sortBy('seq')->values());
    }

    /**
     * Which engine this site runs: the package version and the fingerprints of the engine and draw path
     * (compare with SOURCE-MANIFEST.txt at the reviewed tag).
     *
     * @return array{version:string, engine_sha256:string, draw_path_sha256:string}
     */
    public function fingerprint(): array
    {
        return ['version' => CodeFingerprint::version()] + CodeFingerprint::current();
    }

    /** The scheduler entries the engine needs (call from routes/console.php or the host's schedule). */
    public function schedule(Schedule $schedule): void
    {
        $schedule->command('verity:process-due')->everyMinute()->withoutOverlapping(10);
        $schedule->command('verity:verify-chain')->hourly();
        $schedule->command('verity:anchor --local')->hourlyAt(30);
        $schedule->command('verity:anchor')->dailyAt('03:15');
        $schedule->command('verity:check')->hourlyAt(45);
        $schedule->command('verity:invariants')->dailyAt('03:30');
    }
}
