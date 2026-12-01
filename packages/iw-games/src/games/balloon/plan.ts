import type { Outcome } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng } from '../../kit/rng';

export const BALLOONS = 12;
/** The most balloons a ticket lets the player pop. */
export const POPS = 3;

export type Find = { tier: string } | { empty: true };

export type BalloonPlan = {
  /**
   * What each pop uncovers, in the order the pops happen. It belongs to the pop, not to a balloon:
   * whichever balloons the player chooses, the first pop shows finds[0], the second finds[1], and
   * so on. A winning ticket ends on its prize; a losing ticket is three empty balloons.
   */
  finds: Find[];
  /** Colour index of each balloon. */
  colors: number[];
  /** The order balloons are popped when nobody is choosing. */
  autoOrder: number[];
  gaps: number[];
  settle: number;
};

export function planBalloon({ result }: PlanInput): BalloonPlan {
  const rng = createRng(`balloon:${result.ticketId}`);
  const empties = result.outcome.kind === 'win' ? rng.int(0, POPS - 1) : POPS;
  const finds: Find[] = Array.from({ length: empties }, () => ({ empty: true }));
  if (result.outcome.kind === 'win') finds.push({ tier: result.outcome.prizeTierId });
  return {
    finds,
    colors: Array.from({ length: BALLOONS }, () => rng.int(0, 5)),
    autoOrder: rng.shuffle(Array.from({ length: BALLOONS }, (_, i) => i)),
    gaps: finds.map((_, i) => (i === 0 ? 600 : rng.int(620, 780))),
    settle: 1100,
  };
}

/** What the popped balloons show: the prize one of them held, or nothing. */
export function readBalloon(plan: BalloonPlan): Outcome {
  const prize = plan.finds.find((f): f is { tier: string } => 'tier' in f);
  return prize ? win(prize.tier) : LOSE;
}
