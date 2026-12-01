import type { Skin } from '../../kit/game';

/** d0..d3: duck colours. water / deep: the pond. */
export const duckSkins: readonly Skin[] = [
  {
    id: 'fairground',
    name: 'Fairground',
    symbols: ['gift', 'gold-bars', 'coins', 'ticket', 'star', 'clover'],
    decoys: [],
    look: { d0: '#ffd23f', d1: '#ffd23f', d2: '#ffc21a', d3: '#ffe066', water: '#2bb6e8', deep: '#0b6fa8' },
  },
  {
    id: 'rainbow',
    name: 'Rainbow Ducks',
    symbols: ['crown', 'diamond', 'coin', 'key', 'star', 'gift'],
    decoys: [],
    look: { d0: '#ffd23f', d1: '#ff6fae', d2: '#7ee081', d3: '#b79bff', water: '#3a8dde', deep: '#173f8f' },
  },
];
