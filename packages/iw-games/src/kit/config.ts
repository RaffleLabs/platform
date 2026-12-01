import * as z from 'zod/mini';
import { SYMBOL_IDS } from '../art/symbols';
import { imageUrlSchema } from './contract';

export const GAME_IDS = [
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
] as const;
export type GameId = (typeof GAME_IDS)[number];

const hex = z.string().check(z.regex(/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/, 'Expected a hex colour'));
const copy = (max: number) => z.string().check(z.minLength(1), z.maxLength(max));

/** What an operator can set for each competition. */
export const gameConfigSchema = z.object({
  game: z.enum(GAME_IDS),
  /** A skin id of the chosen game; unknown ids fall back to the game's first skin. */
  skin: z.optional(z.string()),
  brandColor: z._default(hex, '#8CE05F'),
  colorMode: z._default(z.enum(['light', 'dark']), 'dark'),
  titleScreen: z._default(z.boolean(), true),
  title: z.optional(copy(40)),
  winHeading: z._default(copy(40), 'You won!'),
  loseHeading: z._default(copy(40), 'No win this time'),
  loseBody: z._default(copy(120), 'Better luck on your next ticket.'),
  sound: z._default(z.boolean(), true),
  music: z._default(z.boolean(), false),
  revealAll: z._default(z.boolean(), true),
  /** Offer "Auto-play": the tickets then play themselves one after another until stopped. */
  autoPlay: z._default(z.boolean(), true),
  /** Small "Powered by RaffleLabs" line under the game (only shown on tall screens). */
  poweredBy: z._default(z.boolean(), true),
  /**
   * Where the package's picture files are served from: the folder that holds `symbols/`,
   * `characters/` and `textures/` (copy `public/iw-games` from the package into your site).
   */
  assetBase: z._default(
    z
      .string()
      .check(z.regex(/^(https?:\/\/[^\s]+|\/(?!\/)[^\s]*)\/$/, 'Expected a URL or site path ending in /')),
    '/iw-games/',
  ),
  /** Per prize tier: a built-in symbol id and/or an operator image to use as the game symbol. */
  tierSymbols: z._default(
    z.record(z.string(), z.object({ symbol: z.optional(z.string()), imageUrl: z.optional(imageUrlSchema) })),
    {},
  ),
  /** Slots only: 3 or 5 reels. */
  reels: z._default(z.union([z.literal(3), z.literal(5)]), 3),
});

export type GameConfig = z.infer<typeof gameConfigSchema>;
export type GameConfigInput = z.input<typeof gameConfigSchema>;

/** Parses and checks a config. Throws on anything that could make two prizes look the same. */
export function parseConfig(input: GameConfigInput): GameConfig {
  const config = gameConfigSchema.parse(input);
  const images = new Set<string>();
  const symbols = new Set<string>();
  for (const [tier, s] of Object.entries(config.tierSymbols)) {
    if (s.symbol !== undefined) {
      if (!SYMBOL_IDS.includes(s.symbol))
        throw new Error(`Unknown symbol "${s.symbol}" for prize tier ${tier}`);
      if (symbols.has(s.symbol)) throw new Error(`Two prize tiers use the symbol "${s.symbol}"`);
      symbols.add(s.symbol);
    }
    if (s.imageUrl !== undefined) {
      if (images.has(s.imageUrl)) throw new Error('Two prize tiers use the same image');
      images.add(s.imageUrl);
    }
  }
  return config;
}

/** For live editors: the parsed config, or null while the operator's input is not valid yet. */
export function tryParseConfig(input: GameConfigInput): GameConfig | null {
  try {
    return parseConfig(input);
  } catch {
    return null;
  }
}

/** The address of one of the package's picture files, e.g. asset(config, 'symbols/star.webp'). */
/** Where a symbol's picture lives. */
export const symbolUrl = (config: { assetBase: string }, id: string) =>
  `${config.assetBase}symbols/${id}.webp`;
export const asset = (config: Pick<GameConfig, 'assetBase'>, path: string) => config.assetBase + path;
