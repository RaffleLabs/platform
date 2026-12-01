import { createElement } from 'react';
import { renderToString } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { GAME_IDS } from '../src/kit/config';
import { outcomeKey, sameOutcome } from '../src/kit/contract';
import { createGame } from '../src/kit/GameHost';
import { GAMES } from '../src/registry';
import { DEFS } from './defs';
import { inputFor, makeResults, TIER_SETS } from './helpers';

/**
 * The tests every game must pass, whatever it looks like. They run on the game's plan/read logic
 * (no browser), which is exactly the code the stage renders from.
 */
describe.each(DEFS.map((d) => [d.id, d] as const))('%s', (_id, def) => {
  it('finishes on exactly the result it was given, for 5,000+ results across every tier and loss', () => {
    let checked = 0;
    const seen = new Set<string>();
    for (const tiers of TIER_SETS) {
      for (const [i, result] of makeResults(`${def.id}:acc:${tiers.length}`, tiers, 1500).entries()) {
        const plan = def.plan(inputFor(def, result, tiers, i));
        const displayed = def.read(plan, tiers);
        if (!sameOutcome(displayed, result.outcome)) {
          throw new Error(
            `${def.id} ticket ${result.ticketId}: given ${outcomeKey(result.outcome)}, shows ${outcomeKey(displayed)}`,
          );
        }
        seen.add(`${tiers.length}:${outcomeKey(displayed)}`);
        checked++;
      }
    }
    expect(checked).toBeGreaterThanOrEqual(5000);
    // Every tier of every tier set, and a loss for each, was actually exercised.
    expect(seen.size).toBe(TIER_SETS.reduce((n, t) => n + t.length + 1, 0));
  });

  it('replays identically: the same ticket gives the same layout, path and timing', () => {
    for (const tiers of TIER_SETS) {
      for (const [i, result] of makeResults(`${def.id}:replay`, tiers, 300).entries()) {
        const a = JSON.stringify(def.plan(inputFor(def, result, tiers, i)));
        const b = JSON.stringify(
          def.plan(
            inputFor(
              def,
              { ...result },
              tiers.map((t) => ({ ...t })),
              i,
            ),
          ),
        );
        expect(a).toBe(b);
      }
    }
  });

  it('gives different tickets different layouts (the seed is really used)', () => {
    const tiers = TIER_SETS[2]!;
    const plans = new Set(
      makeResults(`${def.id}:vary`, tiers, 200, 'lose').map((r) =>
        JSON.stringify(def.plan(inputFor(def, r, tiers))),
      ),
    );
    expect(plans.size).toBeGreaterThan(20);
  });

  it('has the required number of skins, each with distinct symbols', () => {
    expect(def.skins.length).toBeGreaterThanOrEqual(def.id === 'slots' ? 3 : 2);
    expect(new Set(def.skins.map((s) => s.id)).size).toBe(def.skins.length);
    for (const skin of def.skins) {
      expect(new Set([...skin.symbols, ...skin.decoys]).size).toBe(skin.symbols.length + skin.decoys.length);
    }
  });

  it('never implies skill or uses casino wording', () => {
    const words = `${def.name} ${def.hint} ${def.skins.map((s) => s.name).join(' ')}`.toLowerCase();
    for (const banned of [
      'bet',
      'gamble',
      'casino',
      'jackpot',
      'skill',
      'score',
      'roulette',
      'poker',
      'chip',
      'wager',
      'stake',
    ]) {
      expect(words).not.toMatch(new RegExp(`\\b${banned}`));
    }
  });

  it('renders on the server without touching the browser', () => {
    const tiers = TIER_SETS[2]!;
    const results = makeResults(`${def.id}:ssr`, tiers, 2);
    const Game = createGame(def);
    for (const mode of ['play', 'revealAll', 'replay', 'preview'] as const) {
      const html = renderToString(
        createElement(Game, { results, tiers, config: { game: def.id, titleScreen: false }, mode }),
      );
      expect(html).toContain(`data-iw-game="${def.id}"`);
    }
    expect(typeof window).toBe('undefined');
    expect(typeof document).toBe('undefined');
  });
});

describe('registry', () => {
  it('lists every game with the same skins as its definition', () => {
    for (const def of DEFS) {
      const entry = GAMES[def.id];
      expect(entry, def.id).toBeDefined();
      expect(entry!.skins).toBe(def.skins);
      expect(entry!.name).toBe(def.name);
    }
  });
  it.each(DEFS.map((d) => d.id))('loads the %s chunk in Node without errors', async (id) => {
    const mod = await GAMES[id]!.load();
    expect(typeof mod.default).toBe('function');
  });
  it('has all 8 games', () => {
    expect(Object.keys(GAMES).sort()).toEqual([...GAME_IDS].sort());
  });
});
