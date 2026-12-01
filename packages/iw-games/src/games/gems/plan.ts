import type { Outcome, PrizeTier } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { Cell, PlanInput } from '../../kit/game';
import { cellPool, isTier, tally } from '../../kit/game';
import { createRng, generateFiltered } from '../../kit/rng';

export const TILES = 16;
export const PICKS = 6;

export type GemsPlan = {
  /**
   * What the 1st, 2nd, ... 6th tile opened reveals. The gem belongs to the pick, not to the tile,
   * so which tiles the player chooses cannot change anything.
   */
  picks: Cell[];
  /** The tiles the stage opens when it plays itself (replay, idle). */
  autoTiles: number[];
  gaps: number[];
  settle: number;
};

export function matchedGem(picks: readonly Cell[]): string | null {
  const triples = [...tally(picks)].filter(([key, n]) => n >= 3 && key.startsWith('t:'));
  if (triples.length > 1) throw new Error('Gems board shows more than one match');
  return triples.length ? triples[0]![0].slice(2) : null;
}

/**
 * Rule 3 for Gems: only the winning gem may appear three times (exactly three); nothing else
 * appears more than twice; and the top prize's gem never appears twice without winning.
 */
export function gemsNearMiss(
  picks: readonly Cell[],
  tiers: readonly PrizeTier[],
  winner: string | null,
): boolean {
  const top = tiers[0]!.id;
  for (const [key, n] of tally(picks)) {
    const isWinner = winner !== null && key === `t:${winner}`;
    if (isWinner ? n !== 3 : n >= 3) return true;
    if (!isWinner && key === `t:${top}` && n >= 2) return true;
  }
  return false;
}

export function planGems({ result, tiers, config, skin }: PlanInput): GemsPlan {
  const rng = createRng(`gems:${result.ticketId}`);
  const winner = result.outcome.kind === 'win' ? result.outcome.prizeTierId : null;
  const pool = cellPool(tiers, skin, config, 6);
  const picks = generateFiltered(
    rng,
    (r) => {
      const others = r.shuffle(
        pool.filter((c) => winner === null || !isTier(c, winner)).flatMap((c) => [c, c]),
      );
      if (!winner) return others.slice(0, PICKS);
      // The third matching gem always arrives on the last pick, so every pick stays live.
      const early = r.shuffle<Cell>([{ tier: winner }, { tier: winner }, ...others.slice(0, PICKS - 3)]);
      return [...early, { tier: winner }];
    },
    (c) => c.length === PICKS && !gemsNearMiss(c, tiers, winner),
  );
  const t = rng.fork('timing');
  return {
    picks,
    autoTiles: t.shuffle(Array.from({ length: TILES }, (_, i) => i)).slice(0, PICKS),
    gaps: picks.map((_, i) => (i === 0 ? 500 : t.int(420, 640))),
    settle: 800,
  };
}

export function readGems(plan: GemsPlan): Outcome {
  const tier = matchedGem(plan.picks);
  return tier ? win(tier) : LOSE;
}
