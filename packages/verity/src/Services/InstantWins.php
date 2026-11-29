<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Events\InstantWinRevealed;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Entry;
use RaffleLabs\Verity\Models\EntryGroup;
use RaffleLabs\Verity\Models\Winner;

/**
 * Plays (reveals) entries. Whether an entry wins was fixed when its competition was published (the
 * instant-win table, committed to by the seed commitment); playing only reveals it. The host's game or
 * animation runs after play() returns and never shows an outcome play() didn't return.
 *
 * An unplayed entry's outcome is never loaded or returned.
 */
final class InstantWins
{
    /** Most entries one playGroup() call reveals. */
    public const BATCH = 100;

    /**
     * Reveal one entry. Safe to retry: an entry already played returns its result, never plays again.
     *
     * @return array{entry:int, ticket:int, revealed:bool, won:?bool, fresh:bool, prize:?array{key:string, name:string, value_pence:int}, winner_id:?int}
     */
    public function play(Entry $entry): array
    {
        return DB::transaction(function () use ($entry) {
            // Conditional update, so only one caller can flip revealed_at (and record the win).
            $fresh = Entry::query()->whereKey($entry->id)->whereNull('revealed_at')->update(['revealed_at' => now()]) === 1;
            $entry = Entry::query()->with(['instantTicket.prize', 'group', 'competition'])->findOrFail($entry->id);
            $prize = $entry->instantTicket?->prize;
            $winner = null;
            if ($fresh && $prize) {
                // Spec §22: a boost running when the ticket was issued raises what it pays (never which ticket wins).
                $paid = InstantBoosts::value($prize, $entry->group->created_at ?? now());
                $winner = Winner::create([
                    'competition_id' => $entry->competition_id,
                    'entry_id' => $entry->id,
                    'type' => 'instant',
                    'prize_key' => $prize->key,
                    'prize_name' => $prize->name,
                    'prize_value_pence' => $paid['value_pence'],
                    'owner_ref' => $entry->group->owner_ref,
                ]);
                AuditLog::record('instant.won', [
                    'competition' => $entry->competition->ref,
                    'ticket' => (int) $entry->number,
                    'owner_tag' => $entry->group->owner_tag,
                    'prize' => $prize->key,
                ] + ($paid['boost'] !== null ? ['boost' => $paid['boost'], 'value_pence' => $paid['value_pence']] : []), $entry->competition);
                $won = $winner;
                DB::afterCommit(fn () => event(new InstantWinRevealed($won)));
            } elseif ($prize) {
                $winner = Winner::query()->where('entry_id', $entry->id)->where('type', 'instant')->first();
            }

            return self::present($entry) + ['fresh' => $fresh, 'winner_id' => $winner?->id];
        });
    }

    /**
     * The owner's next unplayed entry in a competition, revealed (null = none left). Two requests at
     * once never get the same entry: each claims its entry atomically.
     *
     * @return array<string, mixed>|null
     */
    public function playNext(Competition $competition, string $ownerRef): ?array
    {
        for ($tries = 0; $tries < 20; $tries++) {
            $entry = Entry::query()->where('verity_entries.competition_id', $competition->id)->whereNull('revealed_at')
                ->whereHas('group', fn ($q) => $q->where('owner_ref', $ownerRef))->orderBy('id')->first();
            if (! $entry) {
                return null;
            }
            $r = $this->play($entry);
            if ($r['fresh']) {
                return $r;
            }
        }

        return null;
    }

    /**
     * "Reveal all" for one entry group: up to $max of its unplayed entries (oldest first) in one
     * transaction. Safe to retry: entries already played are reported with their result.
     *
     * @return array{entries: array<int, array<string, mixed>>, played: int, remaining: int}
     */
    public function playGroup(EntryGroup $group, int $max = self::BATCH): array
    {
        return DB::transaction(function () use ($group, $max) {
            EntryGroup::query()->whereKey($group->id)->lockForUpdate()->first();
            $played = 0;
            foreach (Entry::query()->where('entry_group_id', $group->id)->whereNull('revealed_at')->orderBy('id')->limit(max(1, min($max, self::BATCH)))->get() as $e) {
                $played += $this->play($e)['fresh'] ? 1 : 0;
            }
            $entries = Entry::query()->where('entry_group_id', $group->id)->orderBy('id')->get();
            $entries->whereNotNull('revealed_at')->load('instantTicket.prize'); // unplayed entries' outcomes aren't even looked up

            return [
                'entries' => $entries->map(fn (Entry $e) => self::present($e))->values()->all(),
                'played' => $played,
                'remaining' => Entry::query()->where('entry_group_id', $group->id)->whereNull('revealed_at')->count(),
            ];
        });
    }

    /**
     * An entry as the host may show it: its outcome only once played.
     *
     * @return array{entry:int, ticket:int, revealed:bool, won:?bool, prize:?array{key:string, name:string, value_pence:int}}
     */
    public static function present(Entry $entry): array
    {
        $revealed = $entry->revealed_at !== null;
        $prize = $revealed ? $entry->instantTicket?->prize : null;
        // What it pays: boosted if a boost ran when the ticket was issued (spec §22).
        $paid = $prize ? InstantBoosts::value($prize, $entry->group->created_at ?? now()) : null;

        return [
            'entry' => (int) $entry->id,
            'ticket' => (int) $entry->number,
            'revealed' => $revealed,
            'won' => $revealed ? $prize !== null : null,
            'prize' => $prize && $paid ? ['key' => $prize->key, 'name' => $prize->name, 'value_pence' => $paid['value_pence']]
                + ($paid['boost'] !== null ? ['boost' => $paid['boost'], 'base_value_pence' => (int) $prize->value_pence] : []) : null,
        ];
    }

    public static function assertPlayable(Entry $entry): void
    {
        if (! Competition::query()->whereKey($entry->competition_id)->whereNotNull('instant_table_hash')->exists()) {
            throw new VerityException('This competition has no instant wins to play.');
        }
    }
}
