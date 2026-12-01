import type { Skin } from '../../kit/game';

export const wheelSkins: readonly Skin[] = [
  {
    id: 'carnival',
    name: 'Carnival Lights',
    symbols: ['gold-bars', 'coins', 'ticket', 'gift', 'star', 'clover'],
    decoys: [],
    look: {
      prize: 'var(--iw-highlight)',
      prizeInk: 'var(--iw-on-highlight)',
      miss: 'var(--iw-surface)',
      missInk: 'var(--iw-muted)',
      rim: 'var(--iw-highlight)',
      bulbs: '1',
    },
  },
  {
    id: 'sunburst',
    name: 'Sunburst',
    symbols: ['crown', 'diamond', 'coin', 'key', 'star', 'gift'],
    decoys: [],
    look: {
      prize: 'var(--iw-surface2)',
      prizeInk: 'var(--iw-text)',
      miss: 'var(--iw-base)',
      missInk: 'var(--iw-muted)',
      rim: 'var(--iw-gold)',
      bulbs: '0',
    },
  },
];
