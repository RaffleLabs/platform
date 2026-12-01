import type { Skin } from '../../kit/game';

/** signX / signY / signSize: where the blank sign sits in the "-sign" picture, as fractions of it. */
export const whackSkins: readonly Skin[] = [
  {
    id: 'garden',
    name: 'Garden Moles',
    symbols: ['gift', 'gold-bars', 'coins', 'ticket', 'star', 'clover'],
    decoys: [],
    look: {
      critter: 'mole',
      texture: 'textures/grass.webp',
      ground: '#4f9a3a',
      rim: '#5a3d26',
      hole: '#1c120b',
      signX: '0.688',
      signY: '0.441',
      signSize: '0.2',
    },
  },
  {
    id: 'moon',
    name: 'Moon Critters',
    symbols: ['rocket', 'planet', 'moon', 'star', 'bolt', 'gift'],
    decoys: [],
    look: {
      critter: 'alien',
      texture: 'textures/moon-ground.webp',
      ground: '#6d6a8f',
      rim: '#8e8ba8',
      hole: '#17142b',
      signX: '0.689',
      signY: '0.403',
      signSize: '0.24',
    },
  },
];
