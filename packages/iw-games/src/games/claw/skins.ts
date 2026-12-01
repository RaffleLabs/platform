import type { Skin } from '../../kit/game';

/** c0..c4: the capsule colours. */
export const clawSkins: readonly Skin[] = [
  {
    id: 'arcade',
    name: 'Arcade',
    symbols: ['gift', 'gold-bars', 'coins', 'ticket', 'star', 'clover'],
    decoys: [],
    look: { c0: '#ff4f9a', c1: '#ffc93c', c2: '#2ec4f0', c3: '#8b5cff', c4: '#34d399' },
  },
  {
    id: 'candy',
    name: 'Candy Shop',
    symbols: ['crown', 'diamond', 'coin', 'key', 'star', 'heart'],
    decoys: [],
    look: { c0: '#fb7185', c1: '#fdba74', c2: '#f9a8d4', c3: '#a5b4fc', c4: '#86efac' },
  },
];
