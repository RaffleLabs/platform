<?php

namespace RaffleLabs\Verity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Engine\VerityThree;
use RaffleLabs\Verity\Events\CompetitionClosed;
use RaffleLabs\Verity\Events\CompetitionDrawn;
use RaffleLabs\Verity\Events\WinnerDrawn;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\EndPrize;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Support\CodeFingerprint;
use RaffleLabs\Verity\Support\PrizeChoice;
use RaffleLabs\Verity\Support\PrizeFormula;

/**
 * Close (freeze and hash the entries, commit to a future drand round) and draw (fetch that round,
 * BLS-verified, run the engine, record the winners, reveal the seed). Spec §3-§5.
 */
final class DrawService
{
    /** The scheduler closes within a minute of closing time; later than this is a late close. */
    public const LATE_CLOSE_SECONDS = 120;

    public function __construct(private Beacon $beacon) {}

    /**
     * Memory for running the engine over a competition's entries. The engine holds the entry list about
     * three times over (the caller's copy, the canonical copy, the hash's copy): some 1.2 KB an entry, so
     * 100,000 entries need about 150 MB, over PHP's default 128 MB. Raised for this process only, never
     * lowered; an unlimited (-1) limit is left alone.
     */
    public static function makeRoom(Competition $competition): void
    {
        $limit = (string) ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $n = (int) DB::table('verity_entries')->where('competition_id', $competition->id)->count();
        $needed = 96 * 1024 * 1024 + $n * 1536;
        $bytes = (int) $limit * match (strtolower(substr(trim($limit), -1))) {
            'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1
        };
        if ($bytes > 0 && $bytes < $needed) {
            ini_set('memory_limit', (string) (int) ceil($needed / (1 << 20)).'M');
        }
    }

    /**
     * All entries in canonical form, sorted by ticket: [{ticket, owner}] (VERITY-1/2), or
     * [{ticket, owner, origin, from}] (VERITY-3: a carried entry's origin competition and the ticket it was
     * carried from; an entry made here has origin = this competition's ref and from = "-").
     *
     * @return array<int, array{ticket:int, owner:string, origin?:string, from?:string}>
     */
    public function entries(Competition $competition): array
    {
        $origins = Specs::hasOrigins($competition->spec);
        // Streamed row by row into a plain array: a collection of row objects mapped to a second array
        // held both at once ran out of memory closing 100,000 entries.
        $out = [];
        $q = DB::table('verity_entries')
            ->join('verity_entry_groups as g', 'g.id', '=', 'verity_entries.entry_group_id')
            ->where('verity_entries.competition_id', $competition->id)
            ->orderBy('verity_entries.number')
            ->select(['verity_entries.number as ticket', 'g.owner_tag as owner']);
        if ($origins) {
            $q->leftJoin('verity_entries as f', 'f.id', '=', 'verity_entries.carried_from_entry_id')
                ->leftJoin('verity_competitions as fc', 'fc.id', '=', 'f.competition_id')
                ->addSelect(['verity_entries.origin_ref as origin', 'f.number as from_ticket', 'fc.ref as from_ref']);
        }
        foreach ($q->cursor() as $r) {
            $out[] = $origins
                ? ['ticket' => (int) $r->ticket, 'owner' => (string) $r->owner, 'origin' => $r->origin ?? $competition->ref,
                    'from' => $r->from_ref !== null ? $r->from_ref.':'.$r->from_ticket : VerityThree::OWN]
                : ['ticket' => (int) $r->ticket, 'owner' => (string) $r->owner];
        }

        return $out;
    }

    /**
     * Stop entries, freeze the entry list, commit to a future beacon round.
     *
     * $drawNow ("close & draw now", spec §16.1): commit to the first round safely after this close instead
     * of the round planned at publish, so the draw follows about a minute later. An external-draw
     * competition (spec §16.2) is sealed instead: the entry list is frozen and fingerprinted, and no round
     * is committed; the host records the winning ticket with recordExternal().
     */
    public function close(Competition $competition, bool $drawNow = false): Competition
    {
        $external = $competition->isExternalDraw();
        if ($drawNow && $external) {
            throw new VerityException('This competition is drawn externally: close its entries, then record the result.');
        }
        // drand's own latest round, read before the lock is taken (a slow relay mustn't hold up other
        // closes): the committed round must come after it, whatever this server's clock says (REV-1).
        $latest = $competition->winner_count === 0 || $external ? null : $this->beacon->latestPublished();
        self::makeRoom($competition);

        return DB::transaction(function () use ($competition, $latest, $drawNow, $external) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if ($competition->status !== 'live') {
                throw new VerityException("Competition is {$competition->status}, not live.");
            }
            $entries = $this->entries($competition);
            // Below its minimum (spec §13.3): not drawn, the entries are frozen and carried into the next round.
            if (Carryovers::carry($competition, $entries)) {
                return $competition;
            }
            $instantOnly = $competition->winner_count === 0;
            if (! $entries && ! $instantOnly) {
                throw new VerityException('Cannot close a competition with no entries (void it, or extend it).');
            }
            $hash = Specs::entriesHash($competition->spec, $competition->ref, $entries);
            // Spec §16.2: an external draw's random number tool is sealed here, with the entry fingerprint.
            $tool = $external ? $competition->externalTool() : null;
            // Fewer entries than end prizes (say 3 prizes, 2 entries): every entry wins, top prizes first, and
            // the rest go unawarded. Fixed here, before the beacon is known, so the draw can run (the engine
            // refuses more winners than entries) and is verified with the count it used.
            $unawarded = $instantOnly ? 0 : max(0, $competition->winner_count - count($entries));
            // Instant-win-only competitions have no end draw, so no beacon to wait for.
            $beacon = match (true) {
                $instantOnly => ['source' => null, 'round' => null, 'planned' => null, 'late' => false, 'randomness' => null],
                $external => ['source' => Competition::METHOD_EXTERNAL, 'round' => null, 'planned' => null, 'late' => false, 'randomness' => null],
                $drawNow => $this->beacon->commitNow($competition, $latest),
                default => $this->beacon->commitAtClose($competition, $latest),
            };

            $competition->update([
                'status' => 'closed',
                'closed_at' => now(),
                'entries_hash' => $hash,
                'entries_count' => count($entries),
                'beacon_source' => $beacon['source'],
                'beacon_planned_round' => $beacon['planned'] ?? $competition->beacon_planned_round,
                'beacon_round' => $beacon['round'],
                'beacon_late' => $beacon['late'],
                'beacon_randomness' => $beacon['randomness'],
            ] + ($unawarded > 0 ? ['winner_count' => count($entries)] : []));

            // Closed well after its closing time (the scheduler or the database was down): on the record,
            // with how late, whether or not the planned drand round could still be used.
            $lateBy = self::closedLateSeconds($competition);
            // Spec §20: growing prizes are worth what the frozen entry count makes them, fixed now.
            $prizeValues = $instantOnly ? [] : PrizeFormula::valuesAtClose($competition, count($entries));
            AuditLog::record('competition.closed', [
                'competition' => $competition->ref,
                'entries_count' => count($entries),
                'entries_hash' => $hash,
                'beacon_source' => $beacon['source'],
                'beacon_round' => $beacon['round'],
                'beacon_planned_round' => $beacon['planned'],
                'beacon_late' => $beacon['late'],
            ] + (($beacon['latest'] ?? null) !== null ? ['drand_latest_round' => $beacon['latest']] : [])
              + ($unawarded > 0 ? ['winner_count' => count($entries), 'prizes_unawarded' => $unawarded] : [])
              + ($drawNow ? ['draw_now' => true] : [])
              + ($prizeValues ? ['prize_values' => $prizeValues] : [])
              + ($external ? ['draw_method' => Competition::METHOD_EXTERNAL, 'external_tool' => $tool,
                  'external_seal' => $tool ? self::externalSeal($competition->ref, $hash, $tool['name'], $tool['url']) : null] : [])
              + ($lateBy !== null ? ['closes_at' => $competition->closes_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'), 'closed_late_seconds' => $lateBy] : []), $competition);

            // Witnessed outside this server straight after the commit (threat model G-8), before the round is out.
            $closed = $competition;
            DB::afterCommit(function () use ($closed) {
                try {
                    app(CloseWitnesses::class)->witness($closed->fresh() ?? $closed);
                } catch (\Throwable $e) {
                    report($e); // a witness never stops a draw
                }
                self::alertIfLate($closed->fresh() ?? $closed);
                event(new CompetitionClosed($closed->fresh() ?? $closed));
            });

            return $competition;
        });
    }

    /**
     * A live competition that ended with no entries at all and nothing to carry: void, nothing is drawn
     * (spec §5.4). Returns false when it has entries (close it instead).
     */
    public function voidIfEmpty(Competition $competition, string $reason = 'no entries'): bool
    {
        return DB::transaction(function () use ($competition, $reason) {
            $c = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if (! in_array($c->status, ['live', 'paused'], true) || DB::table('verity_entries')->where('competition_id', $c->id)->exists()) {
                return false;
            }
            $c->update(['status' => 'void', 'closed_at' => now(), 'entries_count' => 0]);
            AuditLog::record('competition.void', ['competition' => $c->ref, 'reason' => mb_substr($reason, 0, 300)], $c);

            return true;
        });
    }

    /**
     * Fetch the committed beacon, run the engine, record winners, reveal the seed.
     *
     * @throws BeaconNotReady
     */
    public function draw(Competition $competition): Competition
    {
        if ($competition->status !== 'closed') {
            throw new VerityException("Competition must be closed before drawing (it is {$competition->status}).");
        }
        if ($competition->isExternalDraw()) {
            throw new VerityException('This competition is drawn externally: record the winning ticket (Verity::recordExternalResult).');
        }
        // Only a close that close() made and put on the audit chain is drawn (not one written into the database by hand).
        if ($why = self::closeProblem($competition, self::closeRecord($competition))) {
            throw new VerityException("Refusing to draw: {$why}.");
        }
        if ($competition->winner_count === 0) {
            return $this->finishInstantOnly($competition);
        }
        self::makeRoom($competition);
        $beacon = $this->beacon->fetch($competition);
        if ($beacon['source'] === 'drand-quicknet' && Drand::roundTime((int) $beacon['round']) <= $competition->closed_at?->getTimestamp()) {
            throw new VerityException('The committed beacon round was already public when entries closed — refusing to draw.');
        }

        return DB::transaction(function () use ($competition, $beacon) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if ($competition->status !== 'closed') {
                return $competition; // drawn by another process meanwhile
            }
            // Drawn once, ever (REV-11): a competition set back to closed by hand (the guards dropped) isn't
            // drawn a second time, so nobody gets a second set of winners.
            if (AuditEvent::query()->where('competition_id', $competition->id)->whereIn('type', ['draw.completed', 'competition.finished'])->exists()
                || Winner::query()->where('competition_id', $competition->id)->where('type', 'main')->exists()) {
                throw new VerityException('This competition has already been drawn — refusing to draw it again.');
            }
            $entries = $this->entries($competition);

            $result = Specs::run($competition->spec, $competition->ref, $competition->server_seed, $entries, (string) $beacon['randomness'], $competition->winner_count);
            if ($result['entries_hash'] !== $competition->entries_hash) {
                throw new VerityException('Entry list changed after close — refusing to draw.');
            }

            $endPrizes = $competition->endPrizes()->get()->keyBy('position');
            // Spec §21: with Prize Choice, each winner, in draw order, gets the best option left in their ranking.
            $choice = $competition->prize_choice ? self::prizeChoice($competition, $result['winners']) : null;
            $winners = [];
            foreach ($result['winners'] as $i => $w) {
                $entry = Entry::query()->with('group')->where('competition_id', $competition->id)->where('number', $w['ticket'])->firstOrFail();
                $prize = $choice !== null ? $choice['prizes'][$i] : ($endPrizes[$w['position']] ?? null);
                $winners[] = Winner::create([
                    'competition_id' => $competition->id,
                    'entry_id' => $entry->id,
                    'type' => 'main',
                    'position' => $w['position'],
                    'prize_name' => $prize->name ?? ($competition->winner_count > 1 ? "{$competition->title} (#{$w['position']})" : $competition->title),
                    'prize_value_pence' => PrizeFormula::current($competition, $prize),
                    'owner_ref' => $entry->group->owner_ref,
                ]);
            }

            $competition->update([
                'status' => 'drawn',
                'drawn_at' => now(),
                'beacon_source' => $beacon['source'],
                'beacon_round' => $beacon['round'],
                'beacon_randomness' => $beacon['randomness'],
                'beacon_signature' => $beacon['signature'],
                'draw_seed' => $result['draw_seed'],
                'revealed_seed' => $competition->server_seed,
            ]);

            AuditLog::record('draw.completed', [
                'competition' => $competition->ref,
                'spec' => $result['spec'],
                'beacon_source' => $beacon['source'],
                'beacon_round' => $beacon['round'],
                'beacon_randomness' => $beacon['randomness'],
                'beacon_signature' => $beacon['signature'],
                'draw_seed' => $result['draw_seed'],
                'server_seed' => $competition->server_seed,
                'winning_tickets' => array_column($result['winners'], 'ticket'),
            ] + ($choice !== null ? ['prize_allocation' => $choice['allocation']] : []) + CodeFingerprint::current(), $competition); // + the draw code that ran (engine_sha256, draw_path_sha256)

            $drawn = $competition;
            DB::afterCommit(function () use ($drawn, $winners) {
                foreach ($winners as $w) {
                    event(new WinnerDrawn($w, false));
                }
                event(new CompetitionDrawn($drawn));
            });

            return $competition;
        });
    }

    /**
     * Record the result of an external draw (spec §16.2): the host drew the winning ticket on a livestream with
     * its own RNG, from the entry list Verity sealed. Verity checks the ticket is in that list, makes it the
     * winner, and puts the ticket, the livestream link and the sealed entry fingerprint on the audit chain as
     * the competition's draw.completed. Once only. The draw seed for any later redraw (protocol R2, from a drand
     * round) is derived from the sealed list and the ticket, so redraws work as for a Verity draw.
     *
     * @param  string  $by  the host's reference for who recorded it (public; no personal data)
     */
    public function recordExternal(Competition $competition, int $ticket, string $livestreamUrl, string $by = ''): Competition
    {
        if (! $competition->isExternalDraw()) {
            throw new VerityException('Only an external-draw competition takes an external result.');
        }
        $url = trim($livestreamUrl);
        if (mb_strlen($url) > 300 || ! preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/\S*)?$#i', $url)) {
            throw new VerityException('The livestream link must be an https:// address (up to 300 characters).');
        }

        return DB::transaction(function () use ($competition, $ticket, $url, $by) {
            $c = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if ($c->status !== 'closed') {
                throw new VerityException("Close the entries before recording the result (the competition is {$c->status}).");
            }
            $closeRecord = self::closeRecord($c);
            if ($why = self::closeProblem($c, $closeRecord)) {
                throw new VerityException("Refusing to record: {$why}.");
            }
            // The random number tool must have been sealed with the entry list, before the pick.
            $tool = $closeRecord?->payload['external_tool'] ?? null;
            $seal = $closeRecord?->payload['external_seal'] ?? null;
            if (! is_array($tool) || ! is_string($seal) || $seal !== self::externalSeal($c->ref, (string) $c->entries_hash, (string) ($tool['name'] ?? ''), (string) ($tool['url'] ?? ''))) {
                throw new VerityException('No random number tool was sealed with the entry list at close — refusing to record.');
            }
            if (AuditEvent::query()->where('competition_id', $c->id)->whereIn('type', ['draw.completed', 'competition.finished'])->exists()
                || Winner::query()->where('competition_id', $c->id)->where('type', 'main')->exists()) {
                throw new VerityException('This competition already has its result.');
            }
            $entries = $this->entries($c);
            if (Specs::entriesHash($c->spec, $c->ref, $entries) !== $c->entries_hash) {
                throw new VerityException('Entry list changed after it was sealed — refusing to record.');
            }
            if (! in_array($ticket, array_map('intval', array_column($entries, 'ticket')), true)) {
                throw new VerityException("Ticket {$ticket} isn't in the sealed entry list.");
            }
            $entry = Entry::query()->with('group')->where('competition_id', $c->id)->where('number', $ticket)->firstOrFail();
            $prize = $c->endPrizes()->where('position', 1)->first();
            $winner = Winner::create([
                'competition_id' => $c->id,
                'entry_id' => $entry->id,
                'type' => 'main',
                'position' => 1,
                'prize_name' => $prize->name ?? $c->title,
                'prize_value_pence' => PrizeFormula::current($c, $prize),
                'owner_ref' => $entry->group->owner_ref,
            ]);
            $seed = self::externalDrawSeed($c->ref, (string) $c->entries_hash, $ticket);
            $c->update(['status' => 'drawn', 'drawn_at' => now(), 'draw_seed' => $seed, 'revealed_seed' => $c->server_seed]);

            AuditLog::record('draw.completed', [
                'competition' => $c->ref,
                'spec' => Specs::of($c->spec),
                'method' => Competition::METHOD_EXTERNAL,
                'entries_hash' => $c->entries_hash,
                'winning_tickets' => [$ticket],
                'livestream_url' => $url,
                'external_tool' => $tool,
                'external_seal' => $seal,
                'recorded_by' => mb_substr(trim($by), 0, 120),
                'draw_seed' => $seed,
                'server_seed' => $c->server_seed,
            ] + CodeFingerprint::current(), $c);

            $drawn = $c;
            DB::afterCommit(function () use ($drawn, $winner) {
                event(new WinnerDrawn($winner, false));
                event(new CompetitionDrawn($drawn));
            });

            return $c;
        });
    }

    /**
     * Spec §16.2: name (or change) the random number tool an external draw will be picked with. Only before
     * the close, which seals it with the entry fingerprint; recorded on the audit chain each time.
     *
     * @param  string  $by  the host's reference for who changed it (public; no personal data)
     */
    public function setExternalTool(Competition $competition, string $name, string $url, string $by = ''): Competition
    {
        if (! $competition->isExternalDraw()) {
            throw new VerityException('Only an external-draw competition has a random number tool.');
        }
        $tool = self::externalTool($name, $url);

        return DB::transaction(function () use ($competition, $tool, $by) {
            $c = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if (! in_array($c->status, ['draft', 'live', 'paused'], true)) {
                throw new VerityException('The random number tool was sealed when entries closed; it can\'t change now.');
            }
            if ($c->externalTool() === $tool) {
                return $c;
            }
            $c->update(['external_tool_name' => $tool['name'], 'external_tool_url' => $tool['url']]);
            AuditLog::record('competition.external_tool', [
                'competition' => $c->ref,
                'external_tool' => $tool,
                'changed_by' => mb_substr(trim($by), 0, 120),
            ], $c);

            return $c;
        });
    }

    /**
     * A random number tool, checked and tidied: a name (1 to 80 characters, no "|" or control characters) and an
     * https link (up to 300 characters, no spaces or "|"), so the seal below is unambiguous.
     *
     * @return array{name:string, url:string}
     */
    public static function externalTool(string $name, string $url): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $url = trim($url);
        if ($name === '' || mb_strlen($name) > 80 || str_contains($name, '|') || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new VerityException('The random number tool needs a name of up to 80 characters (no "|").');
        }
        if (mb_strlen($url) > 300 || ! preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(?::\d+)?(/[^\s|]*)?$#i', $url)) {
            throw new VerityException('The random number tool\'s link must be an https:// address (up to 300 characters, no spaces).');
        }

        return ['name' => $name, 'url' => $url];
    }

    /** Spec §16.2: the seal of an external draw's close: the entry fingerprint and the random number tool, together. */
    public static function externalSeal(string $ref, string $entriesHash, string $toolName, string $toolUrl): string
    {
        return hash('sha256', "VERITY-EXTERNAL-SEAL|{$ref}|{$entriesHash}|{$toolName}|{$toolUrl}");
    }

    /** Spec §16.2: the seed an external draw's R2 redraws start from (the sealed list and the winning ticket). */
    public static function externalDrawSeed(string $ref, string $entriesHash, int $ticket): string
    {
        return hash('sha256', "VERITY-EXTERNAL|{$ref}|{$entriesHash}|{$ticket}");
    }

    /** No end prize: publish the seed so the instant-win table can be checked. */
    private function finishInstantOnly(Competition $competition): Competition
    {
        return DB::transaction(function () use ($competition) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if ($competition->status !== 'closed') {
                return $competition;
            }
            if (AuditEvent::query()->where('competition_id', $competition->id)->whereIn('type', ['draw.completed', 'competition.finished'])->exists()) {
                throw new VerityException('This competition has already been drawn — refusing to draw it again.');
            }
            $competition->update(['status' => 'drawn', 'drawn_at' => now(), 'revealed_seed' => $competition->server_seed]);
            AuditLog::record('competition.finished', [
                'competition' => $competition->ref,
                'server_seed' => $competition->server_seed,
                'entries_hash' => $competition->entries_hash,
            ], $competition);
            $drawn = $competition;
            DB::afterCommit(fn () => event(new CompetitionDrawn($drawn)));

            return $competition;
        });
    }

    /**
     * The one exception to "terms are fixed once entries are sold": a live competition's closing time
     * moved later, never earlier, with a reason on the public audit chain first (threat model G-12; the
     * verity_comp_closes_fixed guard refuses any other change). A drawn competition's drand round moves
     * with it (spec §4.2).
     */
    public function extend(Competition $competition, \DateTimeInterface $until, string $reason): Competition
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new VerityException('Give a reason of at least 10 characters. It is recorded on the public audit log.');
        }
        $until = CarbonImmutable::instance($until)->second(0)->utc();

        return DB::transaction(function () use ($competition, $until, $reason) {
            $c = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if (! in_array($c->status, ['live', 'paused'], true)) {
                throw new VerityException('Only a live or paused competition can be extended.');
            }
            if (! $until->greaterThan($c->closes_at) || $until->isPast()) {
                throw new VerityException('The new closing time must be later than the current one and in the future.');
            }
            $from = $c->closes_at->copy()->utc()->format('Y-m-d\TH:i:s\Z');
            $round = $c->winner_count > 0 ? $this->beacon->plannedRound($until) : null;
            AuditLog::record('competition.extended', [
                'competition' => $c->ref,
                'from' => $from,
                'to' => $until->format('Y-m-d\TH:i:s\Z'),
                'reason' => $reason,
            ] + ($round ? ['beacon_planned_round' => $round] : []), $c);
            $c->update(['closes_at' => $until, 'beacon_planned_round' => $round]);

            return $c;
        });
    }

    /**
     * How long after its closing time this competition closed, when that's a late close (more than
     * LATE_CLOSE_SECONDS: the scheduler or the database was down), else null. Sold out or ended early
     * (closed before closing time) is never late.
     */
    public static function closedLateSeconds(Competition $c): ?int
    {
        if (! $c->closed_at) {
            return null;
        }
        $late = $c->closed_at->getTimestamp() - $c->closes_at->getTimestamp();

        return $late > self::LATE_CLOSE_SECONDS ? $late : null;
    }

    /**
     * Threat model G-11: a close that came late (the scheduler or the database was down), or whose planned
     * drand round was already public so a later one was committed, alerts the operators straight away. It
     * is public anyway (closed_late_seconds, beacon_late); the alert makes sure someone looks at why.
     */
    public static function alertIfLate(Competition $c): void
    {
        $lateBy = self::closedLateSeconds($c);
        if ($lateBy === null && ! $c->beacon_late) {
            return;
        }
        $detail = 'closing time '.$c->closes_at->copy()->utc()->format('Y-m-d\TH:i:s\Z').', closed '.$c->closed_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z')
            .($lateBy !== null ? ", {$lateBy} seconds late" : '')
            .($c->beacon_late ? ", planned drand round {$c->beacon_planned_round} was already public, so round {$c->beacon_round} was committed" : '')
            .'. Find out why the close was late (scheduler, database, server clock) before the draw is announced.';
        try {
            Alerts::notify('late-close', "{$c->ref} closed late", ["{$c->ref} closed late" => $detail]);
        } catch (\Throwable $e) {
            report($e); // an alert never stops a draw
        }
    }

    /** The latest competition.closed event on the audit chain for this competition (null = none). */
    /**
     * Spec §21. Each winner's ranking (from their order), then the option each gets, in draw order, and an end
     * prize row of that option for its name and value.
     *
     * @param  list<array{position: int, ticket: int}>  $winners
     * @return array{allocation: list<array{position: int, ticket: int, option: int}>, prizes: list<EndPrize>}
     */
    public static function prizeChoice(Competition $competition, array $winners): array
    {
        $options = PrizeChoice::optionsOf($competition);
        $rankings = [];
        foreach ($winners as $w) {
            $group = Entry::query()->with('group')->where('competition_id', $competition->id)->where('number', $w['ticket'])->firstOrFail()->group;
            $rankings[] = $group->ranking ?? [];
        }
        $picks = PrizeChoice::allocate($options, $rankings);
        $byName = $competition->endPrizes()->orderBy('position')->get()->groupBy('name');
        $used = [];
        $prizes = [];
        $allocation = [];
        foreach ($winners as $i => $w) {
            $o = $picks[$i];
            $name = $options[$o - 1]['name'];
            $used[$name] = ($used[$name] ?? 0) + 1;
            $row = $byName[$name][$used[$name] - 1] ?? null;
            if (! $row instanceof EndPrize) {
                throw new VerityException("Prize Choice: no end prize row left for {$name}.");
            }
            $prizes[] = $row;
            $allocation[] = ['position' => (int) $w['position'], 'ticket' => (int) $w['ticket'], 'option' => $o];
        }

        return ['allocation' => $allocation, 'prizes' => $prizes];
    }

    public static function closeRecord(Competition $competition): ?AuditEvent
    {
        return AuditEvent::query()->where('competition_id', $competition->id)->where('type', 'competition.closed')->orderByDesc('seq')->first();
    }

    /**
     * Why this closed (or drawn) competition doesn't match the close recorded on the audit chain (null =
     * it does): the same entry list and beacon round, and a drand round that was still in the future when
     * the close was recorded. Someone with database access could otherwise mark a live competition closed
     * by hand, with an entry hash of their own, a round that is already public (so they know the result)
     * and a backdated closed_at. Also run by verity:invariants.
     */
    public static function closeProblem(Competition $competition, ?AuditEvent $closed): ?string
    {
        $p = $closed?->payload;
        if (! $closed || ($p['competition'] ?? null) !== $competition->ref) {
            return 'its close isn\'t on the audit chain';
        }
        if (($p['entries_hash'] ?? null) !== $competition->entries_hash || (int) ($p['entries_count'] ?? -1) !== (int) $competition->entries_count) {
            return 'its entry list isn\'t the one recorded at close';
        }
        if ((int) ($p['beacon_round'] ?? 0) !== (int) $competition->beacon_round
            || ($competition->status === 'closed' && ($p['beacon_source'] ?? null) !== $competition->beacon_source)) {
            return 'its beacon isn\'t the one committed at close';
        }
        if (($p['beacon_source'] ?? null) === 'drand-quicknet' && Drand::roundTime((int) $competition->beacon_round) <= Carbon::parse($closed->occurred_at)->getTimestamp()) {
            return 'its drand round was already public when the close was recorded';
        }
        // drand's latest round, read at close from the network itself: a clock behind real time can't hide it.
        if (isset($p['drand_latest_round']) && (int) $competition->beacon_round <= (int) $p['drand_latest_round']) {
            return 'its drand round was already public when the close was recorded';
        }

        return null;
    }
}
