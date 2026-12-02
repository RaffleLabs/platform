import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planWhack, readWhack } from './plan';
import type { WhackPlan } from './plan';
import { whackSkins } from './skins';
import { WhackStage } from './Stage';

export const whackDefinition: GameDefinition<WhackPlan> = {
  id: 'whack',
  name: 'Whack-a-Mole',
  hint: 'Bonk them. The last one has your prize.',
  aspect: 0.88,
  mascot: 'clover',
  skins: whackSkins,
  plan: planWhack,
  read: readWhack,
  Stage: WhackStage,
};

const WhackAMole = createGame(whackDefinition);
export default WhackAMole;
export { WhackAMole };
