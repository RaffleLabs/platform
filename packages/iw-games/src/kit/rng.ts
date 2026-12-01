/**
 * Seeded randomness. Every cosmetic choice in every game comes from an Rng built from the
 * ticket ID, so the same ticket always produces the same layout, path and timing (rule 5).
 * Math.random is never used in game code.
 */
export type Rng = {
  /** Float in [0, 1). */
  next(): number;
  /** Integer in [min, max] inclusive. */
  int(min: number, max: number): number;
  /** Float in [min, max). */
  range(min: number, max: number): number;
  pick<T>(items: readonly T[]): T;
  shuffle<T>(items: readonly T[]): T[];
  /** A child generator that does not disturb this one's sequence. */
  fork(label: string): Rng;
};

function hash(str: string): () => number {
  // xmur3
  let h = 1779033703 ^ str.length;
  for (let i = 0; i < str.length; i++) {
    h = Math.imul(h ^ str.charCodeAt(i), 3432918353);
    h = (h << 13) | (h >>> 19);
  }
  return () => {
    h = Math.imul(h ^ (h >>> 16), 2246822507);
    h = Math.imul(h ^ (h >>> 13), 3266489909);
    return (h ^= h >>> 16) >>> 0;
  };
}

export function createRng(seed: string): Rng {
  const seedFn = hash(seed);
  // sfc32
  let a = seedFn();
  let b = seedFn();
  let c = seedFn();
  let d = seedFn();
  const next = () => {
    a >>>= 0;
    b >>>= 0;
    c >>>= 0;
    d >>>= 0;
    let t = (a + b) | 0;
    a = b ^ (b >>> 9);
    b = (c + (c << 3)) | 0;
    c = (c << 21) | (c >>> 11);
    d = (d + 1) | 0;
    t = (t + d) | 0;
    c = (c + t) | 0;
    return (t >>> 0) / 4294967296;
  };
  for (let i = 0; i < 12; i++) next();
  const rng: Rng = {
    next,
    int: (min, max) => min + Math.floor(next() * (max - min + 1)),
    range: (min, max) => min + next() * (max - min),
    pick: (items) => {
      if (items.length === 0) throw new Error('pick() from an empty list');
      return items[Math.floor(next() * items.length)] as never;
    },
    shuffle: (items) => {
      const out = items.slice();
      for (let i = out.length - 1; i > 0; i--) {
        const j = Math.floor(next() * (i + 1));
        const tmp = out[i]!;
        out[i] = out[j]!;
        out[j] = tmp;
      }
      return out;
    },
    fork: (label) => createRng(`${seed}\u0000${label}`),
  };
  return rng;
}

/**
 * Generate-then-filter (rule 3): draw candidate layouts from the seeded generator and return the
 * first one the filter accepts. Deterministic for a given seed. Throws rather than ever returning
 * a rejected layout.
 */
export function generateFiltered<T>(
  rng: Rng,
  make: (rng: Rng, attempt: number) => T,
  accept: (c: T) => boolean,
): T {
  for (let attempt = 0; attempt < 500; attempt++) {
    const candidate = make(rng, attempt);
    if (accept(candidate)) return candidate;
  }
  throw new Error('No acceptable layout found in 500 attempts');
}
