import type { Outcome } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng } from '../../kit/rng';

export type Capsule = { x: number; row: 0 | 1; c: number };

export type ClawPlan = {
  /**
   * What is inside the capsule the claw brings back. It belongs to the ticket, not to a capsule:
   * wherever the claw is sent, the capsule it returns with holds this. The claw always comes back
   * with a capsule; it never drops one.
   */
  inside: { tier: string } | { empty: true };
  /** The capsules in the machine: x is 0..1 across the glass; row 0 is the top of the pile. */
  capsules: Capsule[];
  /** Where the claw starts (0..1 across the glass). */
  start: number;
  settle: number;
};

export function planClaw({ result }: PlanInput): ClawPlan {
  const rng = createRng(`claw:${result.ticketId}`);
  const row = (n: number, from: number, step: number, r: 0 | 1): Capsule[] =>
    Array.from({ length: n }, (_, i) => ({
      x: from + i * step + rng.range(-0.012, 0.012),
      row: r,
      c: rng.int(0, 4),
    }));
  return {
    inside: result.outcome.kind === 'win' ? { tier: result.outcome.prizeTierId } : { empty: true },
    capsules: [...row(4, 0.45, 0.15, 0), ...row(5, 0.38, 0.135, 1)],
    start: rng.range(0.45, 0.85),
    settle: 3900,
  };
}

/** What is inside the capsule the claw brought back. */
export function readClaw(plan: ClawPlan): Outcome {
  return 'tier' in plan.inside ? win(plan.inside.tier) : LOSE;
}
