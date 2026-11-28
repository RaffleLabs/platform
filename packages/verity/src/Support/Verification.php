<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Hunt;
use RaffleLabs\Verity\Models\InstantAddition;
use RaffleLabs\Verity\Models\Redraw;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Services\Hunts;
use RaffleLabs\Verity\Services\InstantBoosts;

/**
 * The public verification record of one competition (spec §7): everything the browser, Python and PHP
 * verifiers need to re-run it, and nothing secret before its time. The server seed and the instant-win
 * table appear only once drawn; the entry list once drawn (or carried, when it is never drawn); counts
 * once closed. A draft has no record.
 *
 * This is the shape resources/js/verify-record.js and verifiers/python read. Add `audit` (the
 * competition's events, PublicAudit::events) to let them check the record against the chain.
 */
final class Verification
{
    public static function iso(?\DateTimeInterface $date): ?string
    {
        return $date ? Carbon::instance($date)->utc()->format('Y-m-d\TH:i:s\Z') : null;
    }

    /** @return array<string, mixed> */
    public static function record(Competition $c, bool $withAudit = true): array
    {
        $drawn = $c->status === 'drawn';
        // A competition carried over below its minimum publishes its frozen list straight away: it's never
        // drawn (no seed to keep back), and the next round's carried entries are checked against it.
        $carried = $c->status === 'carried';

        $record = [
            'competition' => self::card($c),
            'verity' => self::verity($c),
            'entries' => $drawn || $carried ? app(DrawService::class)->entries($c) : null,
            // Spec §13.4: the competitions whose entries were carried into this one.
            'carried_in' => Competition::query()->where('carried_into', $c->id)->orderBy('closes_at')->get()
                ->map(fn (Competition $p) => ['ref' => $p->ref, 'slug' => $p->slug, 'title' => $p->title, 'entries_hash' => $p->entries_hash,
                    'entries_count' => (int) $p->entries_count, 'min_entries' => (int) $p->min_entries, 'complete' => (bool) $p->carry_done_at])->values()->all(),
            'carried_to' => $carried ? self::carriedTo($c) : null,
            // The table fixed at publish (§6). Prizes added later are in instant_additions (§17), never here.
            'instant_prizes' => $c->instantPrizes()->whereNull('addition_id')->get()->map(fn ($p) => ['prize' => $p->key, 'name' => $p->name, 'quantity' => (int) $p->quantity])->values()->all(),
            'instant_table' => $drawn && $c->instant_table_hash
                ? DB::table('verity_instant_tickets')->join('verity_instant_prizes as p', 'p.id', '=', 'verity_instant_tickets.instant_prize_id')
                    ->where('verity_instant_tickets.competition_id', $c->id)->whereNull('verity_instant_tickets.addition_id')->orderBy('ticket_number')
                    ->get(['ticket_number', 'p.key'])->map(fn ($r) => ['ticket' => (int) $r->ticket_number, 'prize' => (string) $r->key])->values()->all()
                : null,
            'instant_additions' => self::additions($c),
            // Spec §22: boosts announced on this competition's instant prizes.
            'instant_boosts' => InstantBoosts::forRecord($c),
            'hunt' => self::hunt($c),
            // The main draw's own output, positions 1 … winner_count: an R2 replacement is in redraws.
            'winning_tickets' => ! $drawn ? [] : DB::table('verity_winners')->join('verity_entries', 'verity_entries.id', '=', 'verity_winners.entry_id')
                ->where('verity_winners.competition_id', $c->id)->where('verity_winners.type', 'main')->whereNull('verity_winners.redraw_id')
                ->orderBy('verity_winners.position')->pluck('verity_entries.number')->map(fn ($n) => (int) $n)->values()->all(),
            'redraws' => $drawn ? self::redraws($c) : [],
            // Every redraw since this time is protocol R2: a draw.redrawn with no protocol after it is a downgrade.
            'redraw_r2_since' => DB::table('verity_markers')->where('key', 'redraw_r2_since')->value('value'),
            'forfeits' => $drawn ? self::forfeits($c) : [],
            'notice' => $c->public_notice,
            // Independent witnesses of the close (threat model G-8): an RFC 3161 timestamp (token = the TSA's
            // signed reply, base64; check it with openssl ts -verify) and/or the emailed close record.
            'close_witnesses' => self::witnesses($c->id, null),
            'drand' => [
                'chain_hash' => Drand::CHAIN_HASH,
                'base_url' => config('verity.drand.base_url'),
                'public_key' => Drand::PUBLIC_KEY,
                'genesis_time' => Drand::GENESIS_TIME,
                'period' => Drand::PERIOD,
                // How the round is chosen (spec §4.2–4.3), so a verifier can recompute the planned round.
                'close_delay_seconds' => max(0, (int) config('verity.drand.close_delay_seconds')),
                'commit_ahead_seconds' => max(3, (int) config('verity.drand.commit_ahead_seconds')),
            ],
            'engine' => ['version' => CodeFingerprint::version()] + CodeFingerprint::current(),
        ];
        if ($withAudit) {
            $record['audit'] = PublicAudit::events(AuditEvent::query()->where('competition_id', $c->id)->orderBy('seq')->get());
        }

        return $record;
    }

    /** @return array<string, mixed> */
    public static function card(Competition $c): array
    {
        $closed = in_array($c->status, ['closed', 'drawn', 'carried', 'void'], true);

        return [
            'ref' => $c->ref,
            'slug' => $c->slug,
            'title' => $c->title,
            'status' => $c->status,
            'ticket_price_pence' => (int) $c->ticket_price_pence,
            'winner_count' => (int) $c->winner_count,
            'closes_at' => self::iso($c->closes_at),
            'drawn_at' => self::iso($c->drawn_at),
            // Spec §20: a growing prize shows its formula, and its value is the base until the close fixes it.
            'end_prizes' => $c->endPrizes()->get()->map(fn ($p) => ['position' => (int) $p->position, 'name' => $p->name, 'value_pence' => PrizeFormula::current($c, $p)]
                + ($p->formula ? ['formula' => PrizeFormula::normalise($p->formula)] : []))->values()->all(),
            'minimum' => $c->min_entries ? ['min' => (int) $c->min_entries] + ($closed ? ['entries' => (int) $c->entries_count] : []) : null,
        ] + ($closed ? ['max_tickets' => (int) $c->max_tickets, 'tickets_sold' => (int) $c->tickets_sold] : []); // counts once closed only
    }

    /** @return array<string, mixed> */
    public static function verity(Competition $c): array
    {
        return [
            'spec' => Specs::of($c->spec),
            'ticket_allocation' => $c->ticket_allocation,
            'commitment' => $c->commitment,
            // Published with the seed once drawn (LEAK-1: the hash isn't salted).
            'instant_table_hash' => $c->status === 'drawn' ? $c->instant_table_hash : null,
            'entries_hash' => $c->entries_hash,
            'entries_count' => $c->entries_count,
            'closed_at' => self::iso($c->closed_at),
            'closed_late_seconds' => DrawService::closedLateSeconds($c),
            'beacon_source' => $c->beacon_source,
            'beacon_planned_round' => $c->beacon_planned_round === null ? null : (int) $c->beacon_planned_round,
            'beacon_round' => $c->beacon_round === null ? null : (int) $c->beacon_round,
            'beacon_late' => (bool) $c->beacon_late,
            'drand_latest_round' => $c->entries_hash ? (DrawService::closeRecord($c)?->payload['drand_latest_round'] ?? null) : null,
            // Local demo randomness is generated at close; only shown once drawn.
            'beacon_randomness' => $c->beacon_source === 'local-demo' && $c->status !== 'drawn' ? null : $c->beacon_randomness,
            'beacon_signature' => $c->beacon_signature,
            'draw_seed' => $c->draw_seed,
            'revealed_seed' => $c->revealed_seed,
            'winner_count' => (int) $c->winner_count,
            'min_entries' => $c->min_entries ? (int) $c->min_entries : null,
        ] + self::method($c) + self::choice($c);
    }

    /**
     * Spec §21: the options, and once drawn each winner's ranking (from their order) and the option they got.
     *
     * @return array<string, mixed>
     */
    public static function choice(Competition $c): array
    {
        if (! $c->prize_choice) {
            return [];
        }
        $done = $c->status === 'drawn'
            ? AuditEvent::query()->where('competition_id', $c->id)->where('type', 'draw.completed')->orderBy('seq')->first()
            : null;
        $allocation = $done ? array_values((array) ($done->payload['prize_allocation'] ?? [])) : null;

        return ['prize_choice' => [
            'spec' => PrizeChoice::SPEC,
            'options' => PrizeChoice::optionsOf($c),
            'allocations' => $allocation === null ? null : array_map(function ($a) use ($c) {
                $group = DB::table('verity_entries as e')->join('verity_entry_groups as g', 'g.id', '=', 'e.entry_group_id')
                    ->where('e.competition_id', $c->id)->where('e.number', (int) $a['ticket'])->value('g.ranking');

                return ['position' => (int) $a['position'], 'ticket' => (int) $a['ticket'], 'option' => (int) $a['option'],
                    'ranking' => array_values(array_map('intval', $group ? (json_decode((string) $group, true) ?: []) : []))];
            }, $allocation),
        ]];
    }

    /**
     * Spec §16: how it was drawn, when not the default. draw_now: closed with "close & draw now" (the first
     * round safely after the close, not the planned one). external: the host drew on a livestream from the
     * sealed list; the link and who recorded it come from its draw.completed event.
     *
     * @return array<string, mixed>
     */
    public static function method(Competition $c): array
    {
        $out = [];
        if ($c->entries_hash && (DrawService::closeRecord($c)?->payload['draw_now'] ?? false)) {
            $out['draw_now'] = true;
        }
        if ($c->isExternalDraw()) {
            $out['draw_method'] = Competition::METHOD_EXTERNAL;
            $done = $c->status === 'drawn'
                ? AuditEvent::query()->where('competition_id', $c->id)->where('type', 'draw.completed')->orderBy('seq')->first()
                : null;
            $close = $c->entries_hash ? DrawService::closeRecord($c)?->payload : null;
            $out['external'] = [
                // The random number tool: as sealed at the close (or, before it, as currently named).
                'tool' => isset($close['external_tool']) ? ['name' => $close['external_tool']['name'] ?? null, 'url' => $close['external_tool']['url'] ?? null] : $c->externalTool(), // {name, url}, whatever order the database keeps
                'seal' => $close['external_seal'] ?? null,
                'livestream_url' => $done->payload['livestream_url'] ?? null,
                'recorded_by' => $done->payload['recorded_by'] ?? null,
                'recorded_at' => $done?->occurred_at,
            ];
        }

        return $out;
    }

    /**
     * Instant prizes added after publish (spec §17), oldest first. Each addition's prizes, numbers and drand round are
     * public at once; the numbers it left out (issued tickets plus the winning numbers so far, which include the secret
     * original table) and the window are published once the competition is drawn, with the original table.
     *
     * @return list<array<string, mixed>>
     */
    public static function additions(Competition $c): array
    {
        $drawn = $c->status === 'drawn';

        return InstantAddition::query()->where('competition_id', $c->id)->orderBy('number')->get()->map(function (InstantAddition $a) use ($drawn) {
            $sealed = $a->status === 'sealed';

            return [
                'addition' => (int) $a->number, 'status' => $a->status, 'spec' => InstantAdditionTable::SPEC, 'reason' => $a->reason,
                'committed_at' => self::iso($a->committed_at), 'sealed_at' => self::iso($a->sealed_at),
                'prizes' => array_map(fn ($p) => ['prize' => $p['key'], 'name' => $p['name'], 'quantity' => (int) $p['quantity'], 'value_pence' => (int) $p['value_pence']], $a->prizes),
                'max_tickets' => (int) $a->max_tickets,
                'excluded_count' => (int) $a->excluded_count, 'excluded_hash' => $a->excluded_hash, 'excluded_numbers' => $drawn ? $a->excluded() : null,
                'window_count' => $sealed ? (int) $a->window_count : null, 'window_hash' => $sealed ? $a->window_hash : null,
                'window_numbers' => $drawn && $sealed ? $a->window() : null,
                'beacon_source' => $a->beacon_source, 'beacon_round' => $a->beacon_round, 'drand_latest_round' => $a->drand_latest_round,
                'beacon_randomness' => $sealed ? $a->beacon_randomness : null, 'beacon_signature' => $sealed ? $a->beacon_signature : null,
                'table' => $sealed ? $a->tickets()->join('verity_instant_prizes as p', 'p.id', '=', 'verity_instant_tickets.instant_prize_id')
                    ->orderBy('verity_instant_tickets.ticket_number')->get(['verity_instant_tickets.ticket_number', 'p.key'])
                    ->map(fn ($r) => ['ticket' => (int) $r->ticket_number, 'prize' => (string) $r->key])->values()->all() : [],
                'table_hash' => $a->table_hash,
            ];
        })->values()->all();
    }

    /**
     * The hunt board (spec §18), if the competition has one: its commitment, prize list and every pick at once; the seed
     * and the whole map only once it's revealed. A pick shows the prize behind its number and nothing else of the map.
     *
     * @return array<string, mixed>|null
     */
    public static function hunt(Competition $c): ?array
    {
        if (! Schema::hasTable('verity_hunts')) {
            return null;
        }
        $h = Hunt::query()->where('competition_id', $c->id)->first();
        if (! $h) {
            return null;
        }
        $revealed = $h->revealed_seed !== null;

        return [
            'spec' => HuntMap::SPEC, 'symbol' => $h->symbol_key, 'symbol_name' => $h->symbol_name, 'size' => (int) $h->size,
            'prizes' => Hunts::listed($h->prizes), 'prizes_hash' => $h->prizes_hash,
            'commitment' => $h->commitment, 'committed_at' => self::iso($h->committed_at),
            'picks' => $h->picks()->orderBy('number')->get()->map(fn ($p) => ['number' => (int) $p->number, 'ticket' => (int) $p->ticket_number,
                'prize' => (int) $p->prize, 'picked_at' => self::iso($p->picked_at)])->values()->all(),
            'revealed_at' => self::iso($h->revealed_at),
            'seed' => $revealed ? $h->revealed_seed : null,
            'map' => $revealed ? HuntMap::map((string) $h->revealed_seed, $c->ref, (int) $h->size) : null,
        ];
    }

    /** @return array<string, mixed> where a carried competition's entries went (spec §13.3) */
    public static function carriedTo(Competition $c): array
    {
        $to = $c->carried_into ? Competition::query()->find($c->carried_into) : null;
        $ref = $to ? $to->ref : (AuditEvent::query()->where('competition_id', $c->id)->where('type', 'competition.carried')->orderByDesc('seq')->first()?->payload['carried_to'] ?? null);

        return [
            'ref' => $ref,
            'slug' => $to?->slug,
            'title' => $to?->title,
            'closes_at' => self::iso($to?->closes_at),
            'entries' => (int) $c->entries_count,
            'min' => (int) $c->min_entries,
            'done' => (bool) $c->carry_done_at,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function forfeits(Competition $c): array
    {
        return DB::table('verity_winners')->join('verity_entries', 'verity_entries.id', '=', 'verity_winners.entry_id')
            ->where('verity_winners.competition_id', $c->id)->where('verity_winners.type', 'main')->where('verity_winners.status', 'forfeited')
            ->whereNotExists(fn ($q) => $q->from('verity_redraws')->whereColumn('verity_redraws.forfeited_winner_id', 'verity_winners.id'))
            ->orderBy('verity_winners.position')->get(['verity_winners.position', 'verity_entries.number', 'verity_winners.prize_value_pence'])
            ->map(fn ($w) => ['position' => (int) $w->position, 'ticket' => (int) $w->number, 'amount_pence' => (int) $w->prize_value_pence])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    public static function witnesses(int $competitionId, ?int $redrawId): array
    {
        return DB::table('verity_close_witnesses')->where('competition_id', $competitionId)
            ->when($redrawId === null, fn ($q) => $q->whereNull('redraw_id'), fn ($q) => $q->where('redraw_id', $redrawId))->orderBy('id')
            ->get(['kind', 'ok', 'imprint', 'witnessed_at', 'token'])
            ->map(fn ($w) => ['kind' => $w->kind, 'ok' => (bool) $w->ok, 'imprint' => $w->imprint,
                'witnessed_at' => $w->witnessed_at ? Carbon::parse($w->witnessed_at, 'UTC')->format('Y-m-d\TH:i:s\Z') : null,
                'token' => $w->kind === 'rfc3161' ? $w->token : null])->values()->all();
    }

    /**
     * The record's redraws[] (spec §5.6.3). A scheduled R2 redraw shows what the forfeit committed to (its
     * round and when that's out); its randomness and result only once drawn.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function redraws(Competition $c): array
    {
        return Redraw::query()->where('competition_id', $c->id)->orderBy('number')->get()->map(function (Redraw $r) use ($c) {
            $row = ['redraw' => (int) $r->number, 'protocol' => $r->protocol, 'status' => $r->status,
                'forfeited_ticket' => (int) $r->forfeited_ticket, 'position' => (int) $r->position];
            if ($r->protocol === RedrawR2::LEGACY) {
                return $row + ['winning_ticket' => (int) $r->winning_ticket];
            }
            $row += [
                'forfeit_seq' => (int) $r->forfeit_seq,
                'forfeit_hash' => $r->forfeit_hash,
                'eligible_count' => (int) $r->eligible_count,
                'eligible_hash' => $r->eligible_hash,
                'scheduled_at' => self::iso($r->scheduled_at),
                'schedule_seq' => (int) $r->schedule_seq,
                'beacon_source' => $r->beacon_source,
                'beacon_planned_round' => $r->beacon_planned_round === null ? null : (int) $r->beacon_planned_round,
                'beacon_round' => $r->beacon_round === null ? null : (int) $r->beacon_round,
                'beacon_late' => (bool) $r->beacon_late,
                'round_time' => $r->beacon_round ? gmdate('Y-m-d\TH:i:s\Z', Drand::roundTime((int) $r->beacon_round)) : null,
                'witnesses' => self::witnesses($c->id, (int) $r->id),
            ] + ($r->drand_latest_round !== null ? ['drand_latest_round' => (int) $r->drand_latest_round, 'ms_since_latest' => (int) $r->ms_since_latest] : []);
            if ($r->isDone()) {
                $row += [
                    'beacon_randomness' => $r->beacon_randomness,
                    'beacon_signature' => $r->beacon_signature,
                    'redraw_seed' => $r->redraw_seed,
                    'index' => (int) $r->pick_index,
                    'winning_ticket' => (int) $r->winning_ticket,
                    'drawn_at' => self::iso($r->drawn_at),
                ] + ($r->ran_late_seconds !== null ? ['ran_late_seconds' => (int) $r->ran_late_seconds] : []);
            }

            return $row;
        })->values()->all();
    }
}
