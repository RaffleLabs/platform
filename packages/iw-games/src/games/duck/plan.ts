import type { Outcome } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng } from '../../kit/rng';

export const DUCKS = 7;

export type DuckPlan = {
  /**
   * What is written under the duck that gets hooked. It belongs to the ticket, not to a duck:
   * whichever duck the player hooks, this is what is underneath it.
   */
  under: { tier: string } | { empty: true };
  /** Colour index of each duck. */
  colors: number[];
  /** The duck that is hooked when nobody is choosing. */
  auto: number;
  settle: number;
};

export function planDuck({ result }: PlanInput): DuckPlan {
  const rng = createRng(`duck:${result.ticketId}`);
  return {
    under: result.outcome.kind === 'win' ? { tier: result.outcome.prizeTierId } : { empty: true },
    colors: Array.from({ length: DUCKS }, () => rng.int(0, 3)),
    auto: rng.int(0, DUCKS - 1),
    settle: 2500,
  };
}

/** What the underside of the hooked duck shows. */
export function readDuck(plan: DuckPlan): Outcome {
  return 'tier' in plan.under ? win(plan.under.tier) : LOSE;
}
