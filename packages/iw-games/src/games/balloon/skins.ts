import type { Skin } from '../../kit/game';

/** c0..c5: the balloon colours. */
export const balloonSkins: readonly Skin[] = [
  {
    id: 'party',
    name: 'Party',
    symbols: ['gift', 'gold-bars', 'coins', 'ticket', 'star', 'clover'],
    decoys: [],
    look: { c0: '#ff4f9a', c1: '#ffc93c', c2: '#2ec4f0', c3: '#8b5cff', c4: '#34d399', c5: '#fb7185' },
  },
  {
    id: 'brand',
    name: 'Brand Colours',
    symbols: ['crown', 'diamond', 'coin', 'key', 'star', 'gift'],
    decoys: [],
    look: {
      c0: 'var(--iw-highlight)',
      c1: 'var(--iw-gold)',
      c2: '#f4f6f8',
      c3: 'var(--iw-highlight-deep)',
      c4: 'var(--iw-highlight)',
      c5: 'var(--iw-gold)',
    },
  },
];
