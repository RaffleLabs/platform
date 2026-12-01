import type { Skin } from '../../kit/game';

export const plinkoSkins: readonly Skin[] = [
  {
    id: 'arcade',
    name: 'Arcade Drop',
    symbols: ['gold-bars', 'coins', 'ticket', 'gift', 'star', 'clover'],
    decoys: [],
    look: { peg: 'highlight', ball: 'gold', board: 'surface', ballSymbol: '' },
  },
  {
    id: 'sweet',
    name: 'Sweet Drop',
    symbols: ['crown', 'gift', 'heart', 'star', 'coin', 'clover'],
    decoys: [],
    look: { peg: 'text', ball: 'text', board: 'surface', ballSymbol: 'sweet' },
  },
];
