import { describe, expect, it, vi } from 'vitest';
import { createMockAdapter } from '../src/kit/adapter';
import { gameConfigSchema, parseConfig, tryParseConfig } from '../src/kit/config';
import { pinataSkins } from '../src/games/pinata/skins';
import { DEBRIS_SYMBOLS } from '../src/games/pinata/Stage';
import {
  fromVerityEntry,
  LOSE,
  normaliseTiers,
  outcomeKey,
  prizeTierSchema,
  sameOutcome,
  ticketResultSchema,
  tiersFromVerityPrizes,
  validateResults,
  win,
} from '../src/kit/contract';
import { cellPool, cellSymbol, tierSymbolMap } from '../src/kit/game';
import { createRng, generateFiltered } from '../src/kit/rng';
import { defaultManifest, MUTE_STORAGE_KEY, SOUND_NAMES, SoundManager } from '../src/kit/sound';
import { buildTheme, contrast, CONTRAST_PAIRS, hexToOklch, oklchToHex } from '../src/kit/theme';
import { SYMBOL_IDS, symbolSvg } from '../src/art/symbols';
import { scratchSkins } from '../src/games/scratch/skins';
import { makeTiers } from './helpers';

describe('theme engine', () => {
  const rng = createRng('theme-colours');
  const colours = [
    '#000000',
    '#ffffff',
    '#808080',
    '#ff0000',
    '#00ff00',
    '#0000ff',
    '#ffff00',
    '#00ffff',
    '#ff00ff',
    '#6d28d9',
  ];
  while (colours.length < 210) colours.push('#' + rng.int(0, 0xffffff).toString(16).padStart(6, '0'));

  it('passes WCAG AA for every text/background pair, for 200+ brand colours, light and dark', () => {
    let worst = Infinity;
    for (const brand of colours) {
      for (const mode of ['light', 'dark'] as const) {
        const { palette } = buildTheme(brand, mode);
        for (const [fg, bg] of CONTRAST_PAIRS) {
          const ratio = contrast(palette[fg], palette[bg]);
          worst = Math.min(worst, ratio);
          if (ratio < 4.5) throw new Error(`${brand} ${mode}: ${fg} on ${bg} is ${ratio.toFixed(2)}:1`);
        }
      }
    }
    expect(worst).toBeGreaterThanOrEqual(4.5);
  });

  it('outputs CSS variables and Pixi colours for the whole palette', () => {
    const t = buildTheme('#e11d48', 'dark');
    for (const key of Object.keys(t.palette)) {
      const css = '--iw-' + key.replace(/[A-Z]/g, (m) => '-' + m.toLowerCase());
      expect(t.cssVars[css]).toMatch(/^#[0-9a-f]{6}$/);
      expect(t.pixi[key as keyof typeof t.pixi]).toBe(
        parseInt(t.palette[key as keyof typeof t.palette].slice(1), 16),
      );
    }
    expect(t.cssVars['--iw-surface2']).toBeDefined();
  });

  it('keeps the brand hue and separates light from dark', () => {
    const dark = buildTheme('#0ea5e9', 'dark').palette;
    const light = buildTheme('#0ea5e9', 'light').palette;
    expect(Math.abs(hexToOklch(dark.highlight).h - hexToOklch('#0ea5e9').h)).toBeLessThan(4);
    expect(hexToOklch(dark.base).l).toBeLessThan(0.25);
    expect(hexToOklch(light.base).l).toBeGreaterThan(0.9);
  });

  it('round-trips colours and accepts short hex, rejects junk', () => {
    for (const c of ['#123456', '#abcdef', '#ff8800']) expect(oklchToHex(hexToOklch(c))).toBe(c);
    expect(buildTheme('f0a').brand).toBe('#ff00aa');
    expect(() => buildTheme('nope')).toThrow();
  });
});

describe('seeded randomness', () => {
  it('is deterministic for a seed and different across seeds', () => {
    const seq = (s: string) =>
      Array.from(
        { length: 50 },
        (
          (r) => () =>
            r.next()
        )(createRng(s)),
      );
    expect(seq('ticket-1')).toEqual(seq('ticket-1'));
    expect(seq('ticket-1')).not.toEqual(seq('ticket-2'));
  });
  it('stays in range and is roughly uniform', () => {
    const r = createRng('uniform');
    const buckets = new Array(10).fill(0);
    for (let i = 0; i < 50_000; i++) {
      const v = r.next();
      expect(v).toBeGreaterThanOrEqual(0);
      expect(v).toBeLessThan(1);
      buckets[Math.floor(v * 10)]++;
    }
    for (const b of buckets) expect(Math.abs(b - 5000)).toBeLessThan(350);
    for (let i = 0; i < 1000; i++) {
      const n = r.int(3, 7);
      expect(n).toBeGreaterThanOrEqual(3);
      expect(n).toBeLessThanOrEqual(7);
    }
  });
  it('shuffle keeps every item; fork does not disturb the parent', () => {
    const a = createRng('x');
    const b = createRng('x');
    a.fork('child').next();
    expect(a.next()).toBe(b.next());
    expect(a.shuffle([1, 2, 3, 4, 5]).sort()).toEqual([1, 2, 3, 4, 5]);
  });
  it('generateFiltered never returns a rejected candidate', () => {
    expect(
      generateFiltered(
        createRng('f'),
        (r) => r.int(0, 9),
        (n) => n === 7,
      ),
    ).toBe(7);
    expect(() =>
      generateFiltered(
        createRng('f'),
        () => 1,
        () => false,
      ),
    ).toThrow();
  });
  it('game code never calls Math.random', async () => {
    const { readdirSync, readFileSync, statSync } = await import('node:fs');
    const { join } = await import('node:path');
    const walk = (dir: string): string[] =>
      readdirSync(dir).flatMap((f) =>
        statSync(join(dir, f)).isDirectory() ? walk(join(dir, f)) : [join(dir, f)],
      );
    for (const file of walk(join(__dirname, '../src'))) {
      const code = readFileSync(file, 'utf8').replace(/\/\/.*|\/\*[\s\S]*?\*\//g, '');
      expect(code.includes('Math.random'), file).toBe(false);
      expect(/Date\.now\(\)/.test(code), file).toBe(false);
    }
  });
});

describe('result contract', () => {
  const tiers = makeTiers(3);
  it('accepts valid results and rejects bad ones', () => {
    expect(
      ticketResultSchema.safeParse({ ticketId: 'a', ticketNumber: 1, outcome: { kind: 'lose' } }).success,
    ).toBe(true);
    expect(
      ticketResultSchema.safeParse({ ticketId: 'a', ticketNumber: 1, outcome: { kind: 'win' } }).success,
    ).toBe(false);
    expect(
      ticketResultSchema.safeParse({ ticketId: '', ticketNumber: 1, outcome: { kind: 'lose' } }).success,
    ).toBe(false);
    expect(
      ticketResultSchema.safeParse({ ticketId: 'a', ticketNumber: 1.5, outcome: { kind: 'lose' } }).success,
    ).toBe(false);
    expect(
      ticketResultSchema.safeParse({ ticketId: 'a', ticketNumber: 1, outcome: { kind: 'maybe' } }).success,
    ).toBe(false);
    expect(prizeTierSchema.safeParse({ id: 'x', name: 'X', rank: 0 }).success).toBe(false);
  });
  it('refuses a win for an unknown tier, and duplicate tickets', () => {
    expect(() => validateResults([{ ticketId: 'a', ticketNumber: 1, outcome: win('nope') }], tiers)).toThrow(
      /unknown prize tier/,
    );
    const r = { ticketId: 'a', ticketNumber: 1, outcome: LOSE };
    expect(() => validateResults([r, r], tiers)).toThrow(/Duplicate/);
  });
  it('sorts tiers best first and rejects duplicate ids', () => {
    expect(
      normaliseTiers([
        { id: 'b', name: 'B', rank: 2 },
        { id: 'a', name: 'A', rank: 1 },
      ]).map((t) => t.id),
    ).toEqual(['a', 'b']);
    expect(() =>
      normaliseTiers([
        { id: 'a', name: 'A', rank: 1 },
        { id: 'a', name: 'B', rank: 2 },
      ]),
    ).toThrow();
    expect(() => normaliseTiers([])).toThrow();
  });
  it('compares and keys outcomes', () => {
    expect(sameOutcome(win('a'), win('a'))).toBe(true);
    expect(sameOutcome(win('a'), win('b'))).toBe(false);
    expect(sameOutcome(win('a'), LOSE)).toBe(false);
    expect(outcomeKey(win('a'))).toBe('win:a');
    expect(outcomeKey(LOSE)).toBe('lose');
  });
  it('maps Verity entries, and refuses unplayed or inconsistent ones', () => {
    expect(
      fromVerityEntry({
        entry: 42,
        ticket: 1234,
        revealed: true,
        won: true,
        prize: { key: 'p1', name: '£10', value_pence: 1000 },
        fresh: true,
        winner_id: 9,
      }),
    ).toEqual({
      ticketId: '42',
      ticketNumber: 1234,
      outcome: { kind: 'win', prizeTierId: 'p1' },
    });
    expect(
      fromVerityEntry({ entry: 43, ticket: 5, revealed: true, won: false, prize: null }).outcome,
    ).toEqual(LOSE);
    expect(() => fromVerityEntry({ entry: 44, ticket: 5, revealed: false, won: null, prize: null })).toThrow(
      /not been played/,
    );
    expect(() => fromVerityEntry({ entry: 45, ticket: 5, revealed: true, won: true, prize: null })).toThrow(
      /inconsistent/,
    );
    expect(
      tiersFromVerityPrizes([
        { key: 'b', name: 'B', value_pence: 500, sort: 2 },
        { key: 'a', name: 'A', value_pence: 100000, sort: 1 },
      ]),
    ).toEqual([
      { id: 'a', name: 'A', rank: 1, valuePence: 100000, valueLabel: '£1,000' },
      { id: 'b', name: 'B', rank: 2, valuePence: 500, valueLabel: '£5' },
    ]);
  });
});

describe('config schema', () => {
  it('fills defaults: music off, reveal all on, sound on', () => {
    const c = parseConfig({ game: 'scratch' });
    expect(c).toMatchObject({
      music: false,
      revealAll: true,
      sound: true,
      titleScreen: true,
      colorMode: 'dark',
      reels: 3,
    });
  });
  it('rejects unknown games, bad colours, over-long wording and bad reel counts', () => {
    expect(gameConfigSchema.safeParse({ game: 'roulette' }).success).toBe(false);
    expect(gameConfigSchema.safeParse({ game: 'slots', brandColor: 'red' }).success).toBe(false);
    expect(gameConfigSchema.safeParse({ game: 'slots', winHeading: 'x'.repeat(41) }).success).toBe(false);
    expect(gameConfigSchema.safeParse({ game: 'slots', reels: 4 }).success).toBe(false);
    expect(
      gameConfigSchema.safeParse({
        game: 'slots',
        reels: 5,
        tierSymbols: { t1: { symbol: 'star', imageUrl: 'https://x/y.png' } },
      }).success,
    ).toBe(true);
  });
});

describe('config safety', () => {
  it('rejects two tiers that would look the same, and unknown symbols', () => {
    expect(() =>
      parseConfig({
        game: 'scratch',
        tierSymbols: { a: { imageUrl: 'https://x/1.png' }, b: { imageUrl: 'https://x/1.png' } },
      }),
    ).toThrow(/same image/);
    expect(() =>
      parseConfig({ game: 'scratch', tierSymbols: { a: { symbol: 'star' }, b: { symbol: 'star' } } }),
    ).toThrow(/Two prize tiers/);
    expect(() => parseConfig({ game: 'scratch', tierSymbols: { a: { symbol: 'unicorn' } } })).toThrow(
      /Unknown symbol/,
    );
    expect(tryParseConfig({ game: 'scratch', title: '' })).toBeNull();
    expect(tryParseConfig({ game: 'scratch', brandColor: '#12' })).toBeNull();
    expect(tryParseConfig({ game: 'scratch', title: 'Lucky dip' })?.title).toBe('Lucky dip');
  });
  it('a Verity prize with no cash value is named, never priced at £0', () => {
    expect(tiersFromVerityPrizes([{ key: 'free', name: 'Free ticket', value_pence: 0, sort: 1 }])).toEqual([
      { id: 'free', name: 'Free ticket', rank: 1 },
    ]);
  });
  it('what showers out of a piñata is never a prize symbol, in any skin, for any number of tiers', () => {
    for (const skin of pinataSkins) {
      for (const debris of DEBRIS_SYMBOLS) {
        expect(skin.decoys).toContain(debris);
        for (const n of [1, 4, 9, 14]) {
          const map = tierSymbolMap(makeTiers(n), skin, parseConfig({ game: 'pinata' }));
          expect([...map.values()]).not.toContain(debris);
        }
      }
    }
  });
});

describe('symbols', () => {
  it('every tier gets its own symbol, whatever the tier count or overrides', () => {
    for (const n of [1, 4, 9, 14]) {
      const tiers = makeTiers(n);
      for (const skin of scratchSkins) {
        const config = parseConfig({
          game: 'scratch',
          tierSymbols: { 'tier-1': { symbol: skin.symbols[2] } },
        });
        const map = tierSymbolMap(tiers, skin, config);
        expect(new Set(map.values()).size).toBe(n);
        expect(map.get('tier-1')).toBe(skin.symbols[2]);
        const pool = cellPool(tiers, skin, config, 7);
        expect(new Set(pool.map((c) => cellSymbol(c, tiers, skin, config))).size).toBe(pool.length);
        expect(pool.length).toBeGreaterThanOrEqual(7);
      }
    }
  });
  it('all art is plain SVG without scripts, links or external references', () => {
    for (const id of SYMBOL_IDS) {
      const svg = symbolSvg(id);
      expect(svg).not.toMatch(/<script|href|url\(|<image|<use|NaN|undefined/);
    }
  });
});

describe('mock adapter', () => {
  const tiers = makeTiers(3);
  it('returns one result per ticket, honours forced outcomes, and is deterministic', async () => {
    const a = createMockAdapter({ tiers, forced: { x1: win('tier-2'), x2: LOSE } });
    const r1 = await a.getResults(['x1', 'x2', 'x3']);
    const r2 = await createMockAdapter({ tiers, forced: { x1: win('tier-2'), x2: LOSE } }).getResults([
      'x1',
      'x2',
      'x3',
    ]);
    expect(r1).toEqual(r2);
    expect(r1.map((r) => r.ticketId)).toEqual(['x1', 'x2', 'x3']);
    expect(r1[0]!.outcome).toEqual(win('tier-2'));
    expect(r1[1]!.outcome).toEqual(LOSE);
  });
  it('fails on demand and records reveals once', async () => {
    const a = createMockAdapter({ tiers, failFirst: 1 });
    await expect(a.getResults(['a'])).rejects.toThrow();
    await expect(a.getResults(['a'])).resolves.toHaveLength(1);
    await a.markRevealed('a');
    await a.markRevealed('a');
    expect(a.revealed).toEqual(['a']);
  });
});

describe('sound manager', () => {
  const fakeCtx = () => {
    const node = () => ({
      connect: vi.fn(),
      start: vi.fn(),
      stop: vi.fn(),
      type: '',
      buffer: null,
      frequency: { setValueAtTime: vi.fn(), exponentialRampToValueAtTime: vi.fn() },
      gain: { value: 1, setValueAtTime: vi.fn(), exponentialRampToValueAtTime: vi.fn() },
    });
    const ctx = {
      state: 'suspended',
      currentTime: 0,
      sampleRate: 8000,
      destination: {},
      resume: vi.fn(async () => void (ctx.state = 'running')),
      close: vi.fn(),
      createGain: vi.fn(node),
      createOscillator: vi.fn(node),
      createBufferSource: vi.fn(node),
      createBiquadFilter: vi.fn(node),
      createBuffer: vi.fn((_c: number, len: number) => ({ getChannelData: () => new Float32Array(len) })),
    };
    return ctx;
  };
  const storage = () => {
    const m = new Map<string, string>();
    return {
      getItem: (k: string) => m.get(k) ?? null,
      setItem: (k: string, v: string) => void m.set(k, v),
      m,
    };
  };

  it('has a manifest entry for every named sound', () => {
    for (const name of SOUND_NAMES) expect(defaultManifest[name]).toBeDefined();
  });
  it('stays silent until unlocked by a gesture, then plays', () => {
    const ctx = fakeCtx();
    const s = new SoundManager({ createContext: () => ctx as never, storage: storage() });
    s.play('pop');
    expect(ctx.createOscillator).not.toHaveBeenCalled();
    s.unlock();
    expect(ctx.resume).toHaveBeenCalled();
    s.play('pop');
    s.play('scratch');
    expect(ctx.createOscillator).toHaveBeenCalledTimes(1);
    expect(ctx.createBufferSource).toHaveBeenCalledTimes(1);
    expect(s.played).toEqual({ pop: 1, scratch: 1 });
  });
  it('remembers mute, and mute or the operator switch silences everything', () => {
    const ctx = fakeCtx();
    const store = storage();
    const s = new SoundManager({ createContext: () => ctx as never, storage: store });
    s.unlock();
    s.setMuted(true);
    s.play('pop');
    expect(store.m.get(MUTE_STORAGE_KEY)).toBe('1');
    expect(new SoundManager({ storage: store }).muted).toBe(true);
    s.setMuted(false);
    s.enabled = false;
    s.play('pop');
    expect(ctx.createOscillator).not.toHaveBeenCalled();
  });
  it('swapping the manifest is enough to change the pack', () => {
    const ctx = fakeCtx();
    const s = new SoundManager({ createContext: () => ctx as never, storage: storage() });
    s.unlock();
    s.setManifest({
      ...defaultManifest,
      pop: {
        synth: [
          { wave: 'sine', from: 100, dur: 0.1 },
          { wave: 'sine', from: 200, dur: 0.1 },
          { wave: 'sine', from: 300, dur: 0.1 },
        ],
      },
    });
    s.play('pop');
    expect(ctx.createOscillator).toHaveBeenCalledTimes(3);
  });
  it('survives a browser with no Web Audio and no storage', () => {
    const s = new SoundManager({
      createContext: () => {
        throw new Error('nope');
      },
      storage: null,
    });
    expect(() => {
      s.unlock();
      s.play('pop');
      s.vibrate(50);
      s.setMuted(true);
      s.dispose();
    }).not.toThrow();
  });
});
