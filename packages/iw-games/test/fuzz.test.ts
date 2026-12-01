import { describe, expect, it } from 'vitest';
import { parseConfig } from '../src/kit/config';
import type { GameConfigInput } from '../src/kit/config';
import { normaliseTiers, outcomeKey, sameOutcome } from '../src/kit/contract';
import type { PrizeTier, TicketResult } from '../src/kit/contract';
import { tierSymbolMap } from '../src/kit/game';
import { createRng } from '../src/kit/rng';
import { DEFS } from './defs';

/**
 * Audit fuzz: every game, every skin, 1 to 20 prize tiers (with tied and gapped ranks), operator
 * symbol overrides, odd ticket ids, 3 and 5 reels. Each plan must be made without throwing, show
 * exactly its result, contain only finite numbers, and finish in a sensible time.
 */
const ODD_IDS = [
  '0',
  ' ',
  'a',
  '🎟️',
  'x'.repeat(300),
  '00000000-0000-0000-0000-000000000000',
  '-1',
  'null',
  '1e9',
  'ticket\n2',
];

function tiersFor(n: number, r: ReturnType<typeof createRng>): PrizeTier[] {
  // Ranks with ties and gaps, ids that are awkward on purpose.
  return normaliseTiers(
    Array.from({ length: n }, (_, i) => ({
      id: i % 3 === 0 ? `t:${i}` : i % 3 === 1 ? `d:${i}` : `tier ${i}`,
      name: `Prize ${i}`,
      rank: 1 + Math.floor(i / 2) * r.int(1, 3),
    })),
  );
}

function finite(value: unknown, path = 'plan'): void {
  if (typeof value === 'number') {
    if (!Number.isFinite(value)) throw new Error(`${path} is ${value}`);
  } else if (Array.isArray(value)) value.forEach((v, i) => finite(v, `${path}[${i}]`));
  else if (value && typeof value === 'object')
    for (const [k, v] of Object.entries(value)) finite(v, `${path}.${k}`);
}

describe.each(DEFS.map((d) => [d.id, d] as const))('fuzz %s', (_id, def) => {
  it('plans every tier count, skin, override and odd ticket id correctly', () => {
    const r = createRng(`fuzz:${def.id}`);
    let plans = 0;
    for (let n = 1; n <= 20; n++) {
      const tiers = tiersFor(n, r);
      for (const skin of def.skins) {
        for (const variant of [0, 1, 2]) {
          const input: GameConfigInput = { game: def.id, skin: skin.id, reels: variant === 2 ? 5 : 3 };
          if (variant === 1)
            input.tierSymbols = {
              [tiers[tiers.length - 1]!.id]: { symbol: skin.symbols[0] },
              [tiers[0]!.id]: { imageUrl: 'https://example.test/a.png' },
            };
          const config = parseConfig(input);
          expect(new Set(tierSymbolMap(tiers, skin, config).values()).size).toBe(n);
          const ids = [...ODD_IDS, ...Array.from({ length: 30 }, (_, i) => `${r.int(0, 1e9)}-${i}`)];
          ids.forEach((ticketId, i) => {
            const pick = i % (n + 1);
            const result: TicketResult = {
              ticketId,
              ticketNumber: i,
              outcome: pick === 0 ? { kind: 'lose' } : { kind: 'win', prizeTierId: tiers[pick - 1]!.id },
            };
            let plan: unknown;
            try {
              plan = def.plan({ result, tiers, config, skin });
            } catch (e) {
              throw new Error(
                `${def.id} ${skin.id} tiers=${n} variant=${variant} id=${JSON.stringify(ticketId.slice(0, 20))} ${outcomeKey(result.outcome)}: ${(e as Error).message}`,
              );
            }
            const shown = def.read(plan, tiers);
            if (!sameOutcome(shown, result.outcome))
              throw new Error(
                `${def.id} tiers=${n}: given ${outcomeKey(result.outcome)} shows ${outcomeKey(shown)}`,
              );
            finite(plan);
            expect(JSON.parse(JSON.stringify(plan))).toEqual(plan);
            const settle = (plan as { settle: number }).settle;
            expect(settle).toBeGreaterThanOrEqual(400);
            expect(settle).toBeLessThanOrEqual(8000);
            plans++;
          });
        }
      }
    }
    expect(plans).toBeGreaterThan(4000);
  });
});
