import { describe, expect, it } from 'vitest';
import { tally } from '../src/kit/game';
import { scratchDefinition as def } from '../src/games/scratch';
import { matchedTier, readScratch, scratchNearMiss } from '../src/games/scratch/plan';
import { inputFor, makeResults, TIER_SETS } from './helpers';

describe('scratch card near-miss rules', () => {
  it('no losing card shows two top-prize symbols or three of anything, over thousands of losses', () => {
    let n = 0;
    for (const tiers of TIER_SETS) {
      for (const [i, r] of makeResults(`scratch:nm:${tiers.length}`, tiers, 1500, 'lose').entries()) {
        const plan = def.plan(inputFor(def, r, tiers, i));
        const counts = tally(plan.cells);
        expect(Math.max(...counts.values())).toBeLessThanOrEqual(2);
        expect(counts.get(`t:${tiers[0]!.id}`) ?? 0).toBeLessThanOrEqual(1);
        expect(scratchNearMiss(plan.cells, tiers, null)).toBe(false);
        expect(plan.cells).toHaveLength(9);
        n++;
      }
    }
    expect(n).toBe(6000);
  });

  it('a winning card shows exactly three of the winning symbol and no second match or top-prize tease', () => {
    for (const tiers of TIER_SETS) {
      for (const [i, r] of makeResults(`scratch:win:${tiers.length}`, tiers, 1000, 'win').entries()) {
        const plan = def.plan(inputFor(def, r, tiers, i));
        const winner = matchedTier(plan.cells)!;
        const counts = tally(plan.cells);
        expect(counts.get(`t:${winner}`)).toBe(3);
        for (const [key, c] of counts) if (key !== `t:${winner}`) expect(c).toBeLessThanOrEqual(2);
        if (winner !== tiers[0]!.id) expect(counts.get(`t:${tiers[0]!.id}`) ?? 0).toBeLessThanOrEqual(1);
      }
    }
  });

  it('the filter itself rejects near-misses', () => {
    const tiers = TIER_SETS[2]!;
    const top = { tier: tiers[0]!.id };
    const d = (s: string) => ({ decoy: s });
    expect(
      scratchNearMiss([top, top, d('a'), d('b'), d('c'), d('d'), d('e'), d('f'), d('g')], tiers, null),
    ).toBe(true);
    expect(
      scratchNearMiss([d('a'), d('a'), d('a'), d('b'), d('c'), d('d'), d('e'), d('f'), d('g')], tiers, null),
    ).toBe(true);
    expect(
      scratchNearMiss([top, d('a'), d('a'), d('b'), d('b'), d('c'), d('c'), d('d'), d('d')], tiers, null),
    ).toBe(false);
  });

  it('refuses to read an ambiguous card', () => {
    const a = { tier: 'tier-1' };
    const b = { tier: 'tier-2' };
    expect(() =>
      readScratch({ cells: [a, a, a, b, b, b, a, b, a], autoOrder: [], gaps: [], settle: 0 }),
    ).toThrow();
  });
});
