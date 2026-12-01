// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, renderHook } from '@testing-library/react';
import { createElement } from 'react';
import { hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { parseConfig } from '../src/kit/config';
import { LOSE, prizeTierSchema, win } from '../src/kit/contract';
import type { TicketResult } from '../src/kit/contract';
import { createGame } from '../src/kit/GameHost';
import type { GameDefinition, Pace, StageProps } from '../src/kit/game';
import { createQuality } from '../src/kit/pixi';
import { useSteps } from '../src/kit/steps';
import { InstantWinGame } from '../src/InstantWinGame';
import { bingoNearMiss, FREE } from '../src/games/bingo/plan';
import { slotsNearMiss } from '../src/games/slots/plan';
import { DEFS } from './defs';
import { makeResults, makeTiers } from './helpers';

/** Tests added by the audit: each closes a gap that a deliberately planted bug slipped through. */
beforeEach(() => {
  vi.useFakeTimers();
  window.matchMedia = ((q: string) => ({
    matches: false,
    media: q,
    addEventListener() {},
    removeEventListener() {},
  })) as never;
});
afterEach(() => {
  cleanup();
  vi.useRealTimers();
});
const tick = (ms: number) => {
  for (let t = 0; t < ms; t += 50) act(() => void vi.advanceTimersByTime(50));
};

describe('useSteps, directly', () => {
  const setup = (pace: Pace = 'normal') => {
    const calls = { start: 0, done: 0 };
    const hook = renderHook(
      (p: { pace: Pace; interactive: boolean }) =>
        useSteps({
          total: 3,
          interactive: p.interactive,
          pace: p.pace,
          autoGap: () => 100,
          settle: 300,
          onStart: () => calls.start++,
          onDone: () => calls.done++,
        }),
      {
        initialProps: { pace, interactive: true },
      },
    );
    return { hook, calls };
  };
  it('never goes past the last step, and says so', () => {
    const { hook, calls } = setup();
    const returned: boolean[] = [];
    for (let i = 0; i < 6; i++) act(() => void returned.push(hook.result.current.advance()));
    expect(returned).toEqual([true, true, true, false, false, false]);
    expect(hook.result.current.step).toBe(3);
    act(() => void hook.result.current.advance(99));
    expect(hook.result.current.step).toBe(3);
    expect(calls.start).toBe(1);
  });
  it('fires onDone once even if the pace or mode changes after the reveal is complete', () => {
    const { hook, calls } = setup();
    act(() => void hook.result.current.advance(3));
    tick(400);
    expect(calls.done).toBe(1);
    hook.rerender({ pace: 'quick', interactive: false });
    tick(1000);
    hook.rerender({ pace: 'calm', interactive: true });
    tick(1000);
    expect(calls.done).toBe(1);
    expect(hook.result.current.done).toBe(true);
  });
  it('a cosmetic tap resets the idle timer but cannot advance', () => {
    const { hook, calls } = setup();
    for (let i = 0; i < 5; i++) {
      tick(3000);
      act(() => hook.result.current.touch());
    }
    expect(hook.result.current.step).toBe(0);
    expect(calls.start).toBe(0);
    tick(3600 + 3 * 100 + 300 + 100);
    expect(calls.done).toBe(1);
  });
});

describe('GameHost with a misbehaving stage', () => {
  it('reports a ticket once even if the stage calls onStart and onDone repeatedly', () => {
    function Noisy({ onStart, onDone }: StageProps<object>) {
      return (
        <button
          data-testid="noisy"
          onClick={() => {
            onStart();
            onStart();
            onDone();
            onDone();
            onDone();
          }}
        />
      );
    }
    const def: GameDefinition<{ o: TicketResult['outcome'] }> = {
      id: 'scratch',
      name: 'N',
      hint: 'h',
      aspect: 1,
      mascot: 'star',
      skins: [{ id: 'a', name: 'A', symbols: ['star'], decoys: [], look: {} }],
      plan: ({ result }) => ({ o: result.outcome }),
      read: (p) => p.o,
      Stage: Noisy as never,
    };
    const Game = createGame(def);
    const done: string[] = [];
    const starts: string[] = [];
    const marked: string[] = [];
    const view = render(
      <Game
        results={[
          { ticketId: 'a', ticketNumber: 1, outcome: win('tier-1') },
          { ticketId: 'b', ticketNumber: 2, outcome: LOSE },
        ]}
        tiers={makeTiers(2)}
        config={{ game: 'scratch', titleScreen: false }}
        adapter={{ getResults: async () => [], markRevealed: async (id) => void marked.push(id) }}
        onRevealStart={(id) => starts.push(id)}
        onRevealComplete={(id) => done.push(id)}
      />,
    );
    act(() => void fireEvent.click(view.getByTestId('noisy')));
    act(() => void fireEvent.click(view.getByTestId('noisy')));
    expect(done).toEqual(['a']);
    expect(starts).toEqual(['a']);
    expect(marked).toEqual(['a']);
    expect((view.container.querySelector('.iw-root') as HTMLElement).dataset.iwOutcomes).toBe('win:tier-1');
  });

  it('shows the error state, not a crash, when the competition is set up wrongly', () => {
    const Game = createGame(DEFS[0]!);
    const results = makeResults('bad', makeTiers(2), 2);
    const state = (el: Element) => (el.querySelector('.iw-root') as HTMLElement).dataset.iwState;
    expect(
      state(
        render(
          <Game results={results} tiers={makeTiers(2)} config={{ game: 'scratch', brandColor: 'nope' }} />,
        ).container,
      ),
    ).toBe('error');
    cleanup();
    expect(state(render(<Game results={[]} tiers={[]} config={{ game: 'scratch' }} />).container)).toBe(
      'error',
    );
    cleanup();
    const dup = [...makeTiers(1), ...makeTiers(1)];
    const v = render(<Game results={results} tiers={dup} config={{ game: 'scratch' }} />);
    expect(state(v.container)).toBe('error');
    expect(v.queryByText('Try again')).toBeNull();
    cleanup();
    expect(
      state(
        render(<InstantWinGame results={results} tiers={makeTiers(2)} config={{ game: 'nope' as never }} />)
          .container,
      ),
    ).toBe('error');
  });
});

describe('near-miss filters, given hand-made layouts', () => {
  const tiers = makeTiers(4);
  const d = (s: string) => ({ decoy: s });
  const t = (n: number) => ({ tier: `tier-${n}` });
  it('slots rejects any pair on a losing 3-reel payline, a lined-up diagonal and a lined-up outer row', () => {
    const w = (a: unknown[], b: unknown[], c: unknown[]) => [a, b, c] as never;
    expect(
      slotsNearMiss(w([d('a'), t(3), d('b')], [d('c'), t(3), d('e')], [d('f'), d('g'), d('h')]), tiers, null),
    ).toBe(true);
    expect(
      slotsNearMiss(w([t(2), d('a'), d('b')], [d('c'), t(2), d('e')], [d('f'), d('g'), t(2)]), tiers, null),
    ).toBe(true);
    expect(
      slotsNearMiss(
        w([d('x'), d('a'), d('b')], [d('x'), d('c'), d('e')], [d('f'), d('g'), d('h')]),
        tiers,
        null,
      ),
    ).toBe(true);
    expect(
      slotsNearMiss(w([d('a'), t(3), d('b')], [d('c'), t(4), d('e')], [d('f'), d('g'), d('h')]), tiers, null),
    ).toBe(false);
    // A win that also shows the winning symbol off the payline, or the top prize twice, is rejected too.
    expect(
      slotsNearMiss(w([t(3), t(3), d('b')], [d('c'), t(3), d('e')], [d('f'), t(3), d('h')]), tiers, 'tier-3'),
    ).toBe(true);
  });
  it('bingo rejects 4 in a line on a loss, a second line on a win, and a win that completes early', () => {
    const card = Array.from({ length: 25 }, (_, i) =>
      i === FREE ? 0 : (i % 5) * 15 + Math.floor(i / 5) + 1,
    );
    const row0 = [0, 1, 2, 3, 4].map((i) => card[i]!);
    const row1 = [5, 6, 7, 8, 9].map((i) => card[i]!);
    expect(bingoNearMiss(card, row0.slice(0, 3), false)).toBe(false);
    expect(bingoNearMiss(card, row0.slice(0, 4), false)).toBe(true);
    expect(bingoNearMiss(card, [card[10]!, card[11]!, card[13]!], false)).toBe(true); // 3 + the free square
    expect(bingoNearMiss(card, row0, true)).toBe(false);
    expect(bingoNearMiss(card, [...row1, ...row0], true)).toBe(true);
    expect(bingoNearMiss(card, [...row0, 75], true)).toBe(true);
  });
});

describe('adaptive render quality', () => {
  const run = (q: ReturnType<typeof createQuality>, dt: number, frames: number) => {
    let level = q.level;
    for (let i = 0; i < frames; i++) level = q.frame(dt);
    return level;
  };
  it('leaves a smooth game alone', () => {
    expect(run(createQuality(2), 16.7, 600)).toBe(2);
  });
  it('steps down quickly while frames are slow, and stops as soon as they are fast', () => {
    const q = createQuality(2);
    run(q, 80, 6);
    expect(q.level).toBe(1);
    run(q, 40, 6);
    expect(q.level).toBe(0.75);
    expect(run(q, 16.7, 300)).toBe(0.75);
  });
  it('keeps the floor when that made frames clearly faster, even if still short of the target', () => {
    const q = createQuality(2);
    run(q, 90, 6);
    run(q, 60, 6);
    run(q, 45, 6);
    expect(q.level).toBe(0.5);
    run(q, 300, 2); // the resize itself
    expect(run(q, 30, 400)).toBe(0.5);
  });
  it('restores full quality and stops trying when lowering it did not help (a 30fps cap)', () => {
    const q = createQuality(2);
    run(q, 33.3, 18);
    expect(q.level).toBe(0.5);
    run(q, 33.3, 14);
    expect(q.level).toBe(2);
    expect(run(q, 33.3, 2000)).toBe(2);
  });
  it('ignores the long gap after a hidden tab, and never drops below half', () => {
    const q = createQuality(1);
    expect(run(q, 5000, 50)).toBe(1);
    let dt = 200;
    for (let i = 0; i < 400; i++) q.frame((dt *= 0.995));
    expect(q.level).toBeGreaterThanOrEqual(0.5);
  });
});

describe('operator input hardening', () => {
  it('only accepts http(s), site-relative or inline image addresses', () => {
    const ok = (imageUrl: string) =>
      prizeTierSchema.safeParse({ id: 'a', name: 'A', rank: 1, imageUrl }).success;
    expect(ok('https://cdn.example.com/p.png')).toBe(true);
    expect(ok('/storage/prizes/1.webp')).toBe(true);
    expect(ok('data:image/png;base64,AAAA')).toBe(true);
    for (const bad of [
      'javascript:alert(1)',
      'data:text/html;base64,AAAA',
      '//evil.example/p.png',
      'file:///etc/passwd',
      'p.png',
      '',
    ])
      expect(ok(bad), bad).toBe(false);
    expect(() =>
      parseConfig({ game: 'scratch', tierSymbols: { a: { imageUrl: 'javascript:alert(1)' } } }),
    ).toThrow();
  });
});

describe('server render then hydrate', () => {
  it.each(DEFS.map((d) => [d.id, d] as const))('%s hydrates without a mismatch', (_id, def) => {
    const errors: unknown[][] = [];
    const spy = vi.spyOn(console, 'error').mockImplementation((...args) => void errors.push(args));
    HTMLCanvasElement.prototype.getContext = (() => null) as never;
    const tiers = makeTiers(3);
    const props = {
      results: makeResults(`hy:${def.id}`, tiers, 2),
      tiers,
      config: { game: def.id, titleScreen: true },
    };
    for (const C of [createGame(def), InstantWinGame]) {
      const el = createElement(C, props);
      const host = document.createElement('div');
      document.body.append(host);
      host.innerHTML = renderToString(el);
      let root: ReturnType<typeof hydrateRoot>;
      act(() => void (root = hydrateRoot(host, el, { onRecoverableError: (e) => errors.push([e]) })));
      tick(100);
      expect(host.querySelector('.iw-root')).not.toBeNull();
      act(() => root.unmount());
      host.remove();
    }
    spy.mockRestore();
    expect(errors.map((e) => String(e[0]).slice(0, 200))).toEqual([]);
  });
});

describe('styles shared between games', () => {
  // React keeps one <style> per href. Two games that put different CSS under the same href would
  // each lose theirs whenever the other was shown first on the page (it broke Whack-a-Mole's holes).
  it('every href carries the same CSS wherever it is used', async () => {
    const { readFileSync, readdirSync } = await import('node:fs');
    const { join } = await import('node:path');
    const dir = join(__dirname, '../src/games');
    const seen = new Map<string, string>();
    for (const game of readdirSync(dir)) {
      const src = readFileSync(join(dir, game, 'Stage.tsx'), 'utf8');
      for (const m of src.matchAll(/<style href="([^"]+)" precedence="iw">\s*\{([^}]+)\}\s*<\/style>/g)) {
        const [, href, body] = m as unknown as [string, string, string];
        expect(seen.get(href) ?? body, `${game}: href "${href}"`).toBe(body);
        seen.set(href, body);
      }
      expect(src.match(/<style href=/g)?.length ?? 0, `${game}: every <style> was checked`).toBe(
        [...src.matchAll(/<style href="[^"]+" precedence="iw">\s*\{[^}]+\}\s*<\/style>/g)].length,
      );
    }
    expect(seen.size).toBeGreaterThanOrEqual(8);
  });
});
