import type { Outcome, PrizeTier } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng, generateFiltered } from '../../kit/rng';

export type Slot = { tier: string } | { miss: true };

export type PlinkoPlan = {
  slots: Slot[];
  /** One entry per peg row: 0 = the ball bounces left, 1 = right. The path is scripted, not simulated. */
  path: (0 | 1)[];
  /** Milliseconds for each hop: the first drop, peg to peg, and the last fall into the slot. */
  hops: number[];
  settle: number;
};

/**
 * The board for a competition (depends only on the tiers). Prize and empty slots alternate, the
 * top prize sits second from the left, and the remaining prizes run left to right by rank.
 */
export function plinkoSlots(tiers: readonly PrizeTier[]): Slot[] {
  const count = tiers.length <= 4 ? 9 : tiers.length * 2 + 1;
  const fillers = tiers.slice(1).reverse();
  return Array.from({ length: count }, (_, i): Slot => {
    if (i % 2 === 0) return { miss: true };
    const k = (i - 1) / 2;
    const tier =
      k < tiers.length ? tiers[k]! : fillers.length ? fillers[(k - tiers.length) % fillers.length]! : null;
    return tier ? { tier: tier.id } : { miss: true };
  });
}

export const landingSlot = (path: readonly number[]) => path.reduce<number>((a, b) => a + b, 0);

/**
 * Rule 3 for Plinko. A losing ball never lands beside a top-prize slot. Because its last peg then
 * sits at least a full slot away from the top prize, it can never look as if it nearly dropped in.
 */
export function plinkoNearMiss(
  slots: readonly Slot[],
  tiers: readonly PrizeTier[],
  path: readonly number[],
): boolean {
  const at = landingSlot(path);
  if ('tier' in slots[at]!) return false;
  const top = tiers[0]!.id;
  return slots.some((s, i) => 'tier' in s && s.tier === top && Math.abs(i - at) < 2);
}

export function planPlinko({ result, tiers }: PlanInput): PlinkoPlan {
  const rng = createRng(`plinko:${result.ticketId}`);
  const slots = plinkoSlots(tiers);
  const rows = slots.length - 1;
  const wanted = result.outcome.kind === 'win' ? result.outcome.prizeTierId : null;
  const candidates = slots.flatMap((s, i) =>
    wanted ? ('tier' in s && s.tier === wanted ? [i] : []) : 'miss' in s ? [i] : [],
  );
  const path = generateFiltered(
    rng,
    (r) => {
      const target = r.pick(candidates);
      return r.shuffle(Array.from({ length: rows }, (_, i): 0 | 1 => (i < target ? 1 : 0)));
    },
    (p) => !plinkoNearMiss(slots, tiers, p),
  );
  const t = rng.fork('timing');
  const per = Math.max(150, Math.round(2400 / rows));
  const hops = [420, ...Array.from({ length: rows - 1 }, () => t.int(per - 30, per + 40)), 380];
  return { slots, path, hops, settle: hops.reduce((a, b) => a + b, 0) + 650 };
}

export function readPlinko(plan: PlinkoPlan): Outcome {
  const slot = plan.slots[landingSlot(plan.path)]!;
  return 'tier' in slot ? win(slot.tier) : LOSE;
}
