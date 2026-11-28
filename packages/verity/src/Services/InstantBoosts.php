<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\InstantPrize;

/**
 * Boosted instant wins (spec §22, VERITY-BOOST-1): for a set time, chosen instant prizes pay more, by a multiplier
 * or a fixed amount. Which ticket wins what never changes (the table is fixed at publish, §6): only the value paid.
 * A boost is announced on the audit chain before it starts and can't be edited or withdrawn, so it can't be
 * backdated to favour tickets already sold. A ticket gets the boost if it was issued while the boost ran.
 */
final class InstantBoosts
{
    public const SPEC = 'VERITY-BOOST-1';

    /** The most a boost may multiply a prize by: 10×. */
    public const MAX_MULTIPLIER_BP = 100_000;

    /** @param  list<string>  $prizeKeys */
    public function boost(Competition $competition, array $prizeKeys, ?int $multiplierBp, ?int $addPence, ?\DateTimeInterface $startsAt, \DateTimeInterface $endsAt, string $reason, string $by): object
    {
        $reason = trim($reason);
        $by = trim($by);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 200) {
            throw new VerityException('A boost needs a public reason of 10 to 200 characters.');
        }
        if ($by === '' || mb_strlen($by) > 191) {
            throw new VerityException('A boost needs who set it (your reference, no names or emails).');
        }
        if (($multiplierBp === null) === ($addPence === null)) {
            throw new VerityException('A boost is either a multiplier or a fixed amount added.');
        }
        if ($multiplierBp !== null && ($multiplierBp <= 10_000 || $multiplierBp > self::MAX_MULTIPLIER_BP)) {
            throw new VerityException('A boost multiplier is in basis points, above 10000 (1×) and up to 100000 (10×).');
        }
        if ($addPence !== null && ($addPence < 1 || $addPence > 100_000_000)) {
            throw new VerityException('A boost adds from 1p to £1,000,000.');
        }
        $keys = array_values(array_unique(array_map('strval', $prizeKeys)));
        sort($keys);
        if ($keys === []) {
            throw new VerityException('Name at least one instant prize to boost.');
        }

        return DB::transaction(function () use ($competition, $keys, $multiplierBp, $addPence, $startsAt, $endsAt, $reason, $by) {
            $competition = Competition::query()->lockForUpdate()->findOrFail($competition->id);
            if (! in_array($competition->status, ['live', 'draft'], true)) {
                throw new VerityException("{$competition->ref} is {$competition->status}: boosts are for competitions still on sale.");
            }
            $known = InstantPrize::query()->where('competition_id', $competition->id)->whereIn('key', $keys)->pluck('key')->all();
            if (count($known) !== count($keys)) {
                throw new VerityException('Unknown instant prize(s): '.implode(', ', array_diff($keys, $known)).'.');
            }
            // Never before it is announced: the earliest start is the next whole second.
            $earliest = now()->startOfSecond()->addSecond();
            $starts = $startsAt === null ? $earliest : Carbon::instance($startsAt)->startOfSecond();
            if ($starts->lt($earliest)) {
                $starts = $earliest;
            }
            $ends = Carbon::instance($endsAt)->startOfSecond();
            if ($ends->lte($starts)) {
                throw new VerityException('A boost has to end after it starts (and it starts no earlier than now).');
            }
            foreach (DB::table('verity_instant_boosts')->where('competition_id', $competition->id)->get() as $b) {
                $overlap = Carbon::parse($b->starts_at, 'UTC')->lt($ends) && $starts->lt(Carbon::parse($b->ends_at, 'UTC'));
                if ($overlap && array_intersect(json_decode((string) $b->prize_keys, true) ?: [], $keys)) {
                    throw new VerityException("Boost {$b->number} already covers some of these prizes at that time.");
                }
            }
            $number = (int) DB::table('verity_instant_boosts')->where('competition_id', $competition->id)->max('number') + 1;
            AuditLog::record('instant.boosted', [
                'competition' => $competition->ref,
                'boost' => $number,
                'prizes' => $keys,
                'multiplier_bp' => $multiplierBp,
                'add_pence' => $addPence,
                'starts_at' => $starts->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'ends_at' => $ends->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'reason' => $reason,
                'by' => $by,
            ], $competition);
            DB::table('verity_instant_boosts')->insert([
                'competition_id' => $competition->id, 'number' => $number, 'prize_keys' => json_encode($keys),
                'multiplier_bp' => $multiplierBp, 'add_pence' => $addPence, 'starts_at' => $starts, 'ends_at' => $ends,
                'reason' => $reason, 'created_by' => $by, 'created_at' => now(),
            ]);

            return DB::table('verity_instant_boosts')->where('competition_id', $competition->id)->where('number', $number)->first()
                ?? throw new VerityException('The boost could not be saved.');
        });
    }

    /**
     * What a won instant prize pays for a ticket issued at $issuedAt: its value, boosted if a boost covering it ran then.
     *
     * @return array{value_pence: int, boost: int|null}
     */
    public static function value(InstantPrize $prize, \DateTimeInterface $issuedAt): array
    {
        $at = Carbon::instance($issuedAt);
        $base = (int) $prize->value_pence;
        foreach (DB::table('verity_instant_boosts')->where('competition_id', $prize->competition_id)->orderBy('number')->get() as $b) {
            if (in_array($prize->key, json_decode((string) $b->prize_keys, true) ?: [], true)
                && $at->gte(Carbon::parse($b->starts_at, 'UTC')) && $at->lt(Carbon::parse($b->ends_at, 'UTC'))) {
                return ['value_pence' => self::boosted($base, $b->multiplier_bp === null ? null : (int) $b->multiplier_bp, $b->add_pence === null ? null : (int) $b->add_pence), 'boost' => (int) $b->number];
            }
        }

        return ['value_pence' => $base, 'boost' => null];
    }

    public static function boosted(int $base, ?int $multiplierBp, ?int $addPence): int
    {
        return $multiplierBp !== null ? intdiv($base * $multiplierBp, 10_000) : $base + (int) $addPence;
    }

    /**
     * The competition's boosts, for the record.
     *
     * @return list<array<string, mixed>>
     */
    public static function forRecord(Competition $competition): array
    {
        $iso = fn ($t) => Carbon::parse($t, 'UTC')->utc()->format('Y-m-d\TH:i:s\Z');

        return array_values(DB::table('verity_instant_boosts')->where('competition_id', $competition->id)->orderBy('number')->get()
            ->map(fn ($b) => ['boost' => (int) $b->number, 'prizes' => json_decode((string) $b->prize_keys, true) ?: [],
                'multiplier_bp' => $b->multiplier_bp === null ? null : (int) $b->multiplier_bp, 'add_pence' => $b->add_pence === null ? null : (int) $b->add_pence,
                'starts_at' => $iso($b->starts_at), 'ends_at' => $iso($b->ends_at), 'reason' => (string) $b->reason])->all());
    }
}
