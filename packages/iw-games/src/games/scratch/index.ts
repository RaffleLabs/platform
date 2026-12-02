import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planScratch, readScratch } from './plan';
import type { ScratchPlan } from './plan';
import { scratchSkins } from './skins';
import { ScratchStage } from './Stage';

export const scratchDefinition: GameDefinition<ScratchPlan> = {
  id: 'scratch',
  name: 'Scratch Card',
  hint: 'Scratch the panels. Match 3 to win.',
  aspect: 0.74,
  mascot: 'star',
  skins: scratchSkins,
  plan: planScratch,
  read: readScratch,
  Stage: ScratchStage,
};

const ScratchCard = createGame(scratchDefinition);
export default ScratchCard;
export { ScratchCard };
