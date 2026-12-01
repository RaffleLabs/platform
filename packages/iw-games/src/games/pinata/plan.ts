import type { Outcome } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng } from '../../kit/rng';

export type PinataPlan = {
  /** How many hits it takes to burst. Fixed by the ticket: hitting harder or faster changes nothing. */
  hits: number;
  /** What falls out. */
  inside: { tier: string } | { empty: true };
  /** Which way each hit swings the piñata (-1 left, 1 right). */
  swings: number[];
  gaps: number[];
  /** Seeds the confetti, cracks and sweets so a replay bursts the same way. */
  seed: string;
  settle: number;
};

export function planPinata({ result }: PlanInput): PinataPlan {
  const rng = createRng(`pinata:${result.ticketId}`);
  const hits = rng.int(3, 5);
  return {
    hits,
    inside: result.outcome.kind === 'win' ? { tier: result.outcome.prizeTierId } : { empty: true },
    swings: Array.from({ length: hits }, () => (rng.next() < 0.5 ? -1 : 1)),
    gaps: Array.from({ length: hits }, (_, i) => (i === 0 ? 600 : rng.int(620, 820))),
    seed: `pinata-fx:${result.ticketId}`,
    settle: 1700,
  };
}

export function readPinata(plan: PinataPlan): Outcome {
  return 'tier' in plan.inside ? win(plan.inside.tier) : LOSE;
}
