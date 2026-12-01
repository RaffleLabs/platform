import type { Outcome, PrizeTier } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { Cell, PlanInput } from '../../kit/game';
import { cellKey, cellPool, isTier, tally } from '../../kit/game';
import { createRng, generateFiltered } from '../../kit/rng';

export const PANELS = 9;

export type ScratchPlan = {
  /** What is under each of the 9 panels, row by row. */
  cells: Cell[];
  /** The order panels uncover themselves in when the stage plays itself. */
  autoOrder: number[];
  /** Milliseconds before each automatic uncover. */
  gaps: number[];
  settle: number;
};

/** The tier whose symbol appears three or more times, if any. Throws on an ambiguous card. */
export function matchedTier(cells: readonly Cell[]): string | null {
  const triples = [...tally(cells)].filter(([key, n]) => n >= 3 && key.startsWith('t:'));
  if (triples.length > 1) throw new Error('Scratch card shows more than one match');
  return triples.length ? triples[0]![0].slice(2) : null;
}

/**
 * Rule 3 for scratch cards. A card is rejected when:
 *  - any symbol other than the winning one appears 3+ times (it would read as a second match);
 *  - a decoy appears 3+ times (it would read as a win);
 *  - the top prize's symbol appears twice without winning ("so close" to the jackpot).
 */
export function scratchNearMiss(
  cells: readonly Cell[],
  tiers: readonly PrizeTier[],
  winner: string | null,
): boolean {
  const top = tiers[0]!.id;
  for (const [key, n] of tally(cells)) {
    const isWinner = winner !== null && key === `t:${winner}`;
    if (isWinner ? n !== 3 : n >= 3) return true;
    if (!isWinner && key === `t:${top}` && n >= 2) return true;
  }
  return false;
}

export function planScratch({ result, tiers, config, skin }: PlanInput): ScratchPlan {
  const rng = createRng(`scratch:${result.ticketId}`);
  const winner = result.outcome.kind === 'win' ? result.outcome.prizeTierId : null;
  const pool = cellPool(tiers, skin, config, 7);
  const cells = generateFiltered(
    rng,
    (r) => {
      const fill = r.shuffle(
        pool.filter((c) => !isTier(c, winner ?? undefined) || winner === null).flatMap((c) => [c, c]),
      );
      const picked: Cell[] = winner ? [{ tier: winner }, { tier: winner }, { tier: winner }] : [];
      return r.shuffle([...picked, ...fill.slice(0, PANELS - picked.length)]);
    },
    (c) => c.length === PANELS && !scratchNearMiss(c, tiers, winner),
  );
  const t = rng.fork('timing');
  return {
    cells,
    autoOrder: t.shuffle(cells.map((_, i) => i)),
    gaps: cells.map((_, i) => (i === 0 ? 500 : t.int(240, 420))),
    settle: 750,
  };
}

export function readScratch(plan: ScratchPlan): Outcome {
  const tier = matchedTier(plan.cells);
  return tier ? win(tier) : LOSE;
}

export { cellKey };
