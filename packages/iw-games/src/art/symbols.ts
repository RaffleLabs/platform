/**
 * Original symbol art, drawn in code. Each symbol is plain SVG markup in a 100x100 box using only
 * solid fills and strokes, so the same markup renders in React (inline SVG) and in PixiJS
 * (Graphics.svg). No third-party art is used anywhere (see ASSETS.md).
 */
export type SymbolArt = { id: string; label: string; svg: string };

const poly = (pts: number[][]) => pts.map((p) => p.map((v) => Math.round(v * 10) / 10).join(',')).join(' ');
const ring = (n: number, r: number, rot = -90, cx = 50, cy = 50) =>
  Array.from({ length: n }, (_, i) => {
    const a = ((rot + (360 / n) * i) * Math.PI) / 180;
    return [cx + r * Math.cos(a), cy + r * Math.sin(a)];
  });
const starPts = (n: number, outer: number, inner: number, cx = 50, cy = 50) => {
  const o = ring(n, outer, -90, cx, cy);
  const i = ring(n, inner, -90 + 180 / n, cx, cy);
  return poly(o.flatMap((p, k) => [p, i[k]!]));
};
const gem = (pts: number[][], main: string, light: string, dark: string) => {
  const inner = pts.map(([x, y]) => [50 + (x! - 50) * 0.55, 50 + (y! - 50) * 0.55]);
  const facets = pts
    .map((p, i) => {
      const q = pts[(i + 1) % pts.length]!;
      const a = inner[i]!;
      const b = inner[(i + 1) % pts.length]!;
      const mid = (p[1]! + q[1]!) / 2;
      return `<polygon points="${poly([p, q, b, a])}" fill="${mid < 42 ? light : mid > 58 ? dark : main}"/>`;
    })
    .join('');
  return `${facets}<polygon points="${poly(inner)}" fill="${main}"/><polygon points="${poly(
    inner.slice(0, Math.ceil(inner.length / 2) + 1),
  )}" fill="${light}"/><polygon points="${poly(pts)}" fill="none" stroke="${dark}" stroke-width="3" stroke-linejoin="round"/>`;
};

const list: SymbolArt[] = [
  {
    id: 'cherry',
    label: 'Cherry',
    svg: `<path d="M34 60 Q40 26 68 15 Q60 40 66 58" fill="none" stroke="#2e7d32" stroke-width="5" stroke-linecap="round"/><path d="M68 15 Q88 10 92 26 Q76 33 68 15Z" fill="#43a047"/><circle cx="33" cy="70" r="20" fill="#e53935"/><circle cx="68" cy="68" r="20" fill="#c62828"/><circle cx="26" cy="63" r="6" fill="#ff8a80"/><circle cx="61" cy="61" r="6" fill="#ef9a9a"/>`,
  },
  {
    id: 'lemon',
    label: 'Lemon',
    svg: `<path d="M10 56 Q16 22 54 18 Q80 10 90 28 Q96 62 64 80 Q30 94 10 56Z" fill="#fdd835"/><path d="M10 56 Q30 78 64 80 Q88 66 90 40 Q78 70 44 72 Q22 72 10 56Z" fill="#f9a825"/><path d="M28 42 Q40 28 58 27" fill="none" stroke="#fff9c4" stroke-width="6" stroke-linecap="round"/>`,
  },
  {
    id: 'orange',
    label: 'Orange',
    svg: `<circle cx="50" cy="56" r="34" fill="#fb8c00"/><path d="M18 62 Q30 92 62 88 Q84 80 84 56 Q76 78 50 80 Q28 80 18 62Z" fill="#ef6c00"/><path d="M50 24 Q56 6 76 10 Q72 26 50 24Z" fill="#43a047"/><circle cx="36" cy="42" r="7" fill="#ffcc80"/>`,
  },
  {
    id: 'grapes',
    label: 'Grapes',
    svg: `<path d="M50 24 Q52 12 62 8" fill="none" stroke="#5d4037" stroke-width="5" stroke-linecap="round"/><path d="M52 20 Q70 8 82 20 Q70 32 52 20Z" fill="#43a047"/>${[
      [32, 38],
      [50, 36],
      [68, 38],
      [41, 55],
      [59, 55],
      [50, 73],
    ]
      .map(
        ([x, y], i) =>
          `<circle cx="${x}" cy="${y}" r="13" fill="${i % 2 ? '#7b1fa2' : '#8e24aa'}"/><circle cx="${x! - 4}" cy="${y! - 4}" r="4" fill="#ce93d8"/>`,
      )
      .join('')}`,
  },
  {
    id: 'melon',
    label: 'Watermelon',
    svg: `<path d="M8 36 A42 42 0 0 0 92 36 Z" fill="#2e7d32"/><path d="M15 36 A35 35 0 0 0 85 36 Z" fill="#f1f8e9"/><path d="M20 36 A30 30 0 0 0 80 36 Z" fill="#ef5350"/>${[
      [36, 46],
      [50, 54],
      [64, 46],
      [44, 60],
      [57, 62],
    ]
      .map(([x, y]) => `<ellipse cx="${x}" cy="${y}" rx="2.6" ry="4" fill="#3e2723"/>`)
      .join('')}`,
  },
  {
    id: 'star',
    label: 'Star',
    svg: `<polygon points="${starPts(5, 44, 19)}" fill="#ffb300" stroke="#f57f17" stroke-width="3" stroke-linejoin="round"/><polygon points="${starPts(5, 24, 11, 50, 48)}" fill="#ffe082"/>`,
  },
  {
    id: 'crown',
    label: 'Crown',
    svg: `<polygon points="12,74 8,30 30,50 50,18 70,50 92,30 88,74" fill="#ffb300" stroke="#f57f17" stroke-width="3" stroke-linejoin="round"/><rect x="12" y="70" width="76" height="14" rx="4" fill="#f57f17"/><circle cx="50" cy="56" r="7" fill="#e53935"/><circle cx="28" cy="62" r="5" fill="#1e88e5"/><circle cx="72" cy="62" r="5" fill="#43a047"/><circle cx="8" cy="29" r="5" fill="#ffe082"/><circle cx="50" cy="17" r="5" fill="#ffe082"/><circle cx="92" cy="29" r="5" fill="#ffe082"/>`,
  },
  {
    id: 'diamond',
    label: 'Diamond',
    svg: `<polygon points="50,94 6,38 26,12 74,12 94,38" fill="#4fc3f7" stroke="#0277bd" stroke-width="3" stroke-linejoin="round"/><polygon points="6,38 26,12 38,38" fill="#b3e5fc"/><polygon points="38,38 26,12 74,12 62,38" fill="#e1f5fe"/><polygon points="62,38 74,12 94,38" fill="#81d4fa"/><polygon points="38,38 62,38 50,94" fill="#29b6f6"/><polygon points="6,38 38,38 50,94" fill="#039be5"/>`,
  },
  {
    id: 'coin',
    label: 'Gold coin',
    svg: `<circle cx="50" cy="50" r="42" fill="#f57f17"/><circle cx="50" cy="48" r="40" fill="#ffb300"/><circle cx="50" cy="48" r="30" fill="#ffca28" stroke="#f57f17" stroke-width="3"/><polygon points="${starPts(5, 19, 8, 50, 48)}" fill="#f57f17"/><path d="M24 32 Q34 18 50 16" fill="none" stroke="#fff8e1" stroke-width="5" stroke-linecap="round"/>`,
  },
  {
    id: 'key',
    label: 'Key',
    svg: `<circle cx="30" cy="34" r="20" fill="none" stroke="#ffb300" stroke-width="11"/><path d="M44 48 L84 88" fill="none" stroke="#ffb300" stroke-width="11" stroke-linecap="round"/><path d="M66 70 L78 58 M76 80 L86 70" fill="none" stroke="#f57f17" stroke-width="9" stroke-linecap="round"/><circle cx="24" cy="28" r="4" fill="#ffe082"/>`,
  },
  {
    id: 'shell',
    label: 'Pearl shell',
    svg: `<path d="M50 88 Q4 70 10 30 Q30 8 50 14 Q70 8 90 30 Q96 70 50 88Z" fill="#f48fb1" stroke="#c2185b" stroke-width="3" stroke-linejoin="round"/><path d="M50 86 L26 22 M50 86 L50 16 M50 86 L74 22" fill="none" stroke="#c2185b" stroke-width="3" stroke-linecap="round"/><circle cx="50" cy="62" r="13" fill="#fafafa" stroke="#bdbdbd" stroke-width="2"/><circle cx="46" cy="58" r="4" fill="#ffffff"/>`,
  },
  {
    id: 'anchor',
    label: 'Anchor',
    svg: `<circle cx="50" cy="18" r="9" fill="none" stroke="#546e7a" stroke-width="7"/><path d="M50 27 L50 86 M30 42 L70 42" fill="none" stroke="#546e7a" stroke-width="9" stroke-linecap="round"/><path d="M14 60 Q18 88 50 88 Q82 88 86 60" fill="none" stroke="#78909c" stroke-width="9" stroke-linecap="round"/>`,
  },
  {
    id: 'bolt',
    label: 'Lightning bolt',
    svg: `<polygon points="60,4 16,56 44,56 34,96 84,40 54,40" fill="#ffee58" stroke="#f9a825" stroke-width="4" stroke-linejoin="round"/><polygon points="56,16 30,48 46,48" fill="#fffde7"/>`,
  },
  {
    id: 'heart',
    label: 'Heart',
    svg: `<path d="M50 90 Q4 56 10 30 Q16 10 34 14 Q46 16 50 30 Q54 16 66 14 Q84 10 90 30 Q96 56 50 90Z" fill="#ec407a" stroke="#ad1457" stroke-width="3" stroke-linejoin="round"/><path d="M24 30 Q28 22 38 24" fill="none" stroke="#f8bbd0" stroke-width="6" stroke-linecap="round"/>`,
  },
  {
    id: 'planet',
    label: 'Planet',
    svg: `<circle cx="50" cy="50" r="28" fill="#7e57c2"/><path d="M26 62 Q50 84 76 60 Q60 72 26 62Z" fill="#5e35b1"/><ellipse cx="50" cy="54" rx="46" ry="11" fill="none" stroke="#4dd0e1" stroke-width="6"/><path d="M22 50 A28 28 0 0 1 78 50 Z" fill="#7e57c2"/><circle cx="40" cy="38" r="6" fill="#b39ddb"/>`,
  },
  {
    id: 'moon',
    label: 'Moon',
    svg: `<path d="M64 8 A44 44 0 1 0 92 66 A36 36 0 0 1 64 8Z" fill="#fff59d" stroke="#fbc02d" stroke-width="3" stroke-linejoin="round"/><circle cx="34" cy="50" r="6" fill="#fdd835"/><circle cx="48" cy="72" r="4" fill="#fdd835"/>`,
  },
  {
    id: 'clover',
    label: 'Clover',
    svg: `<path d="M50 52 Q56 78 66 94" fill="none" stroke="#2e7d32" stroke-width="6" stroke-linecap="round"/>${[
      [50, 28],
      [28, 50],
      [72, 50],
      [50, 66],
    ]
      .map(([x, y]) => `<circle cx="${x}" cy="${y}" r="19" fill="#43a047"/>`)
      .join(
        '',
      )}<circle cx="50" cy="48" r="10" fill="#66bb6a"/><circle cx="43" cy="22" r="5" fill="#a5d6a7"/>`,
  },
  {
    id: 'rocket',
    label: 'Rocket',
    svg: `<path d="M50 4 Q76 30 68 70 L32 70 Q24 30 50 4Z" fill="#eceff1" stroke="#78909c" stroke-width="3" stroke-linejoin="round"/><polygon points="32,52 12,78 32,70" fill="#e53935"/><polygon points="68,52 88,78 68,70" fill="#e53935"/><circle cx="50" cy="38" r="10" fill="#29b6f6" stroke="#0277bd" stroke-width="3"/><polygon points="38,72 50,98 62,72" fill="#ffa726"/>`,
  },
  { id: 'gem-ruby', label: 'Ruby', svg: gem(ring(8, 44, -67.5), '#e53935', '#ff8a80', '#b71c1c') },
  {
    id: 'gem-emerald',
    label: 'Emerald',
    svg: gem(
      [
        [28, 8],
        [72, 8],
        [90, 26],
        [90, 74],
        [72, 92],
        [28, 92],
        [10, 74],
        [10, 26],
      ],
      '#2e9e4f',
      '#a5d6a7',
      '#1b5e20',
    ),
  },
  {
    id: 'gem-sapphire',
    label: 'Sapphire',
    svg: gem(
      [
        [50, 4],
        [80, 40],
        [88, 66],
        [70, 92],
        [30, 92],
        [12, 66],
        [20, 40],
      ],
      '#1e88e5',
      '#90caf9',
      '#0d47a1',
    ),
  },
  { id: 'gem-amethyst', label: 'Amethyst', svg: gem(ring(6, 45), '#8e24aa', '#e1bee7', '#4a148c') },
  { id: 'gem-topaz', label: 'Topaz', svg: gem(ring(3, 50, -90, 50, 58), '#ffb300', '#ffecb3', '#e65100') },
  {
    id: 'gem-opal',
    label: 'Opal',
    svg: gem(
      [
        [50, 4],
        [92, 50],
        [50, 96],
        [8, 50],
      ],
      '#26c6da',
      '#b2ebf2',
      '#00838f',
    ),
  },
  {
    id: 'coins',
    label: 'Gold coins',
    svg: `<ellipse cx="58" cy="74" rx="30" ry="12" fill="#f57f17"/><ellipse cx="58" cy="68" rx="30" ry="12" fill="#ffb300"/><ellipse cx="58" cy="58" rx="30" ry="12" fill="#f57f17"/><ellipse cx="58" cy="52" rx="30" ry="12" fill="#ffb300"/><ellipse cx="58" cy="42" rx="30" ry="12" fill="#f57f17"/><ellipse cx="58" cy="36" rx="30" ry="12" fill="#ffca28"/><circle cx="28" cy="62" r="22" fill="#ffb300" stroke="#f57f17" stroke-width="4"/>`,
  },
  {
    id: 'gold-bars',
    label: 'Gold bars',
    svg: `<polygon points="8,82 18,58 46,58 54,82" fill="#ffb300" stroke="#f57f17" stroke-width="3"/><polygon points="46,82 56,58 84,58 92,82" fill="#ffb300" stroke="#f57f17" stroke-width="3"/><polygon points="28,56 38,32 64,32 72,56" fill="#ffca28" stroke="#f57f17" stroke-width="3"/>`,
  },
  {
    id: 'ticket',
    label: 'Ticket',
    svg: `<polygon points="8,34 92,22 96,40 90,44 94,58 98,60 96,78 12,90 8,72 14,68 10,54 4,50" fill="#ffb300" stroke="#f57f17" stroke-width="3" stroke-linejoin="round"/><polygon points="${starPts(5, 16, 7, 50, 56)}" fill="#f57f17"/>`,
  },
  {
    id: 'sweet-yellow',
    label: 'Wrapped sweet',
    svg: `<polygon points="4,30 28,44 28,56 4,70" fill="#fdd835"/><polygon points="96,30 72,44 72,56 96,70" fill="#fdd835"/><ellipse cx="50" cy="50" rx="28" ry="24" fill="#ffca28" stroke="#f57f17" stroke-width="3"/>`,
  },
  {
    id: 'sweet',
    label: 'Wrapped sweet',
    svg: `<polygon points="4,30 28,44 28,56 4,70" fill="#f06292"/><polygon points="96,30 72,44 72,56 96,70" fill="#f06292"/><ellipse cx="50" cy="50" rx="28" ry="24" fill="#ec407a" stroke="#ad1457" stroke-width="3"/><path d="M34 34 Q50 50 34 66 M50 27 Q66 50 50 73" fill="none" stroke="#fce4ec" stroke-width="5" stroke-linecap="round"/>`,
  },
  {
    id: 'gift',
    label: 'Gift box',
    svg: `<rect x="14" y="40" width="72" height="50" rx="6" fill="#42a5f5"/><rect x="8" y="26" width="84" height="20" rx="6" fill="#1e88e5"/><rect x="42" y="26" width="16" height="64" fill="#ffca28"/><path d="M50 26 Q28 2 22 18 Q22 28 50 26Z M50 26 Q72 2 78 18 Q78 28 50 26Z" fill="#ffb300"/>`,
  },
];

export const SYMBOLS: Readonly<Record<string, SymbolArt>> = Object.fromEntries(list.map((s) => [s.id, s]));
export const SYMBOL_IDS: readonly string[] = list.map((s) => s.id);

export function symbolArt(id: string): SymbolArt {
  const art = SYMBOLS[id];
  if (!art) throw new Error(`Unknown symbol "${id}"`);
  return art;
}

/** A full standalone SVG document for a symbol (used by Pixi's Graphics.svg). */
export function symbolSvg(id: string): string {
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">${symbolArt(id).svg}</svg>`;
}
