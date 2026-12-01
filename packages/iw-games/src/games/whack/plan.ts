import type { Outcome } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng } from '../../kit/rng';

export const HOLES = 9;

export type Pop = { hole: number; at: number; up: number };

export type WhackPlan = {
  /** When and where critters pop up during the round. Tapping them is for fun only. */
  pops: Pop[];
  /** The last critter, which carries the result up with it whatever happened in the round. */
  finale: { hole: number; at: number };
  holds: { tier: string } | { empty: true };
  seed: string;
  settle: number;
};

export function planWhack({ result }: PlanInput): WhackPlan {
  const rng = createRng(`whack:${result.ticketId}`);
  const pops: Pop[] = [];
  let at = 250;
  let previous = -1;
  while (at < 4100) {
    let hole = rng.int(0, HOLES - 1);
    if (hole === previous) hole = (hole + rng.int(1, HOLES - 1)) % HOLES;
    pops.push({ hole, at, up: rng.int(900, 1150) });
    previous = hole;
    at += rng.int(380, 560);
  }
  const finale = { hole: rng.int(0, HOLES - 1), at: 5300 };
  return {
    pops,
    finale,
    holds: result.outcome.kind === 'win' ? { tier: result.outcome.prizeTierId } : { empty: true },
    seed: `whack-fx:${result.ticketId}`,
    settle: finale.at + 1300,
  };
}

export function readWhack(plan: WhackPlan): Outcome {
  return 'tier' in plan.holds ? win(plan.holds.tier) : LOSE;
}
