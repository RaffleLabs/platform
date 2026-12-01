import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { sameOutcome } from '../src/kit/contract';
import { cellKey, tally } from '../src/kit/game';
import { balloonDefinition } from '../src/games/balloon';
import { POPS } from '../src/games/balloon/plan';
import { bingoDefinition } from '../src/games/bingo';
import { bingoNearMiss, completeLines, LINES, markedAfter, maxInAnyLine } from '../src/games/bingo/plan';
import { clawDefinition } from '../src/games/claw';
import { duckDefinition } from '../src/games/duck';
import { gemsDefinition } from '../src/games/gems';
import { gemsNearMiss, PICKS } from '../src/games/gems/plan';
import { pinataDefinition } from '../src/games/pinata';
import { plinkoDefinition } from '../src/games/plinko';
import { landingSlot, plinkoNearMiss, plinkoSlots } from '../src/games/plinko/plan';
import { slotsDefinition } from '../src/games/slots';
import { PAYLINE, slotsNearMiss } from '../src/games/slots/plan';
import { whackDefinition } from '../src/games/whack';
import { HOLES } from '../src/games/whack/plan';
import { wheelDefinition } from '../src/games/wheel';
import { positionInSegment, segmentAt, wheelNearMiss, wheelSegments } from '../src/games/wheel/plan';
import { inputFor, makeResults, TIER_SETS } from './helpers';

const LOSSES = 1500;

describe('Spin the Wheel', () => {
  it('a losing spin never stops next to the top prize or near a segment edge', () => {
    for (const tiers of TIER_SETS) {
      const segments = wheelSegments(tiers);
      const n = segments.length;
      const tops = segments.flatMap((s, i) => ('tier' in s && s.tier === tiers[0]!.id ? [i] : []));
      expect(tops).toHaveLength(1);
      for (const [i, r] of makeResults(`wheel:nm:${tiers.length}`, tiers, LOSSES, 'lose').entries()) {
        const plan = wheelDefinition.plan(inputFor(wheelDefinition, r, tiers, i));
        const at = segmentAt(plan.finalAngle, n);
        expect('miss' in plan.segments[at]!).toBe(true);
        for (const t of tops) expect(Math.min((at - t + n) % n, (t - at + n) % n)).toBeGreaterThanOrEqual(2);
        const pos = positionInSegment(plan.finalAngle, n);
        expect(pos).toBeGreaterThan(0.19);
        expect(pos).toBeLessThan(0.81);
        expect(wheelNearMiss(plan.segments, tiers, plan.finalAngle)).toBe(false);
      }
    }
  });
  it('every tier has a segment, wins rest clearly inside it, and the wheel is the same for every ticket', () => {
    for (const tiers of TIER_SETS) {
      const segments = wheelSegments(tiers);
      for (const t of tiers) expect(segments.some((s) => 'tier' in s && s.tier === t.id)).toBe(true);
      for (const r of makeResults(`wheel:w:${tiers.length}`, tiers, 400, 'win')) {
        const plan = wheelDefinition.plan(inputFor(wheelDefinition, r, tiers));
        expect(plan.segments).toEqual(segments);
        expect(plan.finalAngle).toBeGreaterThan(360 * 4);
        expect(plan.duration).toBeGreaterThanOrEqual(1500);
        expect(plan.duration).toBeLessThanOrEqual(4600);
      }
    }
  });
  it('the filter rejects a stop beside the top prize', () => {
    const tiers = TIER_SETS[2]!;
    const segments = wheelSegments(tiers);
    const seg = 360 / segments.length;
    expect(wheelNearMiss(segments, tiers, -(1.5 * seg))).toBe(true);
    expect(wheelNearMiss(segments, tiers, -(3.5 * seg))).toBe(false);
    expect(wheelNearMiss(segments, tiers, -(3.02 * seg))).toBe(true);
  });
});

describe('Gems', () => {
  it('no losing board shows three of a kind or two top-prize gems', () => {
    for (const tiers of TIER_SETS) {
      for (const [i, r] of makeResults(`gems:nm:${tiers.length}`, tiers, LOSSES, 'lose').entries()) {
        const plan = gemsDefinition.plan(inputFor(gemsDefinition, r, tiers, i));
        const counts = tally(plan.picks);
        expect(plan.picks).toHaveLength(PICKS);
        expect(Math.max(...counts.values())).toBeLessThanOrEqual(2);
        expect(counts.get(`t:${tiers[0]!.id}`) ?? 0).toBeLessThanOrEqual(1);
        expect(gemsNearMiss(plan.picks, tiers, null)).toBe(false);
      }
    }
  });
  it('a win shows exactly three of the winning gem, the third on the last pick; the tile chosen never matters', () => {
    for (const tiers of TIER_SETS) {
      for (const r of makeResults(`gems:w:${tiers.length}`, tiers, 500, 'win')) {
        const plan = gemsDefinition.plan(inputFor(gemsDefinition, r, tiers));
        const id = (r.outcome as { prizeTierId: string }).prizeTierId;
        expect(tally(plan.picks).get(`t:${id}`)).toBe(3);
        expect(cellKey(plan.picks[PICKS - 1]!)).toBe(`t:${id}`);
        // The plan holds gems by pick order only: there is no tile -> gem mapping to influence.
        expect(Object.keys(plan).sort()).toEqual(['autoTiles', 'gaps', 'picks', 'settle']);
        expect(new Set(plan.autoTiles).size).toBe(PICKS);
      }
    }
  });
});

describe('Slots', () => {
  for (const reels of [3, 5] as const) {
    it(`${reels} reels: finishes on the given result for 5,000 results`, () => {
      let n = 0;
      for (const tiers of TIER_SETS) {
        for (const [i, r] of makeResults(`slots:${reels}:${tiers.length}`, tiers, 1250).entries()) {
          const plan = slotsDefinition.plan(inputFor(slotsDefinition, r, tiers, i, { reels }));
          expect(plan.reels).toBe(reels);
          expect(sameOutcome(slotsDefinition.read(plan, tiers), r.outcome)).toBe(true);
          n++;
        }
      }
      expect(n).toBe(5000);
    });
    it(`${reels} reels: losing windows never tease`, () => {
      for (const tiers of TIER_SETS) {
        const top = `t:${tiers[0]!.id}`;
        for (const [i, r] of makeResults(
          `slots:nm:${reels}:${tiers.length}`,
          tiers,
          LOSSES,
          'lose',
        ).entries()) {
          const plan = slotsDefinition.plan(inputFor(slotsDefinition, r, tiers, i, { reels }));
          for (const window of [plan.window, plan.start]) {
            const line = window.map((reel) => reel[PAYLINE]!);
            const counts = [...tally(line).values()];
            expect(Math.max(...counts)).toBeLessThanOrEqual(reels === 3 ? 1 : 2);
            expect(tally(window.flat()).get(top) ?? 0).toBeLessThanOrEqual(1);
            for (const row of [0, 2])
              expect(Math.max(...tally(window.map((reel) => reel[row]!)).values())).toBeLessThan(reels - 1);
            expect(slotsNearMiss(window, tiers, null)).toBe(false);
          }
        }
      }
    });
  }
  it('a winning payline is the only place the winning symbol shows; reels stop left to right', () => {
    const tiers = TIER_SETS[2]!;
    for (const r of makeResults('slots:w', tiers, 800, 'win')) {
      const plan = slotsDefinition.plan(inputFor(slotsDefinition, r, tiers));
      const id = (r.outcome as { prizeTierId: string }).prizeTierId;
      expect(tally(plan.window.flat()).get(`t:${id}`)).toBe(3);
      expect(plan.stops.slice().sort((a, b) => a - b)).toEqual(plan.stops);
      expect(plan.settle).toBeLessThanOrEqual(4500);
    }
  });
  it('the filter rejects two top symbols with the third just off the line', () => {
    const tiers = TIER_SETS[2]!;
    const J = { tier: tiers[0]!.id };
    const d = (s: string) => ({ decoy: s });
    expect(
      slotsNearMiss(
        [
          [d('a'), J, d('b')],
          [d('c'), J, d('d')],
          [J, d('e'), d('f')],
        ],
        tiers,
        null,
      ),
    ).toBe(true);
    expect(
      slotsNearMiss(
        [
          [d('a'), J, d('b')],
          [d('c'), d('e'), d('d')],
          [d('g'), d('h'), d('f')],
        ],
        tiers,
        null,
      ),
    ).toBe(false);
  });
});

describe('Plinko', () => {
  it('a losing ball never lands beside the top prize; the path always ends in the scripted slot', () => {
    for (const tiers of TIER_SETS) {
      const slots = plinkoSlots(tiers);
      const top = slots.findIndex((s) => 'tier' in s && s.tier === tiers[0]!.id);
      for (const t of tiers) expect(slots.some((s) => 'tier' in s && s.tier === t.id)).toBe(true);
      for (const [i, r] of makeResults(`plinko:nm:${tiers.length}`, tiers, LOSSES, 'lose').entries()) {
        const plan = plinkoDefinition.plan(inputFor(plinkoDefinition, r, tiers, i));
        const at = landingSlot(plan.path);
        expect(plan.path).toHaveLength(slots.length - 1);
        expect(plan.hops).toHaveLength(plan.path.length + 1);
        expect('miss' in plan.slots[at]!).toBe(true);
        expect(Math.abs(at - top)).toBeGreaterThanOrEqual(2);
        expect(plinkoNearMiss(plan.slots, tiers, plan.path)).toBe(false);
        expect(plan.settle).toBeLessThanOrEqual(4600);
      }
    }
  });
  it('paths vary between tickets that land in the same slot (no obvious steering)', () => {
    const tiers = TIER_SETS[2]!;
    const paths = new Set(
      makeResults('plinko:vary', tiers, 300, 'lose').map((r) =>
        plinkoDefinition.plan(inputFor(plinkoDefinition, r, tiers)).path.join(''),
      ),
    );
    expect(paths.size).toBeGreaterThan(60);
  });
});

describe('Bingo', () => {
  it('a losing card never has more than 3 marked in any line', () => {
    for (const tiers of TIER_SETS) {
      for (const [i, r] of makeResults(`bingo:nm:${tiers.length}`, tiers, LOSSES, 'lose').entries()) {
        const plan = bingoDefinition.plan(inputFor(bingoDefinition, r, tiers, i));
        const marked = markedAfter(plan.card, plan.calls);
        expect(maxInAnyLine(marked)).toBeLessThanOrEqual(3);
        expect(completeLines(marked)).toHaveLength(0);
        expect(plan.linePrize).toBeNull();
        expect(bingoNearMiss(plan.card, plan.calls, false)).toBe(false);
      }
    }
  });
  it('a win completes exactly one line, on the last call; cards are valid 75-ball cards', () => {
    const tiers = TIER_SETS[2]!;
    for (const r of makeResults('bingo:w', tiers, 1000, 'win')) {
      const plan = bingoDefinition.plan(inputFor(bingoDefinition, r, tiers));
      expect(completeLines(markedAfter(plan.card, plan.calls))).toHaveLength(1);
      expect(completeLines(markedAfter(plan.card, plan.calls, plan.calls.length - 1))).toHaveLength(0);
      expect(new Set(plan.calls).size).toBe(plan.calls.length);
      plan.card.forEach((n, i) => {
        if (i === 12) return expect(n).toBe(0);
        expect(n).toBeGreaterThan((i % 5) * 15);
        expect(n).toBeLessThanOrEqual((i % 5) * 15 + 15);
      });
      expect(new Set(plan.card).size).toBe(25);
    }
    expect(LINES).toHaveLength(12);
  });
});

describe('Piñata and Whack-a-Mole (no skill implied)', () => {
  it('the number of hits and the round are fixed by the ticket, and never depend on the outcome', () => {
    const tiers = TIER_SETS[2]!;
    const hitsByOutcome = { win: new Set<number>(), lose: new Set<number>() };
    for (const kind of ['win', 'lose'] as const) {
      for (const r of makeResults(`fx:${kind}`, tiers, 600, kind)) {
        const p = pinataDefinition.plan(inputFor(pinataDefinition, r, tiers));
        expect(p.hits).toBeGreaterThanOrEqual(3);
        expect(p.hits).toBeLessThanOrEqual(5);
        hitsByOutcome[kind].add(p.hits);
        const w = whackDefinition.plan(inputFor(whackDefinition, r, tiers));
        expect(w.finale.hole).toBeLessThan(HOLES);
        expect(w.pops.every((pop) => pop.at + pop.up < w.finale.at)).toBe(true);
        expect(w.settle).toBeLessThan(7000);
      }
    }
    // Wins and losses use the same range of hit counts: an easy piñata does not signal a win.
    expect([...hitsByOutcome.win].sort()).toEqual([...hitsByOutcome.lose].sort());
  });
  it('plans carry no score, and the stages take no input that could reach the outcome', async () => {
    const { readFileSync } = await import('node:fs');
    const { join } = await import('node:path');
    for (const game of ['pinata', 'whack']) {
      const stage = readFileSync(join(__dirname, `../src/games/${game}/Stage.tsx`), 'utf8').toLowerCase();
      expect(stage).not.toMatch(/score|points|combo|streak/);
    }
    // No stage anywhere is handed the result: they only ever see a plan.
    for (const game of [
      'scratch',
      'wheel',
      'gems',
      'slots',
      'plinko',
      'bingo',
      'pinata',
      'whack',
      'claw',
      'duck',
      'balloon',
    ]) {
      const stage = readFileSync(join(__dirname, `../src/games/${game}/Stage.tsx`), 'utf8');
      expect(stage, game).not.toMatch(/\bresult\b|TicketResult|\.outcome\b/);
    }
  });
});

describe('Claw Machine, Hook a Duck and Balloon Pop (the choice never matters)', () => {
  it('a plan holds one find for the whole ticket, not one per capsule, duck or balloon', () => {
    for (const tiers of TIER_SETS) {
      for (const [i, r] of makeResults(`pick:${tiers.length}`, tiers, LOSSES).entries()) {
        const won = r.outcome.kind === 'win';
        const claw = clawDefinition.plan(inputFor(clawDefinition, r, tiers, i));
        const duck = duckDefinition.plan(inputFor(duckDefinition, r, tiers, i));
        const balloon = balloonDefinition.plan(inputFor(balloonDefinition, r, tiers, i));
        // Nothing in the machine or the pond is marked as a prize: there is no "right" one to miss.
        for (const c of claw.capsules) expect(Object.keys(c).sort()).toEqual(['c', 'row', 'x']);
        expect(duck.colors.every((c) => typeof c === 'number')).toBe(true);
        expect('tier' in claw.inside).toBe(won);
        expect('tier' in duck.under).toBe(won);
        // Balloons: a loss is exactly three empty balloons; a win shows empties and then its prize,
        // and nothing after it. No plan ever shows a prize the ticket did not win.
        const prizes = balloon.finds.filter((f) => 'tier' in f);
        expect(prizes).toHaveLength(won ? 1 : 0);
        expect(balloon.finds.length).toBeLessThanOrEqual(POPS);
        if (won) expect('tier' in balloon.finds.at(-1)!).toBe(true);
        else expect(balloon.finds).toHaveLength(POPS);
      }
    }
  });
  it('the claw always comes back with a capsule: its trip takes the same time for a win and a loss', () => {
    const tiers = TIER_SETS[2]!;
    const settle = new Set<number>();
    for (const [i, r] of makeResults('claw:trip', tiers, 400).entries())
      settle.add(clawDefinition.plan(inputFor(clawDefinition, r, tiers, i)).settle);
    expect(settle.size).toBe(1);
    const stage = readFileSync(join(__dirname, '../src/games/claw/Stage.tsx'), 'utf8').toLowerCase();
    expect(stage).not.toMatch(/slip|miss|fail|almost/);
  });
});
