import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planPlinko, readPlinko } from './plan';
import type { PlinkoPlan } from './plan';
import { plinkoSkins } from './skins';
import { PlinkoStage } from './Stage';

export const plinkoDefinition: GameDefinition<PlinkoPlan> = {
  id: 'plinko',
  name: 'Plinko',
  hint: 'Carry the ball and let it go.',
  aspect: 0.7,
  stamp: 'top',
  mascot: 'coin',
  skins: plinkoSkins,
  plan: planPlinko,
  read: readPlinko,
  Stage: PlinkoStage,
};

const Plinko = createGame(plinkoDefinition);
export default Plinko;
export { Plinko };
