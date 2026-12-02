import type { ComponentType } from 'react';
import type { EngineAdapter } from './adapter';
import type { GameConfig, GameConfigInput, GameId } from './config';
import type { Outcome, PrizeTier, TicketResult } from './contract';
import type { SoundName } from './sound';
import type { Theme } from './theme';

export type Mode = 'play' | 'revealAll' | 'replay' | 'preview';

/**
 * normal: the full build-up. quick: "Reveal all" (finish in well under a second).
 * calm: prefers-reduced-motion (a short fade, no shake, spin or particles).
 */
export type Pace = 'normal' | 'quick' | 'calm';

export type Skin = {
  id: string;
  name: string;
  /** Symbol ids, best prize first. Tier n (by rank) uses symbols[n]. */
  symbols: readonly string[];
  /** Extra non-prize symbols for filling losing layouts. */
  decoys: readonly string[];
  /** Free-form style tokens a stage reads (colours, frame shape, backdrop). */
  look: Readonly<Record<string, string>>;
};

export type PlanInput = {
  result: TicketResult;
  /** Normalised: validated and sorted best first. */
  tiers: readonly PrizeTier[];
  config: GameConfig;
  skin: Skin;
};

/**
 * What a stage is given. Note what is missing: the result. A stage only ever sees the plan, which
 * was fixed before the first frame, and its inputs only move the reveal along (rule 1).
 */
export type StageProps<P> = {
  plan: P;
  tiers: readonly PrizeTier[];
  config: GameConfig;
  skin: Skin;
  theme: Theme;
  /** False in replay, preview and reveal-all: the stage plays itself. */
  interactive: boolean;
  pace: Pace;
  sfx: (name: SoundName) => void;
  onStart: () => void;
  onDone: () => void;
};

export type GameDefinition<P> = {
  id: GameId;
  name: string;
  /** Shown under the title and as the stage hint. Never implies skill. */
  hint: string;
  skins: readonly Skin[];
  /** Width / height of the stage box at its widest (landscape, or when height is short). */
  aspect: number;
  /**
   * Width / height at its tallest. On a tall screen the stage grows downwards to this shape, so the
   * game fills a phone instead of sitting in the middle of it. Defaults to `aspect`.
   */
  tall?: number;
  /** Where the win or no-win stamp sits: by the controls (the default), or at the top for a game
   *  whose reveal happens at the bottom. */
  stamp?: 'top';
  /** Symbol id used as the title-screen mascot. */
  mascot: string;
  /** Pure and deterministic: the same input always gives the same plan. */
  plan: (input: PlanInput) => P;
  /**
   * Works out what the finished layout shows, from the layout alone. The host reports this as the
   * displayed outcome, and tests prove it equals the result for thousands of tickets (rule 2).
   */
  read: (plan: P, tiers: readonly PrizeTier[]) => Outcome;
  Stage: ComponentType<StageProps<P>>;
};

export type RevealRecord = { ticket: TicketResult; displayed: Outcome };

export type GameProps = {
  /** Results already fetched. Give either this, or `adapter` + `ticketIds`. */
  results?: readonly TicketResult[];
  adapter?: EngineAdapter;
  ticketIds?: readonly string[];
  tiers: readonly PrizeTier[];
  config: GameConfigInput;
  /** Defaults to a theme built from config.brandColor and config.colorMode. */
  theme?: Theme;
  mode?: Mode;
  onRevealStart?: (ticketId: string) => void;
  onRevealComplete?: (ticketId: string, displayedOutcome: Outcome) => void;
  onAllComplete?: (reveals: RevealRecord[]) => void;
  className?: string;
};

export function pickSkin(skins: readonly Skin[], id: string | undefined): Skin {
  return skins.find((s) => s.id === id) ?? skins[0]!;
}

/* ---- Symbols shared by the match-style games ------------------------------------------- */

/** A cell in a layout: a prize tier's symbol, or a decoy that is worth nothing. */
export type Cell = { tier: string } | { decoy: string };
export const cellKey = (c: Cell) => ('tier' in c ? `t:${c.tier}` : `d:${c.decoy}`);
export const isTier = (c: Cell, id?: string) => 'tier' in c && (id === undefined || c.tier === id);

const ALL_SYMBOLS = [
  'star',
  'gift',
  'clover',
  'heart',
  'coin',
  'bolt',
  'crown',
  'diamond',
  'cherry',
  'lemon',
  'orange',
  'grapes',
  'melon',
  'key',
  'shell',
  'anchor',
  'planet',
  'moon',
  'rocket',
  'coins',
  'gold-bars',
  'ticket',
  'gem-ruby',
  'gem-emerald',
  'gem-sapphire',
  'gem-amethyst',
  'gem-topaz',
  'gem-opal',
  'sweet',
  'sweet-yellow',
];

let mapCache: { tiers: unknown; skin: unknown; config: unknown; map: Map<string, string> } | null = null;

/**
 * One distinct symbol per prize tier: an operator override first, then the skin's symbols in rank
 * order, then any unused symbol. Two tiers never share a symbol, so a layout is never ambiguous.
 */
export function tierSymbolMap(
  tiers: readonly PrizeTier[],
  skin: Skin,
  config: GameConfig,
): Map<string, string> {
  if (mapCache && mapCache.tiers === tiers && mapCache.skin === skin && mapCache.config === config)
    return mapCache.map;
  const map = new Map<string, string>();
  const used = new Set<string>();
  for (const t of tiers) {
    const o = config.tierSymbols[t.id]?.symbol;
    if (o && !used.has(o)) {
      map.set(t.id, o);
      used.add(o);
    }
  }
  const spare = [...skin.symbols, ...ALL_SYMBOLS].filter((s) => !skin.decoys.includes(s));
  for (const t of tiers) {
    if (map.has(t.id)) continue;
    const s = spare.find((x) => !used.has(x));
    if (!s) throw new Error('Too many prize tiers for the available symbols');
    map.set(t.id, s);
    used.add(s);
  }
  mapCache = { tiers, skin, config, map };
  return map;
}

/** The symbol art id for a cell. */
export function cellSymbol(c: Cell, tiers: readonly PrizeTier[], skin: Skin, config: GameConfig): string {
  if ('decoy' in c) return c.decoy;
  const s = tierSymbolMap(tiers, skin, config).get(c.tier);
  if (!s) throw new Error(`Unknown prize tier ${c.tier}`);
  return s;
}

/**
 * The pool of cells a losing/filler layout can draw from: every tier plus enough decoys that
 * there are always at least `min` different symbols, whatever the number of tiers.
 */
export function cellPool(tiers: readonly PrizeTier[], skin: Skin, config: GameConfig, min: number): Cell[] {
  const pool: Cell[] = tiers.map((t) => ({ tier: t.id }));
  const used = new Set(pool.map((c) => cellSymbol(c, tiers, skin, config)));
  for (const d of [...skin.decoys, ...skin.symbols, ...ALL_SYMBOLS]) {
    if (pool.length >= Math.max(min, tiers.length + 2)) break;
    if (!used.has(d)) {
      used.add(d);
      pool.push({ decoy: d });
    }
  }
  return pool;
}

/** Counts cells by key. */
export function tally(cells: readonly Cell[]): Map<string, number> {
  const m = new Map<string, number>();
  for (const c of cells) m.set(cellKey(c), (m.get(cellKey(c)) ?? 0) + 1);
  return m;
}
