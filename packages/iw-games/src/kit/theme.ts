/**
 * Theme engine: one brand colour + light/dark -> a full palette, built in OKLCH.
 * Every text/background pair it produces passes WCAG AA (4.5:1); tests enforce that for
 * random brand colours. Outputs CSS variables for the DOM games and numbers for Pixi.
 */
export type ColorMode = 'light' | 'dark';
type Lch = { l: number; c: number; h: number };

const clamp = (v: number, lo: number, hi: number) => Math.min(hi, Math.max(lo, v));

export function parseHex(input: string): [number, number, number] {
  let h = input.trim().replace(/^#/, '');
  if (!/^([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(h)) throw new Error(`Invalid hex colour: ${input}`);
  if (h.length === 3) h = h.replace(/./g, (ch) => ch + ch);
  const n = parseInt(h, 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

const toLinear = (v: number) => {
  const s = v / 255;
  return s <= 0.04045 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
};
const fromLinear = (v: number) => (v <= 0.0031308 ? v * 12.92 : 1.055 * Math.pow(v, 1 / 2.4) - 0.055);

export function hexToOklch(hex: string): Lch {
  const [r8, g8, b8] = parseHex(hex);
  const r = toLinear(r8);
  const g = toLinear(g8);
  const b = toLinear(b8);
  const l_ = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
  const m_ = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
  const s_ = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
  const L = 0.2104542553 * l_ + 0.793617785 * m_ - 0.0040720468 * s_;
  const A = 1.9779984951 * l_ - 2.428592205 * m_ + 0.4505937099 * s_;
  const B = 0.0259040371 * l_ + 0.7827717662 * m_ - 0.808675766 * s_;
  const c = Math.hypot(A, B);
  return { l: L, c, h: c < 1e-4 ? 0 : ((Math.atan2(B, A) * 180) / Math.PI + 360) % 360 };
}

function oklchToLinear({ l, c, h }: Lch): [number, number, number] {
  const a = c * Math.cos((h * Math.PI) / 180);
  const b = c * Math.sin((h * Math.PI) / 180);
  const l_ = (l + 0.3963377774 * a + 0.2158037573 * b) ** 3;
  const m_ = (l - 0.1055613458 * a - 0.0638541728 * b) ** 3;
  const s_ = (l - 0.0894841775 * a - 1.291485548 * b) ** 3;
  return [
    4.0767416621 * l_ - 3.3077115913 * m_ + 0.2309699292 * s_,
    -1.2684380046 * l_ + 2.6097574011 * m_ - 0.3413193965 * s_,
    -0.0041960863 * l_ - 0.7034186147 * m_ + 1.707614701 * s_,
  ];
}

const inGamut = (rgb: [number, number, number]) => rgb.every((v) => v >= -0.0005 && v <= 1.0005);

/** OKLCH -> sRGB hex, reducing chroma until the colour fits the sRGB gamut. */
export function oklchToHex(lch: Lch): string {
  const l = clamp(lch.l, 0, 1);
  let lo = 0;
  let hi = Math.max(0, lch.c);
  let rgb = oklchToLinear({ l, c: hi, h: lch.h });
  if (!inGamut(rgb)) {
    for (let i = 0; i < 20; i++) {
      const mid = (lo + hi) / 2;
      if (inGamut(oklchToLinear({ l, c: mid, h: lch.h }))) lo = mid;
      else hi = mid;
    }
    rgb = oklchToLinear({ l, c: lo, h: lch.h });
  }
  return (
    '#' +
    rgb
      .map((v) =>
        Math.round(clamp(fromLinear(clamp(v, 0, 1)), 0, 1) * 255)
          .toString(16)
          .padStart(2, '0'),
      )
      .join('')
  );
}

export function luminance(hex: string): number {
  const [r, g, b] = parseHex(hex);
  return 0.2126 * toLinear(r) + 0.7152 * toLinear(g) + 0.0722 * toLinear(b);
}

/** WCAG 2.x contrast ratio between two hex colours. */
export function contrast(a: string, b: string): number {
  const la = luminance(a);
  const lb = luminance(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

/** Moves `fg` lighter or darker (keeping its hue) until it reaches `ratio` against every background. */
function readable(fg: Lch, backgrounds: string[], ratio = 4.5): string {
  const min = (hex: string) => Math.min(...backgrounds.map((bg) => contrast(hex, bg)));
  let hex = oklchToHex(fg);
  if (min(hex) >= ratio) return hex;
  const avgBg = backgrounds.reduce((s, bg) => s + luminance(bg), 0) / backgrounds.length;
  const dir = avgBg > 0.3 ? -1 : 1;
  for (let step = 1; step <= 50; step++) {
    const l = clamp(fg.l + dir * step * 0.02, 0, 1);
    hex = oklchToHex({ l, c: fg.c * (1 - step / 60), h: fg.h });
    if (min(hex) >= ratio) return hex;
  }
  const black = min('#000000');
  const white = min('#ffffff');
  return black >= white ? '#000000' : '#ffffff';
}

export type Palette = {
  /** Page/stage background. */
  base: string;
  /** Cards and panels. */
  surface: string;
  /** Raised or inset elements on a surface. */
  surface2: string;
  /** The brand colour, tuned for the mode. Buttons, key shapes. */
  highlight: string;
  /** A darker brand shade for depth (button edges, shadows). */
  highlightDeep: string;
  /** A bright brand tint for glows, shine and particles. */
  glow: string;
  /** Body text. AA on base, surface and surface2. */
  text: string;
  /** Secondary text. AA on base, surface and surface2. */
  muted: string;
  /** Brand-coloured text. AA on base, surface and surface2. */
  accentText: string;
  /** Text on `highlight`. AA. */
  onHighlight: string;
  /** Prize gold, for win states (always paired with an icon and words, never colour alone). */
  gold: string;
  /** Text on `gold`. AA. */
  onGold: string;
  /** Hairlines. */
  line: string;
};

export type Theme = {
  mode: ColorMode;
  brand: string;
  palette: Palette;
  /** CSS custom properties, e.g. { '--iw-base': '#0f0b1a' }. Spread onto a style prop. */
  cssVars: Record<string, string>;
  /** The palette as 0xRRGGBB numbers for PixiJS. */
  pixi: Record<keyof Palette, number>;
};

export const CONTRAST_PAIRS: readonly (readonly [keyof Palette, keyof Palette])[] = [
  ['text', 'base'],
  ['text', 'surface'],
  ['text', 'surface2'],
  ['muted', 'base'],
  ['muted', 'surface'],
  ['muted', 'surface2'],
  ['accentText', 'base'],
  ['accentText', 'surface'],
  ['accentText', 'surface2'],
  ['onHighlight', 'highlight'],
  ['onGold', 'gold'],
];

const kebab = (s: string) => s.replace(/[A-Z]/g, (m) => '-' + m.toLowerCase());

export function buildTheme(brandHex: string, mode: ColorMode = 'dark'): Theme {
  const brand = hexToOklch(brandHex);
  const h = brand.h;
  // A grey brand stays grey; a vivid one tints the neutrals a little.
  const tint = Math.min(brand.c, 0.16);
  const dark = mode === 'dark';

  const base = oklchToHex(dark ? { l: 0.165, c: tint * 0.1, h } : { l: 0.972, c: tint * 0.1, h });
  const surface = oklchToHex(dark ? { l: 0.235, c: tint * 0.12, h } : { l: 0.995, c: tint * 0.03, h });
  const surface2 = oklchToHex(dark ? { l: 0.31, c: tint * 0.16, h } : { l: 0.925, c: tint * 0.16, h });
  const highlight = oklchToHex({ l: clamp(brand.l, dark ? 0.56 : 0.46, dark ? 0.9 : 0.64), c: brand.c, h });
  const highlightDeep = oklchToHex({ l: clamp(brand.l, 0.5, 0.7) - 0.18, c: brand.c * 0.9, h });
  const glow = oklchToHex({ l: dark ? 0.92 : 0.8, c: Math.max(brand.c, 0.02) * 0.9, h });
  const gold = oklchToHex({ l: 0.84, c: 0.16, h: 88 });
  const bgs = [base, surface, surface2];

  const palette: Palette = {
    base,
    surface,
    surface2,
    highlight,
    highlightDeep,
    glow,
    text: readable(dark ? { l: 0.97, c: tint * 0.06, h } : { l: 0.2, c: tint * 0.2, h }, bgs, 7),
    muted: readable(dark ? { l: 0.78, c: tint * 0.14, h } : { l: 0.42, c: tint * 0.2, h }, bgs),
    accentText: readable(dark ? { l: 0.8, c: brand.c, h } : { l: 0.45, c: brand.c, h }, bgs),
    onHighlight: readable({ l: brand.l > 0.6 ? 0.16 : 0.99, c: 0.01, h }, [highlight]),
    gold,
    onGold: readable({ l: 0.2, c: 0.04, h: 88 }, [gold]),
    line: oklchToHex(dark ? { l: 0.38, c: tint * 0.4, h } : { l: 0.86, c: tint * 0.14, h }),
  };

  const cssVars: Record<string, string> = {};
  const pixi = {} as Record<keyof Palette, number>;
  for (const key of Object.keys(palette) as (keyof Palette)[]) {
    cssVars[`--iw-${kebab(key)}`] = palette[key];
    pixi[key] = parseInt(palette[key].slice(1), 16);
  }
  return {
    mode,
    brand:
      '#' +
      parseHex(brandHex)
        .map((v) => v.toString(16).padStart(2, '0'))
        .join(''),
    palette,
    cssVars,
    pixi,
  };
}
