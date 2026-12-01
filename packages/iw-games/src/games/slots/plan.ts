import type { Outcome, PrizeTier } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { Cell, PlanInput } from '../../kit/game';
import { cellKey, cellPool, isTier } from '../../kit/game';
import { createRng, generateFiltered } from '../../kit/rng';
import type { Rng } from '../../kit/rng';

export const ROWS = 3;
export const PAYLINE = 1;

export type SlotsPlan = {
  reels: number;
  /** What each reel stops on: window[reel][row], row 1 is the payline. */
  window: Cell[][];
  /** What each reel shows before the spin. */
  start: Cell[][];
  /** The symbols that roll past on each reel, between `start` and `window`. */
  strips: Cell[][];
  /** Milliseconds after the spin starts at which each reel stops, left to right. */
  stops: number[];
  settle: number;
};

const count = (cells: readonly Cell[], key: string) => cells.filter((c) => cellKey(c) === key).length;
const maxSame = (cells: readonly Cell[]) => Math.max(...cells.map((c) => count(cells, cellKey(c))));

/**
 * Rule 3 for Slots, applied to the stopped window.
 * On a loss: the payline shows no pair at all on 3 reels (on 5 reels: nothing three times), the
 * top-prize symbol is visible at most once anywhere, and no diagonal lines up.
 * Always: the rows above and below the payline never line up or come one short of lining up, and
 * a winning payline shows the winning symbol on every reel and nowhere else.
 */
export function slotsNearMiss(
  window: readonly (readonly Cell[])[],
  tiers: readonly PrizeTier[],
  winner: string | null,
): boolean {
  const n = window.length;
  const row = (r: number) => window.map((reel) => reel[r]!);
  const all = window.flat();
  const top = `t:${tiers[0]!.id}`;
  const line = row(PAYLINE);
  for (const r of [0, 2]) if (maxSame(row(r)) >= n - 1) return true;
  if (window.some((reel) => new Set(reel.map(cellKey)).size !== ROWS)) return true;
  if (winner) {
    if (!line.every((c) => isTier(c, winner))) return true;
    if (count(all, `t:${winner}`) !== n) return true;
    return top !== `t:${winner}` && count(all, top) > 1;
  }
  if (maxSame(line) >= (n === 3 ? 2 : 3)) return true;
  if (count(line, top) >= 2 || count(all, top) > 1) return true;
  if (n === 3) {
    const diag = [window[0]![0]!, window[1]![1]!, window[2]![2]!];
    const anti = [window[0]![2]!, window[1]![1]!, window[2]![0]!];
    if (maxSame(diag) === 3 || maxSame(anti) === 3) return true;
  }
  return false;
}

function makeWindow(r: Rng, pool: readonly Cell[], reels: number, winner: string | null): Cell[][] {
  const others = pool.filter((c) => winner === null || !isTier(c, winner));
  const line: Cell[] = winner
    ? Array.from({ length: reels }, () => ({ tier: winner }))
    : r.shuffle(reels === 3 ? others : others.flatMap((c) => [c, c])).slice(0, reels);
  return line.map((mid) => {
    const rest = r.shuffle(others.filter((c) => cellKey(c) !== cellKey(mid)));
    return [rest[0]!, mid, rest[1]!];
  });
}

export function planSlots({ result, tiers, config, skin }: PlanInput): SlotsPlan {
  const rng = createRng(`slots:${result.ticketId}`);
  const reels = config.reels;
  const winner = result.outcome.kind === 'win' ? result.outcome.prizeTierId : null;
  const pool = cellPool(tiers, skin, config, 8);
  const window = generateFiltered(
    rng,
    (r) => makeWindow(r, pool, reels, winner),
    (w) => !slotsNearMiss(w, tiers, winner),
  );
  const cosmetic = rng.fork('cosmetic');
  // The resting position before the spin obeys the same rules as a loss: it never teases either.
  const start = generateFiltered(
    cosmetic,
    (r) => makeWindow(r, pool, reels, null),
    (w) => !slotsNearMiss(w, tiers, null),
  );
  const strips = Array.from({ length: reels }, (_, i) =>
    Array.from({ length: 12 + i * 5 }, () => cosmetic.pick(pool)),
  );
  const stops = Array.from(
    { length: reels },
    (_, i) => 1500 + i * (reels === 3 ? 520 : 380) + cosmetic.int(0, 120),
  );
  return { reels, window, start, strips, stops, settle: stops[reels - 1]! + 750 };
}

export function readSlots(plan: SlotsPlan): Outcome {
  const line = plan.window.map((reel) => reel[PAYLINE]!);
  const first = line[0]!;
  return 'tier' in first && line.every((c) => isTier(c, first.tier)) ? win(first.tier) : LOSE;
}
