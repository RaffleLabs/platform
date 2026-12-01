import type { Skin } from '../../kit/game';

export const pinataSkins: readonly Skin[] = [
  {
    id: 'fiesta',
    name: 'Fiesta Star',
    symbols: ['gift', 'gold-bars', 'coins', 'ticket', 'star', 'clover'],
    decoys: ['sweet', 'sweet-yellow'],
    look: { art: 'pinata-star', c1: '#ff4f9a', c2: '#ffc93c', c3: '#2ec4f0', c4: '#8b5cff' },
  },
  {
    id: 'rainbow',
    name: 'Rainbow Burst',
    symbols: ['crown', 'gift', 'diamond', 'star', 'coin', 'heart'],
    decoys: ['sweet', 'sweet-yellow'],
    look: { art: 'pinata-ball', c1: '#ef4444', c2: '#1fc8b4', c3: '#2f7df0', c4: '#ffc93c' },
  },
];
