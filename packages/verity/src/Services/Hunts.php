<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\Hunt;
use RaffleLabs\Verity\Models\HuntPick;
use RaffleLabs\Verity\Models\InstantPrize;
use RaffleLabs\Verity\Support\HuntMap;

/**
 * Hunts (spec §18, VERITY-HUNT-1). A competition's instant-win table holds N "symbol" prizes; whoever wins one picks a
 * number 1 … N on the hunt board and gets the prize behind it.
 *
 *  1. create(): before any ticket is issued, a hunt seed of its own is made and sealed; its SHA-256, the prize list and
 *     N go on the audit chain (hunt.committed). Nobody, the operator included, can see the map from the site.
 *  2. pick(): the holder of a played symbol win picks a number nobody has picked; only that prize is derived and
 *     returned, and the pick goes on the chain (hunt.picked). One pick per symbol win, one per number.
 *  3. reveal(): once the competition is off sale and the host's last claim window has passed, the seed is published
 *     (hunt.revealed); anyone can then re-derive the whole map and check every pick against it.
 *
 * Symbols nobody claims are simply not won: their numbers stay unpicked and are shown with the map.
 */
final class Hunts
{
    /**
     * @param  string  $symbol  the instant prize (key or exact name, in the table fixed at publish) whose wins are the symbols
     * @param  array<int, array<string, mixed>>  $prizes  name, value_pence (meta optional), one per symbol, in list order
     */
    public function create(Competition $competition, string $symbol, array $prizes, string $by = ''): Hunt
    {
        $clean = [];
        foreach (array_values($prizes) as $p) {
            $name = trim((string) ($p['name'] ?? ''));
            $value = (int) ($p['value_pence'] ?? 0);
            if ($name === '' || mb_strlen($name) > 120 || $value < 0) {
                throw new VerityException('Every hunt prize needs a name (up to 120 characters) and a value of 0 or more.');
            }
            $clean[] = ['name' => $name, 'value_pence' => $value] + (isset($p['meta']) ? ['meta' => $p['meta']] : []);
        }

        return DB::transaction(function () use ($competition, $symbol, $clean, $by) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if (! in_array($competition->status, ['draft', 'live', 'paused'], true) || ($competition->closes_at && $competition->closes_at->isPast())) {
                throw new VerityException('A hunt can only be added to a competition that hasn\'t closed.');
            }
            if (Entry::query()->where('competition_id', $competition->id)->exists()) {
                throw new VerityException('A hunt must be sealed before any ticket is issued.');
            }
            if (Hunt::query()->where('competition_id', $competition->id)->exists()) {
                throw new VerityException('This competition already has a hunt.');
            }
            $prize = InstantPrize::query()->where('competition_id', $competition->id)->whereNull('addition_id')
                ->where(fn ($q) => $q->where('key', $symbol)->orWhere('name', $symbol))->get();
            if ($prize->count() !== 1) {
                throw new VerityException("No single instant prize \"{$symbol}\" in this competition's table to use as the hunt symbol.");
            }
            $prize = $prize->first();
            if (count($clean) !== (int) $prize->quantity) {
                throw new VerityException('The hunt needs exactly '.(int) $prize->quantity.' prizes, one for each "'.$prize->name.'" in the table: '.count($clean).' given.');
            }
            $seed = Verity::newServerSeed();
            $hunt = Hunt::query()->create([
                'competition_id' => $competition->id, 'symbol_key' => $prize->key, 'symbol_name' => $prize->name, 'size' => count($clean),
                'prizes' => $clean, 'prizes_hash' => HuntMap::prizesHash($competition->ref, $prize->key, $clean),
                'hunt_seed' => $seed, 'commitment' => HuntMap::commitment($seed),
                'created_by' => $by !== '' ? mb_substr($by, 0, 120) : null, 'committed_at' => now(),
            ]);
            AuditLog::record('hunt.committed', [
                'competition' => $competition->ref, 'spec' => HuntMap::SPEC, 'symbol' => $prize->key, 'symbol_name' => $prize->name,
                'size' => count($clean), 'prizes' => self::listed($clean), 'prizes_hash' => $hunt->prizes_hash, 'commitment' => $hunt->commitment,
            ], $competition);

            return $hunt;
        });
    }

    /**
     * Pick number $number for the symbol win on ticket $ticket. Returns the prize behind it (and nothing else of the map).
     *
     * @return array{number:int, ticket:int, prize:int, name:string, value_pence:int, meta:mixed, owner_ref:string, pick:HuntPick}
     */
    public function pick(Competition $competition, int $number, int $ticket, ?string $claimRef = null, string $by = ''): array
    {
        return DB::transaction(function () use ($competition, $number, $ticket, $claimRef, $by) {
            $hunt = Hunt::query()->where('competition_id', $competition->id)->lockForUpdate()->first()
                ?? throw new VerityException('This competition has no hunt.');
            if ($hunt->revealed_at !== null) {
                throw new VerityException('This hunt is finished: its map has been revealed.');
            }
            if ($number < 1 || $number > $hunt->size) {
                throw new VerityException("Pick a number from 1 to {$hunt->size}.");
            }
            if (HuntPick::query()->where('hunt_id', $hunt->id)->where('number', $number)->exists()) {
                throw new VerityException("Number {$number} has already been picked.");
            }
            if (HuntPick::query()->where('hunt_id', $hunt->id)->where('ticket_number', $ticket)->exists()) {
                throw new VerityException("Ticket {$ticket} has already made its pick.");
            }
            $entry = Entry::query()->with(['instantTicket', 'group'])->where('competition_id', $competition->id)->where('number', $ticket)->first();
            $key = $entry?->instantTicket ? InstantPrize::query()->whereKey($entry->instantTicket->instant_prize_id)->value('key') : null;
            if (! $entry || $key !== $hunt->symbol_key) {
                throw new VerityException("Ticket {$ticket} didn't win a {$hunt->symbol_name}.");
            }
            if ($entry->revealed_at === null) {
                throw new VerityException("Ticket {$ticket}'s instant win hasn't been played yet.");
            }
            $comp = Competition::query()->findOrFail($competition->id);
            $prize = HuntMap::map($hunt->hunt_seed, $comp->ref, $hunt->size)[$number - 1];
            $listed = $hunt->prizes[$prize - 1];
            $pick = HuntPick::query()->create([
                'hunt_id' => $hunt->id, 'competition_id' => $comp->id, 'number' => $number, 'ticket_number' => $ticket, 'entry_id' => $entry->id,
                'prize' => $prize, 'claim_ref' => $claimRef !== null ? mb_substr($claimRef, 0, 120) : null,
                'picked_by' => $by !== '' ? mb_substr($by, 0, 120) : null, 'picked_at' => now(),
            ]);
            AuditLog::record('hunt.picked', [
                'competition' => $comp->ref, 'number' => $number, 'ticket' => $ticket, 'owner_tag' => $entry->group->owner_tag,
                'prize' => $prize, 'name' => $listed['name'], 'value_pence' => (int) $listed['value_pence'],
            ], $comp);

            return ['number' => $number, 'ticket' => $ticket, 'prize' => $prize, 'name' => $listed['name'], 'value_pence' => (int) $listed['value_pence'],
                'meta' => $listed['meta'] ?? null, 'owner_ref' => (string) $entry->group->owner_ref, 'pick' => $pick];
        });
    }

    /** Publish the seed: only once the competition is off sale (the host waits for its last claim window). */
    public function reveal(Competition $competition): Hunt
    {
        return DB::transaction(function () use ($competition) {
            $comp = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            $hunt = Hunt::query()->where('competition_id', $comp->id)->lockForUpdate()->first()
                ?? throw new VerityException('This competition has no hunt.');
            if ($hunt->revealed_at !== null) {
                return $hunt;
            }
            if (in_array($comp->status, ['draft', 'live', 'paused'], true)) {
                throw new VerityException('A hunt\'s map is revealed only once the competition has closed.');
            }
            $seed = $hunt->hunt_seed;
            if (HuntMap::commitment($seed) !== $hunt->commitment) {
                throw new VerityException('The hunt seed doesn\'t match its commitment: nothing was revealed.');
            }
            $hunt->forceFill(['revealed_seed' => $seed, 'revealed_at' => now()])->save();
            AuditLog::record('hunt.revealed', [
                'competition' => $comp->ref, 'seed' => $seed, 'picks' => HuntPick::query()->where('hunt_id', $hunt->id)->count(),
            ], $comp);

            return $hunt;
        });
    }

    /**
     * @param  list<array{name:string, value_pence:int}>  $prizes
     * @return list<array{prize:int, name:string, value_pence:int}>
     */
    public static function listed(array $prizes): array
    {
        return array_map(fn ($p, $i) => ['prize' => $i + 1, 'name' => $p['name'], 'value_pence' => (int) $p['value_pence']], $prizes, array_keys($prizes));
    }
}
