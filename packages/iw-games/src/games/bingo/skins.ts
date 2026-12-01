import type { Skin } from '../../kit/game';

export const bingoSkins: readonly Skin[] = [
  {
    id: 'hall',
    name: 'Classic Hall',
    symbols: ['star', 'gift', 'coin', 'clover', 'heart', 'bolt'],
    decoys: [],
    look: { daub: '50%', cell: '16%', ball: 'var(--iw-highlight)', cellBg: '#f4efe2', cellInk: '#14181c' },
  },
  {
    id: 'neon',
    name: 'Neon Night',
    symbols: ['bolt', 'planet', 'rocket', 'moon', 'heart', 'star'],
    decoys: [],
    look: {
      daub: '50%',
      cell: '50%',
      ball: 'var(--iw-gold)',
      cellBg: 'var(--iw-base)',
      cellInk: 'var(--iw-text)',
    },
  },
];
