import type { GameConfig, GameId } from '../src/kit/config';
import { parseConfig } from '../src/kit/config';
import type { Outcome, PrizeTier, TicketResult } from '../src/kit/contract';
import { LOSE, normaliseTiers, win } from '../src/kit/contract';
import type { GameDefinition, PlanInput } from '../src/kit/game';
import { createRng } from '../src/kit/rng';

export function makeTiers(n: number): PrizeTier[] {
  return normaliseTiers(
    Array.from({ length: n }, (_, i) => ({
      id: `tier-${i + 1}`,
      name: `Prize ${i + 1}`,
      rank: i + 1,
      valuePence: (n - i) * 500,
    })),
  );
}

export const TIER_SETS = [makeTiers(1), makeTiers(2), makeTiers(4), makeTiers(9)];

/** `count` tickets spread over every tier and loss, deterministic for a label. */
export function makeResults(
  label: string,
  tiers: readonly PrizeTier[],
  count: number,
  only?: 'lose' | 'win',
): TicketResult[] {
  const rng = createRng(`results:${label}`);
  return Array.from({ length: count }, (_, i) => {
    const pick = only === 'lose' ? 0 : only === 'win' ? 1 + (i % tiers.length) : i % (tiers.length + 1);
    const outcome: Outcome = pick === 0 ? LOSE : win(tiers[pick - 1]!.id);
    return { ticketId: `${label}-${i}-${rng.int(0, 1e9).toString(36)}`, ticketNumber: i + 1, outcome };
  });
}

export function inputFor<P>(
  def: GameDefinition<P>,
  result: TicketResult,
  tiers: readonly PrizeTier[],
  skinIndex = 0,
  extra: Partial<GameConfig> = {},
): PlanInput {
  const skin = def.skins[skinIndex % def.skins.length]!;
  const config = { ...parseConfig({ game: def.id as GameId, skin: skin.id }), ...extra };
  return { result, tiers, config, skin };
}
