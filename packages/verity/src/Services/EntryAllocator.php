<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\EntryGroup;
use RaffleLabs\Verity\Support\OwnerHash;
use RaffleLabs\Verity\Support\PrizeChoice;
use Random\Randomizer;

/**
 * Ticket allocation for one competition: ticket numbers are assigned (random unsold numbers from the
 * CSPRNG, or in order), instant wins are matched, and the group is appended to the audit chain
 * (order.paid). Every entry the engine holds comes through add(): paid, free, postal, bonus and
 * carried entries alike. Payment, if any, is the host's and happens before this.
 */
final class EntryAllocator
{
    public const SOURCES = ['paid', 'free', 'postal', 'bonus'];

    /**
     * Allocate entries.
     *
     * $options (all optional):
     *  - source: paid | free | postal | bonus (default paid). Free and postal entries are equal chances.
     *  - host_ref: the host's order id. A second call with the same host_ref returns the first group and
     *    allocates nothing (safe to retry a fulfilment).
     *  - label: a ticket label (any string up to 64 characters, e.g. a name, a code). VERITY-1/2: one entry per
     *    label per competition. VERITY-3: as many as the quantity, each its own label #1, #2 … (spec §13.1).
     *  - ordered_at: when the customer committed (a checkout started before the close may still be fulfilled
     *    after it, while the competition hasn't closed yet)
     *  - total_pence: what was paid, for the record (order.paid); default quantity × ticket price for paid
     *  - ranking: in a Prize Choice competition (spec §21), the order's ranking of the prize options, best first
     *  - carried (internal, Carryovers): the entries they came from, [id, number, origin] each, with owner_tag,
     *    from_group and from_competition.
     *
     * @param  array<string, mixed>  $options
     */
    public function add(Competition $competition, string $ownerRef, int $quantity, array $options = []): EntryGroup
    {
        $ownerRef = trim($ownerRef);
        if ($ownerRef === '' || mb_strlen($ownerRef) > 191) {
            throw new VerityException('An owner reference (1 to 191 characters, from the host) is needed.');
        }
        $carried = $options['carried'] ?? null;
        $source = $carried !== null ? 'carried' : (string) ($options['source'] ?? 'paid');
        if ($carried === null && ! in_array($source, self::SOURCES, true)) {
            throw new VerityException('source is one of '.implode(', ', self::SOURCES).'.');
        }
        $label = isset($options['label']) ? trim((string) $options['label']) : null;
        $label = $label === '' ? null : $label;
        if ($label !== null && (mb_strlen($label) > 64 || preg_match('/[\x00-\x1F\x7F]/', $label))) {
            throw new VerityException('A ticket label is up to 64 printable characters.');
        }
        $hostRef = isset($options['host_ref']) ? (string) $options['host_ref'] : null;

        return DB::transaction(function () use ($competition, $ownerRef, $quantity, $options, $carried, $source, $label, $hostRef) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if ($hostRef !== null && ($done = EntryGroup::query()->where('competition_id', $competition->id)->where('host_ref', $hostRef)->first())) {
                return $done; // fulfilled already: the same group, nothing more allocated
            }

            /** @var Carbon|null $orderedAt */
            $orderedAt = isset($options['ordered_at']) ? Carbon::parse($options['ordered_at']) : null;
            $open = match (true) {
                // Carried over (spec §13.3): into the next round while it is still taking entries (paused included).
                $carried !== null => in_array($competition->status, ['live', 'paused'], true) && $competition->tickets_sold < $competition->max_tickets,
                $orderedAt !== null => $competition->status === 'live' && $orderedAt->lt($competition->closes_at) && $competition->tickets_sold < $competition->max_tickets,
                default => $competition->isOpenForEntries(),
            };
            if (! $open) {
                throw new VerityException("{$competition->ref} is no longer accepting entries.");
            }
            if ($carried !== null) {
                // A carried group is the whole of the group it came from, only into a VERITY-3 competition.
                if (! Specs::hasOrigins($competition->spec) || count($carried) !== $quantity || $quantity < 1) {
                    throw new VerityException("Entries can't be carried into {$competition->ref}.");
                }
            } else {
                if ($quantity < 1) {
                    throw new VerityException('Add at least one entry.');
                }
                self::assertPerPerson($competition, $ownerRef, $quantity);
            }
            if ($quantity > $competition->remainingTickets()) {
                throw new VerityException($competition->remainingTickets() > 0 ? 'Only a few entries left, try a smaller number.' : "{$competition->ref} has sold out.");
            }

            $labelSeqs = [];
            if ($label !== null) {
                // VERITY-1/2: one entry per label. VERITY-3: as many as wanted, each a separate chance, label #1, #2…
                $several = Specs::hasOrigins($competition->spec);
                if (! $several && $quantity !== 1) {
                    throw new VerityException('Under '.$competition->spec.' a ticket label has one entry.');
                }
                $held = (int) DB::table('verity_entries')->where('competition_id', $competition->id)->where('label', $label)->max('label_seq');
                if (! $several && $held > 0) {
                    throw new VerityException("{$label} is already entered in {$competition->ref}.");
                }
                $labelSeqs = range($held + 1, $held + $quantity);
            }
            // Spec §21: the order's ranking of the prize options, in a Prize Choice competition only.
            $ranking = null;
            if (array_key_exists('ranking', $options)) {
                if (! $competition->prize_choice) {
                    throw new VerityException("{$competition->ref} doesn't offer a choice of prizes.");
                }
                $ranking = PrizeChoice::normaliseRanking($options['ranking'], count(PrizeChoice::optionsOf($competition)));
            }
            $chosen = array_key_exists('numbers', $options) ? self::chosenNumbers($competition, $options['numbers'], $quantity, $carried !== null) : null;
            if ($competition->ticket_allocation === 'chosen' && $competition->instant_table_hash !== null) {
                throw new VerityException(Publisher::CHOSEN_WITH_INSTANT); // Publisher refuses it; a row made by hand too
            }
            if ($chosen !== null) {
                // Chosen numbers (spec §9.1): checked under the competition lock, so two buyers can't both get one.
                $taken = DB::table('verity_entries')->where('competition_id', $competition->id)->whereIn('number', $chosen)->orderBy('number')->pluck('number')->all();
                if ($taken) {
                    throw new VerityException((count($taken) === 1 ? 'Number '.$taken[0].' has' : 'Numbers '.implode(', ', $taken).' have').' just been taken: choose another.');
                }
                $numbers = $chosen;
            } elseif ($competition->ticket_allocation === 'sequential') {
                // Publisher refuses this combination; a row made some other way gets no predictable numbers either.
                if ($competition->instant_table_hash !== null) {
                    throw new VerityException(Publisher::SEQUENTIAL_WITH_INSTANT);
                }
                // In the order they come in. tickets_sold never goes down, so a withdrawn entry's number is never reused.
                $first = max((int) DB::table('verity_entries')->where('competition_id', $competition->id)->max('number'), $competition->tickets_sold) + 1;
                $numbers = range($first, $first + $quantity - 1);
            } else {
                $numbers = $this->pickNumbers($competition, $quantity);
            }

            $reference = 'ORD-'.strtoupper(Str::random(8));
            $total = (int) ($options['total_pence'] ?? ($source === 'paid' ? $quantity * (int) $competition->ticket_price_pence : 0));
            $group = EntryGroup::create([
                'competition_id' => $competition->id,
                'reference' => $reference,
                // A carried group keeps its owner tag, so its entries are found under the same tag in every round.
                'owner_tag' => $carried !== null ? (string) $options['owner_tag'] : EntrySnapshot::ownerTag($reference),
                'owner_ref' => $ownerRef,
                'host_ref' => $hostRef,
                'quantity' => $quantity,
                'source' => $source,
                'total_pence' => $total,
                'ranking' => $ranking,
            ]);

            $instant = DB::table('verity_instant_tickets')->where('competition_id', $competition->id)
                ->whereIn('ticket_number', $numbers)->pluck('id', 'ticket_number');
            $carried = $carried !== null ? array_values($carried) : null;
            DB::table('verity_entries')->insert(array_map(fn ($n, $i) => [
                'competition_id' => $competition->id,
                'entry_group_id' => $group->id,
                'number' => $n,
                'instant_ticket_id' => $instant[$n] ?? null,
                'label' => $label,
                'label_seq' => $labelSeqs[$i] ?? null,
                'source' => $source,
                'origin_ref' => $carried[$i]['origin'] ?? null,
                'carried_from_entry_id' => $carried[$i]['id'] ?? null,
            ], $numbers, array_keys($numbers)));

            $competition->increment('tickets_sold', $quantity);

            AuditLog::record('order.paid', [
                'competition' => $competition->ref,
                'order' => $reference,
                'owner_tag' => $group->owner_tag,
                'owner_hash' => OwnerHash::of($ownerRef),
                'tickets' => $numbers,
                'total_pence' => $total,
                'source' => $source,
            ] + ($carried !== null ? ['carried_from' => (string) $options['from_competition'], 'from_order' => (string) $options['from_group'],
                'from_tickets' => array_map(fn ($c) => (int) $c['number'], $carried)] : [])
              + ($label !== null ? ['label_hash' => OwnerHash::label($label)] : [])
              + ($ranking !== null ? ['ranking' => $ranking] : []), $competition);

            return $group;
        });
    }

    /**
     * Take an entry group's entries out while its competition is still open (a host refund). Closed
     * competitions can't lose entries (the list is frozen); an entry that has revealed an instant win
     * can't be withdrawn. tickets_sold doesn't go down, so a sequential number is never given out again.
     */
    public function withdraw(EntryGroup $group, string $reason): EntryGroup
    {
        return DB::transaction(function () use ($group, $reason) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($group->competition_id);
            $group = EntryGroup::query()->lockForUpdate()->findOrFail($group->id);
            if ($group->withdrawn_at) {
                return $group;
            }
            if (! in_array($competition->status, ['live', 'paused', 'draft'], true)) {
                throw new VerityException("{$competition->ref} has closed: its entries are frozen.");
            }
            if (DB::table('verity_entries')->where('entry_group_id', $group->id)->whereNotNull('revealed_at')->exists()) {
                throw new VerityException("{$group->reference} has entries already played: they can't be withdrawn.");
            }
            $tickets = DB::table('verity_entries')->where('entry_group_id', $group->id)->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->all();
            DB::table('verity_entries')->where('entry_group_id', $group->id)->delete();
            $group->update(['withdrawn_at' => now()]);
            AuditLog::record('order.withdrawn', [
                'competition' => $competition->ref,
                'order' => $group->reference,
                'tickets' => $tickets,
                'reason' => mb_substr(trim($reason), 0, 300),
            ], $competition);

            return $group;
        });
    }

    /** At most max_per_person entries per owner in a competition, every source counted (carried excepted). */
    public static function assertPerPerson(Competition $competition, string $ownerRef, int $quantity): void
    {
        if (! $competition->max_per_person) {
            return;
        }
        $held = (int) DB::table('verity_entries')->join('verity_entry_groups as g', 'g.id', '=', 'verity_entries.entry_group_id')
            ->where('verity_entries.competition_id', $competition->id)->where('g.owner_ref', $ownerRef)->count();
        $left = max(0, (int) $competition->max_per_person - $held);
        if ($quantity > $left) {
            throw new VerityException($left
                ? "Up to {$competition->max_per_person} entries per person, so {$left} more."
                : "Already the maximum {$competition->max_per_person} entries in this competition.");
        }
    }

    /**
     * The `numbers` option (spec §9.1): only for a competition published with chosen numbers, one distinct
     * number in 1 … max_tickets per entry. Sorted ascending.
     *
     * @return list<int>
     */
    private static function chosenNumbers(Competition $competition, mixed $numbers, int $quantity, bool $carried): array
    {
        if ($competition->ticket_allocation !== 'chosen' || $carried) {
            throw new VerityException("{$competition->ref} gives out its own ticket numbers: entrants can't choose them.");
        }
        if (! is_array($numbers) || count($numbers) !== $quantity) {
            throw new VerityException("Choose one number per entry ({$quantity}).");
        }
        $out = [];
        foreach ($numbers as $n) {
            $v = is_int($n) ? $n : (is_string($n) && preg_match('/^[1-9][0-9]{0,9}$/', $n) ? (int) $n : 0);
            if ($v < 1 || $v > (int) $competition->max_tickets) {
                throw new VerityException('Ticket numbers run from 1 to '.$competition->max_tickets.'.');
            }
            if (isset($out[$v])) {
                throw new VerityException("Number {$v} is chosen twice.");
            }
            $out[$v] = $v;
        }
        ksort($out);

        return array_values($out);
    }

    /** Most numbers one rejection round may look up (keeps each round to a few indexed queries). */
    public static int $maxCandidates = 50000;

    /**
     * Random unsold ticket numbers, sorted ascending: every set of $quantity unsold numbers equally
     * likely. It runs while the competition is locked, so every allocation in it waits for this.
     *
     * Two ways, both uniform among the unsold numbers (spec §9):
     *  1. Rejection: draw uniform numbers in 1 … max_tickets, skip the taken ones (looked up in indexed batches),
     *     keep the first $quantity distinct survivors. Its cost depends on how many numbers are free, not on how
     *     many have sold, so it's used while the expected number of draws stays within $maxCandidates per round
     *     (for 10 tickets, down to about 1 number in 3,000 free), for up to 8 rounds.
     *  2. Ranks: otherwise (the last few numbers of a very large competition), pick $quantity distinct ranks
     *     uniformly in 0 … U−1 (U = unsold count) and walk the sold numbers once, in order, to turn ranks into
     *     numbers. Memory is O($quantity), not O(max_tickets).
     * Which path runs, and whether rejection finishes, depends only on the CSPRNG and on how many numbers are
     * free, never on which ones, so the mixture is uniform too.
     *
     * @return array<int, int>
     */
    public function pickNumbers(Competition $competition, int $quantity): array
    {
        $max = (int) $competition->max_tickets;
        $entries = DB::table('verity_entries')->where('competition_id', $competition->id);
        $free = $max - (int) (clone $entries)->count();
        if ($quantity < 1) {
            return [];
        }
        if ($quantity > $free) {
            throw new VerityException("{$competition->ref} has sold out.");
        }
        $rand = new Randomizer; // the CSPRNG engine

        $picked = [];
        for ($round = 0; $round < 8 && count($picked) < $quantity; $round++) {
            $want = $quantity - count($picked);
            $draws = (int) ceil($want * $max / $free * 1.5) + 16;
            if ($draws > self::$maxCandidates) {
                break;
            }
            $candidates = [];
            for ($i = $draws; $i > 0; $i--) {
                $n = $rand->getInt(1, $max);
                if (! isset($picked[$n])) {
                    $candidates[$n] ??= count($candidates); // first draw of each number, in the order drawn
                }
            }
            $taken = [];
            foreach (array_chunk(array_keys($candidates), 1000) as $chunk) {
                foreach ((clone $entries)->whereIn('number', $chunk)->pluck('number') as $n) {
                    $taken[(int) $n] = true;
                }
            }
            foreach (array_keys($candidates) as $n) {
                if (count($picked) < $quantity && ! isset($taken[$n])) {
                    $picked[$n] = true;
                }
            }
        }
        if (count($picked) === $quantity) {
            $numbers = array_keys($picked);
            sort($numbers);

            return $numbers;
        }

        // Ranks among the unsold numbers, then one ordered walk over the sold ones.
        $ranks = [];
        while (count($ranks) < $quantity) {
            $ranks[$rand->getInt(0, $free - 1)] = true;
        }
        $ranks = array_keys($ranks);
        sort($ranks);
        $numbers = [];
        $next = 0;          // index into $ranks
        $unsoldBefore = 0;  // unsold numbers below $prev + 1
        $prev = 0;
        $walk = function (int $sold) use (&$next, &$unsoldBefore, &$prev, &$numbers, $ranks, $quantity) {
            $gap = $sold - $prev - 1; // unsold numbers $prev+1 … $sold-1
            while ($next < $quantity && $ranks[$next] < $unsoldBefore + $gap) {
                $numbers[] = $prev + 1 + ($ranks[$next] - $unsoldBefore);
                $next++;
            }
            $unsoldBefore += $gap;
            $prev = $sold;
        };
        foreach ((clone $entries)->orderBy('number')->select('number')->cursor() as $row) {
            if ($next >= $quantity) {
                break;
            }
            $walk((int) $row->number);
        }
        $walk($max + 1); // the gap after the last sold number

        return $numbers;
    }
}
