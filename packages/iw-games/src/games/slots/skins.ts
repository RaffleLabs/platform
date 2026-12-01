import type { Skin } from '../../kit/game';

/** A fun prize machine, not a casino: fruit, treasure and arcade themes; no 7s, BARs, chips or cards. */
export const slotsSkins: readonly Skin[] = [
  {
    id: 'fruit',
    name: 'Classic Fruit',
    symbols: ['star', 'cherry', 'lemon', 'orange', 'grapes', 'melon'],
    decoys: ['clover', 'heart', 'sweet'],
    look: { reel: '#f6f2e7', trim: 'highlight', divider: '#14181c' },
  },
  {
    id: 'treasure',
    name: 'Treasure Cove',
    symbols: ['crown', 'diamond', 'coin', 'key', 'shell', 'anchor'],
    decoys: ['gem-opal', 'gem-ruby', 'gem-emerald'],
    look: { reel: '#f6f2e7', trim: 'gold', divider: '#14181c' },
  },
  {
    id: 'neon',
    name: 'Neon Arcade',
    symbols: ['bolt', 'rocket', 'planet', 'heart', 'moon', 'gift'],
    decoys: ['gem-amethyst', 'gem-topaz', 'sweet'],
    look: { reel: '#f6f2e7', trim: 'glow', divider: '#14181c' },
  },
];
