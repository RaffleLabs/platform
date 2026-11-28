<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Engine\VerityThree;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Redraw;
use RaffleLabs\Verity\Services\DrawService;

/**
 * Re-runs one drawn competition from what's stored, as the public verifiers do: the seed against the
 * commitment published at launch, the instant-win table (stored, and re-allocated from the revealed
 * seed) against its hash, the frozen entry list against the hash taken at close, the drand round's BLS
 * signature (optional, about a second each), and the engine's winners against the winners table.
 * Used by verity:invariants.
 */
final class DrawReverify
{
    /** @return array<int, string> what doesn't match (empty = the draw re-verifies) */
    public static function problems(Competition $c, bool $checkBls = false): array
    {
        $seed = (string) $c->revealed_seed;
        if ($seed === '' || ! hash_equals((string) $c->commitment, Verity::commitment($seed))) {
            return ['the revealed seed doesn\'t match the commitment published at launch.'];
        }
        $problems = [];
        if ($c->instant_table_hash) {
            $spec = DB::table('verity_instant_prizes')->where('competition_id', $c->id)->orderBy('id')->get(['key', 'quantity'])
                ->map(fn ($p) => ['prize' => (string) $p->key, 'quantity' => (int) $p->quantity])->all();
            $again = Specs::allocate($c->spec, $c->ref, $seed, (int) $c->max_tickets, $spec);
            if (self::storedTableHash($c) !== $c->instant_table_hash || Specs::tableHash($c->spec, $c->ref, $again, (int) $c->max_tickets) !== $c->instant_table_hash) {
                $problems[] = 'the instant-win table doesn\'t match its published hash.';
            }
        }
        DrawService::makeRoom($c);
        $entries = app(DrawService::class)->entries($c);
        if (Specs::entriesHash($c->spec, $c->ref, $entries) !== $c->entries_hash || count($entries) !== (int) $c->entries_count) {
            $problems[] = 'the entry list doesn\'t match the hash frozen at close.';

            return $problems;
        }
        if ((int) $c->winner_count === 0) {
            return $problems; // instant wins only: no end draw
        }
        // Spec §16.2: drawn outside Verity. The winner must be a ticket from the sealed list, the result on
        // the chain must match, and the redraw seed must come from the list and the ticket.
        if ($c->isExternalDraw()) {
            return [...$problems, ...self::externalProblems($c, $entries)];
        }
        // Spec §16.1: "close & draw now" commits to the first round safely after the close, not the planned one.
        $drawNow = (bool) (DrawService::closeRecord($c)?->payload['draw_now'] ?? false);
        // The planned drand round is fixed at publish and changed only by an audited extension (spec §4.2):
        // the stored one must be the latest on the chain, and an on-time close must use it.
        if ($c->beacon_source === 'drand-quicknet') {
            $planned = AuditEvent::query()->where('competition_id', $c->id)
                ->whereIn('type', ['competition.published', 'competition.extended', 'competition.updated'])
                ->orderByDesc('seq')->get(['payload'])->map(fn ($e) => $e->payload['beacon_planned_round'] ?? null)->filter()->first();
            if ($planned !== null && ((int) $planned !== (int) $c->beacon_planned_round || (! $c->beacon_late && ! $drawNow && (int) $c->beacon_round !== (int) $planned))) {
                $problems[] = "the planned drand round ({$c->beacon_planned_round}) or the round used ({$c->beacon_round}) isn't the one on the audit chain ({$planned}).";
            }
            $ahead = max(3, (int) config('verity.drand.commit_ahead_seconds'));
            if ($drawNow && (! $c->closed_at || Drand::roundTime((int) $c->beacon_round) > $c->closed_at->getTimestamp() + $ahead + 30)) {
                $problems[] = "close & draw now committed to round {$c->beacon_round}, later than the next round after the close.";
            }
        }
        // An independent timestamp of the close (G-8) must be from before the drand round was published.
        if ($c->beacon_source === 'drand-quicknet' && $c->beacon_round) {
            foreach (DB::table('verity_close_witnesses')->where('competition_id', $c->id)->whereNull('redraw_id')->where('kind', 'rfc3161')->where('ok', true)->pluck('witnessed_at') as $at) {
                if (Carbon::parse($at, 'UTC')->getTimestamp() >= Drand::roundTime((int) $c->beacon_round)) {
                    $problems[] = "the close was timestamped at {$at}, after drand round {$c->beacon_round} was published.";
                }
            }
        }
        if ($checkBls && $c->beacon_source === 'drand-quicknet' && Drand::available()) {
            $round = Drand::verifyRound((int) $c->beacon_round, (string) $c->beacon_randomness, (string) $c->beacon_signature);
            if (! $round['valid']) {
                $problems[] = "drand round {$c->beacon_round}: {$round['reason']}";
            }
        }
        $r = Specs::run($c->spec, $c->ref, $seed, $entries, (string) $c->beacon_randomness, (int) $c->winner_count);
        $stored = DB::table('verity_winners')->join('verity_entries', 'verity_entries.id', '=', 'verity_winners.entry_id')
            ->where('verity_winners.competition_id', $c->id)->where('verity_winners.type', 'main')->whereNull('verity_winners.redraw_id')->orderBy('verity_winners.position')
            ->pluck('verity_entries.number', 'verity_winners.position')->map(fn ($n) => (int) $n)->all();
        $engine = array_column($r['winners'], 'ticket', 'position');
        if ($r['draw_seed'] !== $c->draw_seed || $engine !== $stored) {
            $problems[] = 're-running the draw gives different winners from the winners table.';
        }

        return [...$problems, ...self::carryProblems($c, $entries), ...self::redrawProblems($c, $entries, array_values($engine), $checkBls)];
    }

    /**
     * Spec §16.2: an external draw's winner, result record and redraw seed.
     *
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>  $entries
     * @return array<int, string>
     */
    private static function externalProblems(Competition $c, array $entries): array
    {
        $problems = [];
        $stored = DB::table('verity_winners')->join('verity_entries', 'verity_entries.id', '=', 'verity_winners.entry_id')
            ->where('verity_winners.competition_id', $c->id)->where('verity_winners.type', 'main')->whereNull('verity_winners.redraw_id')
            ->pluck('verity_entries.number')->map(fn ($n) => (int) $n)->values()->all();
        $done = AuditEvent::query()->where('competition_id', $c->id)->where('type', 'draw.completed')->orderBy('seq')->first();
        $ticket = $stored[0] ?? null;
        if (count($stored) !== 1 || ! in_array($ticket, array_map('intval', array_column($entries, 'ticket')), true)) {
            $problems[] = 'an external draw needs exactly one winner, from the sealed entry list.';
        }
        if (! $done || ($done->payload['method'] ?? null) !== Competition::METHOD_EXTERNAL || array_map('intval', (array) ($done->payload['winning_tickets'] ?? [])) !== $stored
            || ($done->payload['entries_hash'] ?? null) !== $c->entries_hash) {
            $problems[] = 'the external result on the audit chain doesn\'t match the winners table.';
        }
        $close = DrawService::closeRecord($c)->payload ?? [];
        $tool = (array) ($close['external_tool'] ?? []);
        $seal = DrawService::externalSeal($c->ref, (string) $c->entries_hash, (string) ($tool['name'] ?? ''), (string) ($tool['url'] ?? ''));
        if ($tool === [] || ($close['external_seal'] ?? null) !== $seal || ($done?->payload['external_seal'] ?? null) !== $seal) {
            $problems[] = 'the random number tool sealed at the close doesn\'t match the seal on the result.';
        }
        if ($ticket !== null && $c->draw_seed !== DrawService::externalDrawSeed($c->ref, (string) $c->entries_hash, $ticket)) {
            $problems[] = 'the external draw\'s redraw seed doesn\'t match the sealed list and the winning ticket.';
        }

        return [...$problems, ...self::redrawProblems($c, $entries, $stored, false)];
    }

    /**
     * Spec §13.4: every competition whose entries were carried into this one, checked against its own
     * frozen list (and its hash on the audit chain): each of its entries is here once, with the same
     * owner and origin.
     *
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>|null  $entries
     * @return array<int, string>
     */
    public static function carryProblems(Competition $c, ?array $entries = null): array
    {
        $from = Competition::query()->where('carried_into', $c->id)->whereNotNull('carry_done_at')->orderBy('id')->get();
        if ($from->isEmpty()) {
            return [];
        }
        $entries ??= app(DrawService::class)->entries($c);
        $problems = [];
        foreach ($from as $p) {
            $list = app(DrawService::class)->entries($p);
            $recorded = AuditEvent::query()->where('competition_id', $p->id)->where('type', 'competition.carried')->orderByDesc('seq')->first()?->payload;
            if (Specs::entriesHash($p->spec, $p->ref, $list) !== $p->entries_hash || ($recorded['entries_hash'] ?? null) !== $p->entries_hash) {
                $problems[] = "{$p->ref}'s entry list doesn't match the hash frozen when it was carried over.";

                continue;
            }
            if ($why = VerityThree::carryProblem($p->ref, $list, $c->ref, $entries)) {
                $problems[] = "the entries carried from {$p->ref}: {$why}.";
            }
        }

        return $problems;
    }

    /**
     * R2 redraws (spec §5.6.3), re-run from what's stored and checked against the audit chain: the
     * forfeit record they're bound to, the eligible list, a round still in the future at the schedule,
     * any timestamp of the schedule before the round, and the replacement.
     *
     * @param  array<int, array{ticket:int, owner:string, origin?:string, from?:string}>  $entries
     * @param  array<int, int>  $drawn  the main draw's winning tickets
     * @return array<int, string>
     */
    public static function redrawProblems(Competition $c, array $entries, array $drawn, bool $checkBls = false): array
    {
        $problems = [];
        $won = $drawn;
        $forfeited = [];
        foreach (Redraw::query()->where('competition_id', $c->id)->orderBy('number')->get() as $r) {
            $n = (int) $r->number;
            if ($r->protocol !== RedrawR2::PROTOCOL) {
                $forfeited[] = (int) $r->forfeited_ticket;

                continue; // R1: part of the main draw's positions
            }
            $forfeit = AuditEvent::query()->where('seq', $r->forfeit_seq)->first();
            $scheduled = AuditEvent::query()->where('seq', $r->schedule_seq)->first();
            $sp = $scheduled ? $scheduled->payload : [];
            $scheduledAt = $scheduled ? Carbon::parse($scheduled->occurred_at)->getTimestamp() : null;
            if (! $forfeit || $forfeit->type !== 'draw.winner_forfeited' || (int) $forfeit->competition_id !== (int) $c->id || $forfeit->hash !== $r->forfeit_hash
                || (int) ($forfeit->payload['redraw'] ?? 0) !== $n || (int) ($forfeit->payload['forfeited_ticket'] ?? 0) !== (int) $r->forfeited_ticket || ! in_array((int) $r->forfeited_ticket, $won, true)
                || in_array((int) $r->forfeited_ticket, $forfeited, true)) {
                $problems[] = "redraw {$n}: its forfeit isn't the one on the audit chain.";
            }
            if (! $scheduled || $scheduled->type !== 'draw.redraw_scheduled' || (int) $scheduled->competition_id !== (int) $c->id || (int) ($sp['redraw'] ?? 0) !== $n
                || ($sp['forfeit_hash'] ?? null) !== $r->forfeit_hash || ($sp['eligible_hash'] ?? null) !== $r->eligible_hash
                || (int) ($sp['beacon_round'] ?? 0) !== (int) $r->beacon_round || ($sp['beacon_source'] ?? null) !== $r->beacon_source) {
                $problems[] = "redraw {$n}: its schedule isn't the one on the audit chain.";
            }
            $forfeited[] = (int) $r->forfeited_ticket;
            $eligible = RedrawR2::eligible($entries, $won);
            if (RedrawR2::eligibleHash($c->ref, $n, $eligible) !== $r->eligible_hash || count($eligible) !== (int) $r->eligible_count) {
                $problems[] = "redraw {$n}: the eligible list doesn't match the one frozen at the forfeit.";
            }
            if ($r->beacon_source === 'drand-quicknet') {
                // The rule re-run from the chain: the schedule's time, margins and drand's latest round (§5.6.1).
                $at = Carbon::parse($sp['scheduled_at'] ?? $r->scheduled_at)->getTimestamp();
                $rule = RedrawR2::round($at, (int) ($sp['close_delay_seconds'] ?? -1), (int) ($sp['commit_ahead_seconds'] ?? -1),
                    isset($sp['drand_latest_round']) ? (int) $sp['drand_latest_round'] : null, ((int) ($sp['ms_since_latest'] ?? 0)) / 1000);
                $round = (int) $r->beacon_round;
                if (! isset($sp['close_delay_seconds'], $sp['commit_ahead_seconds']) || (int) $sp['close_delay_seconds'] < 60
                    || (int) $r->beacon_planned_round !== $rule['planned'] || $round !== $rule['round'] || (bool) $r->beacon_late !== $rule['late']
                    || ($r->drand_latest_round !== null && $round <= (int) $r->drand_latest_round)
                    || $scheduledAt === null || Drand::roundTime($round) <= $scheduledAt) {
                    $problems[] = "redraw {$n}: drand round {$round} wasn't safely in the future when the forfeit was recorded.";
                }
                foreach (DB::table('verity_close_witnesses')->where('redraw_id', $r->id)->where('kind', 'rfc3161')->where('ok', true)->pluck('witnessed_at') as $w) {
                    if (Carbon::parse($w, 'UTC')->getTimestamp() >= Drand::roundTime($round)) {
                        $problems[] = "redraw {$n}: the schedule was timestamped at {$w}, after drand round {$round} was published.";
                    }
                }
            }
            if (! $r->isDone()) {
                break; // nothing after a scheduled redraw (one at a time)
            }
            if ($checkBls && $r->beacon_source === 'drand-quicknet' && Drand::available()) {
                $v = Drand::verifyRound((int) $r->beacon_round, (string) $r->beacon_randomness, (string) $r->beacon_signature);
                if (! $v['valid']) {
                    $problems[] = "redraw {$n}: drand round {$r->beacon_round}: {$v['reason']}";
                }
            }
            $ticket = DB::table('verity_winners')->join('verity_entries', 'verity_entries.id', '=', 'verity_winners.entry_id')->where('verity_winners.id', $r->winner_id)
                ->where('verity_winners.redraw_id', $r->id)->value('verity_entries.number');
            try {
                $pick = RedrawR2::run($c->ref, (string) $c->draw_seed, $n, (string) $r->forfeit_hash, $entries, $won, (string) $r->beacon_randomness);
                if ($pick['ticket'] !== (int) $r->winning_ticket || $ticket === null || (int) $ticket !== $pick['ticket'] || $pick['redraw_seed'] !== $r->redraw_seed || $pick['index'] !== (int) $r->pick_index) {
                    $problems[] = "redraw {$n}: re-running it gives ticket {$pick['ticket']}, not the winner recorded.";
                }
            } catch (VerityException $e) {
                $problems[] = "redraw {$n}: {$e->getMessage()}";
            }
            $won[] = (int) $r->winning_ticket;
        }

        return $problems;
    }

    /** The hash of the instant-win table as it is stored now (what published competitions must still match). */
    public static function storedTableHash(Competition $c): string
    {
        $stored = DB::table('verity_instant_tickets')->join('verity_instant_prizes', 'verity_instant_prizes.id', '=', 'verity_instant_tickets.instant_prize_id')
            ->where('verity_instant_tickets.competition_id', $c->id)->orderBy('verity_instant_tickets.ticket_number')
            ->when(Schema::hasColumn('verity_instant_tickets', 'addition_id'), fn ($q) => $q->whereNull('verity_instant_tickets.addition_id')) // §17: added prizes have their own hash
            ->get(['verity_instant_tickets.ticket_number as ticket', 'verity_instant_prizes.key as prize'])
            ->map(fn ($r) => ['ticket' => (int) $r->ticket, 'prize' => (string) $r->prize])->all();

        return Specs::tableHash($c->spec, $c->ref, $stored, (int) $c->max_tickets);
    }
}
