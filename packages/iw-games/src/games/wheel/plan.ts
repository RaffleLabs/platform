import type { Outcome, PrizeTier } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng, generateFiltered } from '../../kit/rng';

export type Segment = { tier: string } | { miss: true };

export type WheelPlan = {
  segments: Segment[];
  /** Final rotation of the wheel in degrees, clockwise. The pointer is fixed at the top. */
  finalAngle: number;
  /** Spin time in milliseconds. */
  duration: number;
  settle: number;
};

/**
 * The wheel for a competition: the same for every ticket (it depends only on the tiers).
 * Prize and "no win" segments alternate. The top prize appears once, at index 0.
 */
export function wheelSegments(tiers: readonly PrizeTier[]): Segment[] {
  const count = Math.max(8, tiers.length * 2);
  const fillers = tiers.slice(1).reverse();
  const segments: Segment[] = [];
  for (let slot = 0; slot < count / 2; slot++) {
    const tier =
      slot < tiers.length
        ? tiers[slot]!
        : fillers.length
          ? fillers[(slot - tiers.length) % fillers.length]!
          : null;
    segments.push(tier ? { tier: tier.id } : { miss: true }, { miss: true });
  }
  return segments;
}

/** The segment index under the pointer for a wheel rotation. */
export function segmentAt(angle: number, count: number): number {
  const under = (((-angle % 360) + 360) % 360) / (360 / count);
  return Math.floor(under) % count;
}

/** How far into its segment (0 = leading edge, 1 = trailing edge) the pointer sits. */
export function positionInSegment(angle: number, count: number): number {
  const under = (((-angle % 360) + 360) % 360) / (360 / count);
  return under - Math.floor(under);
}

const ringDistance = (a: number, b: number, n: number) => Math.min((a - b + n) % n, (b - a + n) % n);

/**
 * Rule 3 for the wheel. A losing stop is rejected when it is next to a top-prize segment (the wheel
 * would have crept past it or stopped just short), and any stop is rejected when the pointer rests
 * near a segment edge (it must sit clearly inside one segment).
 */
export function wheelNearMiss(
  segments: readonly Segment[],
  tiers: readonly PrizeTier[],
  angle: number,
): boolean {
  const n = segments.length;
  const pos = positionInSegment(angle, n);
  if (pos < 0.19 || pos > 0.81) return true;
  const landed = segments[segmentAt(angle, n)]!;
  if ('tier' in landed) return false;
  const top = tiers[0]!.id;
  const at = segmentAt(angle, n);
  return segments.some((s, i) => 'tier' in s && s.tier === top && ringDistance(i, at, n) < 2);
}

export function planWheel({ result, tiers }: PlanInput): WheelPlan {
  const rng = createRng(`wheel:${result.ticketId}`);
  const segments = wheelSegments(tiers);
  const n = segments.length;
  const seg = 360 / n;
  const wanted = result.outcome.kind === 'win' ? result.outcome.prizeTierId : null;
  const candidates = segments.flatMap((s, i) =>
    wanted ? ('tier' in s && s.tier === wanted ? [i] : []) : 'miss' in s ? [i] : [],
  );
  const finalAngle = generateFiltered(
    rng,
    (r) => {
      const target = r.pick(candidates);
      const centre = (target + 0.5) * seg;
      const offset = r.range(-0.3, 0.3) * seg;
      return Math.round((r.int(5, 7) * 360 - (centre + offset)) * 100) / 100;
    },
    (angle) => !wheelNearMiss(segments, tiers, angle),
  );
  const duration = rng.int(3600, 4600);
  return { segments, finalAngle, duration, settle: duration + 450 };
}

export function readWheel(plan: WheelPlan): Outcome {
  const landed = plan.segments[segmentAt(plan.finalAngle, plan.segments.length)]!;
  return 'tier' in landed ? win(landed.tier) : LOSE;
}
