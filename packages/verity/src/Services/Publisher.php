<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Events\CompetitionPublished;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Support\PrizeChoice;
use RaffleLabs\Verity\Support\PrizeFormula;

/**
 * Creates a competition, generates its secret seed, allocates the instant-win table from that seed
 * and publishes the commitment to the audit chain (spec §2).
 */
final class Publisher
{
    public const ALLOCATIONS = ['random', 'sequential', 'chosen'];

    public const METHODS = [Competition::METHOD_VERITY, Competition::METHOD_EXTERNAL];

    public const SEQUENTIAL_WITH_INSTANT = 'Sequential ticket allocation can\'t be used with instant-win prizes: '
        .'the next ticket number would be predictable, and so would who gets each instant win. Use random allocation (the default).';

    public const CHOSEN_WITH_INSTANT = 'Chosen ticket numbers can\'t be used with instant-win prizes: anyone who learned the prize table '
        .'could pick the winning numbers. Use random allocation (the default).';

    public function __construct(private Beacon $beacon) {}

    /**
     * @param  array<string, mixed>  $data  title, max_tickets, closes_at (required); ref, slug, ticket_price_pence, max_per_person,
     *                                      min_entries, carry_days, opens_at, publish_at, ticket_allocation, spec (not in production), meta
     * @param  array<int, array<string, mixed>>  $instantPrizes  name, quantity (required); value_pence, meta
     * @param  array<int, array<string, mixed>>  $endPrizes  1st, 2nd, 3rd … (winner_count = how many): name (required); value_pence, meta
     */
    public function publish(array $data, array $instantPrizes = [], array $endPrizes = [], bool $live = true): Competition
    {
        foreach (['title', 'max_tickets', 'closes_at'] as $k) {
            if (! isset($data[$k]) || $data[$k] === '') {
                throw new VerityException("A competition needs {$k}.");
            }
        }
        $data['closes_at'] = Carbon::parse($data['closes_at']);
        if ((int) $data['max_tickets'] < 1) {
            throw new VerityException('max_tickets must be at least 1.');
        }
        foreach ($instantPrizes as $p) {
            if ((int) ($p['quantity'] ?? 0) < 1 || trim((string) ($p['name'] ?? '')) === '') {
                throw new VerityException('Every instant prize needs a name and a quantity of at least 1.');
            }
        }
        foreach ($endPrizes as $i => $p) {
            if (trim((string) ($p['name'] ?? '')) === '') {
                throw new VerityException('Every end prize needs a name.');
            }
            // Spec §20: a growing prize. Its value at publish is the base; the close fixes the final value.
            if (isset($p['formula'])) {
                $endPrizes[$i]['formula'] = PrizeFormula::normalise((array) $p['formula']);
                $endPrizes[$i]['value_pence'] = $endPrizes[$i]['formula']['base_pence'];
            }
        }
        // Tests may ask for an older spec to prove old draws still verify; production always uses the current one.
        $spec = app()->isProduction() ? Specs::CURRENT : Specs::of($data['spec'] ?? Specs::CURRENT);
        // A minimum (spec §13.3) carries the entries into the next round if it isn't reached: only for drawn
        // competitions (an instant win already played can't be carried), and only under VERITY-3, whose entry
        // list records origins.
        if ((int) ($data['min_entries'] ?? 0) > 0) {
            if ($instantPrizes) {
                throw new VerityException('A minimum number of entries is for drawn competitions without instant wins.');
            }
            if (! $endPrizes) {
                throw new VerityException('A minimum number of entries needs at least one end prize.');
            }
            if (! Specs::hasOrigins($spec)) {
                throw new VerityException('A minimum number of entries needs VERITY-3 (carried entries record their origin).');
            }
            if ((int) $data['min_entries'] > (int) $data['max_tickets']) {
                throw new VerityException('The minimum can\'t be more than the number of tickets.');
            }
        }
        // Spec §16. External: one end prize, no carry-over (a carried round would need a second external draw
        // over a list Verity merged) and no instant wins (their table is revealed with the seed, at the draw).
        $method = (string) ($data['draw_method'] ?? Competition::METHOD_VERITY);
        if (! in_array($method, self::METHODS, true)) {
            throw new VerityException('draw_method is verity or external.');
        }
        if ($method === Competition::METHOD_EXTERNAL && (count($endPrizes) !== 1 || $instantPrizes || (int) ($data['min_entries'] ?? 0) > 0)) {
            throw new VerityException('An external draw is for one end prize, with no instant wins and no minimum.');
        }
        // Spec §16.2: the random number tool the host will pick with, named up front (changeable until the close).
        $tool = null;
        if ($method === Competition::METHOD_EXTERNAL) {
            $t = is_array($data['external_tool'] ?? null) ? $data['external_tool'] : [];
            if (trim((string) ($t['name'] ?? '')) === '' || trim((string) ($t['url'] ?? '')) === '') {
                throw new VerityException('An external draw names the random number tool it will use: external_tool, with a name and an https link.');
            }
            $tool = DrawService::externalTool((string) $t['name'], (string) $t['url']);
        }
        // Spec §21: Prize Choice. The end prizes are a pool of options (same name = same option); entrants rank
        // them, and each winner gets the best one left in their ranking. Not with prizes that grow or carry over,
        // nor an external draw (one prize).
        $choice = (bool) ($data['prize_choice'] ?? false);
        if ($choice) {
            if (count($endPrizes) < 2 || $method === Competition::METHOD_EXTERNAL || (int) ($data['min_entries'] ?? 0) > 0
                || array_filter($endPrizes, fn ($p) => isset($p['formula']))) {
                throw new VerityException('Prize Choice needs at least two end prizes, drawn by Verity, with no minimum and no growing prize.');
            }
            PrizeChoice::options(array_map(fn ($p) => ['name' => (string) $p['name'], 'value_pence' => (int) ($p['value_pence'] ?? 0)], array_values($endPrizes)));
        }
        $allocation = (string) ($data['ticket_allocation'] ?? 'random');
        if (! in_array($allocation, self::ALLOCATIONS, true)) {
            throw new VerityException('ticket_allocation is random, sequential or chosen.');
        }
        // Numbered in the order they come in, anyone who knows how many have sold (or watches) knows which
        // number the next buyer gets, so a published instant-win table would say when to buy (spec §9).
        if ($allocation === 'sequential' && $instantPrizes) {
            throw new VerityException(self::SEQUENTIAL_WITH_INSTANT);
        }
        // Chosen numbers (spec §9.1): fine for an end draw, where the number has no bearing on anyone's chance,
        // never with an instant-win table, whose winning numbers someone could pick.
        if ($allocation === 'chosen' && $instantPrizes) {
            throw new VerityException(self::CHOSEN_WITH_INSTANT);
        }
        $ref = (string) ($data['ref'] ?? config('verity.ref_prefix', 'VTY-').strtoupper(Str::random(6)));
        if (! preg_match('/^[A-Za-z0-9-]{1,60}$/', $ref)) {
            throw new VerityException('A competition ref is 1 to 60 letters, digits or "-".');
        }

        return DB::transaction(function () use ($data, $instantPrizes, $endPrizes, $live, $spec, $allocation, $ref, $method, $tool, $choice) {
            $seed = Verity::newServerSeed();
            $fields = array_intersect_key($data, array_flip(['title', 'slug', 'ticket_price_pence', 'max_tickets', 'max_per_person',
                'min_entries', 'carry_days', 'opens_at', 'publish_at', 'closes_at', 'public_notice', 'meta']));

            // Created as a draft so the instant-win table is written before the database guards lock
            // it (IntegrityGuards), then set live.
            $competition = Competition::create([
                'slug' => Str::slug((string) $data['title']).'-'.strtolower(Str::random(4)),
            ] + $fields + [
                'status' => 'draft',
                'ref' => $ref,
                'server_seed' => $seed,
                'commitment' => Verity::commitment($seed),
                'spec' => $spec, // verified under this spec forever (verity_comp_spec_fixed)
                'prize_choice' => $choice, // fixed once published (verity_comp_choice_fixed)
                // random: unsold numbers from the CSPRNG (EntryAllocator), so no ticket number says how many
                // entries there are. sequential: numbered in the order they come in.
                'ticket_allocation' => $allocation,
                'draw_method' => $method,
                'external_tool_name' => $tool['name'] ?? null,
                'external_tool_url' => $tool['url'] ?? null,
                'winner_count' => count($endPrizes),
                'opens_at' => $data['opens_at'] ?? now(),
            ]);

            $tableHash = $instantPrizes ? $this->allocate($competition, $seed, $instantPrizes) : null;
            foreach (array_values($endPrizes) as $i => $p) {
                $competition->endPrizes()->create([
                    'position' => $i + 1,
                    'name' => $p['name'],
                    'value_pence' => (int) ($p['value_pence'] ?? 0),
                    'meta' => $p['meta'] ?? null,
                    'formula' => $p['formula'] ?? null,
                ]);
            }
            $competition->refresh();
            $competition->update([
                'status' => $live && ! $competition->publish_at?->isFuture() ? 'live' : 'draft',
                // Drawn competitions: the drand round is fixed now, from the closing time (spec §4.2). An external
                // draw has no round (spec §16).
                'beacon_planned_round' => $competition->winner_count > 0 && $method === Competition::METHOD_VERITY ? $this->beacon->plannedRound($competition->closes_at) : null,
            ]);

            AuditLog::record('competition.published', [
                'competition' => $ref,
                'spec' => $competition->spec,
                'ticket_allocation' => $competition->ticket_allocation,
                'title' => $competition->title,
                'ticket_price_pence' => (int) $competition->ticket_price_pence,
                'max_tickets' => (int) $competition->max_tickets,
                'closes_at' => $competition->closes_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'commitment' => $competition->commitment,
                'instant_table_hash' => $tableHash,
                'beacon_planned_round' => $competition->beacon_planned_round,
                'instant_prizes' => $competition->instantPrizes()->get()->map(fn ($p) => ['key' => $p->key, 'name' => $p->name, 'quantity' => (int) $p->quantity])->all(),
                'winner_count' => (int) $competition->winner_count,
            ] + ($competition->min_entries ? ['min_entries' => (int) $competition->min_entries] : [])
              + ($method === Competition::METHOD_EXTERNAL ? ['draw_method' => $method, 'external_tool' => $tool] : [])
              + ($choice ? ['prize_choice' => ['spec' => PrizeChoice::SPEC, 'options' => PrizeChoice::optionsOf($competition)]] : [])
              + ($competition->winner_count > 0 ? [
                  'end_prizes' => $competition->endPrizes()->get()->map(fn ($p) => ['position' => (int) $p->position, 'name' => $p->name, 'value_pence' => (int) $p->value_pence]
                      + ($p->formula ? ['formula' => PrizeFormula::normalise($p->formula)] : []))->all(),
              ] : []), $competition);

            $published = $competition;
            DB::afterCommit(fn () => event(new CompetitionPublished($published->fresh() ?? $published)));

            return $competition->fresh(['instantPrizes', 'endPrizes']) ?? $competition;
        });
    }

    /**
     * A draft (nothing sold yet) goes live now: its seed, table and prizes were fixed when it was created.
     */
    public function goLive(Competition $competition, bool $scheduled = false): Competition
    {
        return DB::transaction(function () use ($competition, $scheduled) {
            $c = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if ($c->status !== 'draft') {
                throw new VerityException("{$c->ref} is {$c->status}, not a draft.");
            }
            if (! $c->closes_at->isFuture()) {
                throw new VerityException("{$c->ref}'s closing time has passed.");
            }
            $c->update(['status' => 'live', 'opens_at' => now()]);
            AuditLog::record('competition.status', ['competition' => $c->ref, 'from' => 'draft', 'to' => 'live', 'scheduled' => $scheduled], $c);
            DB::afterCommit(fn () => event(new CompetitionPublished($c)));

            return $c;
        });
    }

    /**
     * Create the prize rows and the instant-win table; returns the table hash.
     *
     * @param  array<int, array<string, mixed>>  $instantPrizes
     */
    private function allocate(Competition $competition, string $seed, array $instantPrizes): string
    {
        $spec = [];
        foreach (array_values($instantPrizes) as $i => $p) {
            $prize = $competition->instantPrizes()->create([
                'key' => 'p'.($i + 1),
                'name' => $p['name'],
                'value_pence' => (int) ($p['value_pence'] ?? 0),
                'quantity' => (int) $p['quantity'],
                'sort' => $i,
                'meta' => $p['meta'] ?? null,
            ]);
            $spec[] = ['prize' => $prize->key, 'quantity' => (int) $prize->quantity, 'id' => $prize->id];
        }

        $table = Specs::allocate($competition->spec, $competition->ref, $seed, (int) $competition->max_tickets, $spec);
        $ids = collect($spec)->pluck('id', 'prize');
        foreach (array_chunk($table, 500) as $chunk) {
            DB::table('verity_instant_tickets')->insert(array_map(fn ($r) => [
                'competition_id' => $competition->id,
                'instant_prize_id' => $ids[$r['prize']],
                'ticket_number' => $r['ticket'],
                'slot' => $r['slot'],
            ], $chunk));
        }
        $tableHash = Specs::tableHash($competition->spec, $competition->ref, $table, (int) $competition->max_tickets);
        $competition->update(['instant_table_hash' => $tableHash]);

        return $tableHash;
    }
}
