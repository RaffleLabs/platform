import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planWheel, readWheel } from './plan';
import type { WheelPlan } from './plan';
import { wheelSkins } from './skins';
import { WheelStage } from './Stage';

export const wheelDefinition: GameDefinition<WheelPlan> = {
  id: 'wheel',
  name: 'Spin the Wheel',
  hint: 'Spin it with your finger or tap SPIN.',
  aspect: 0.86,
  tall: 0.76,
  mascot: 'gift',
  skins: wheelSkins,
  plan: planWheel,
  read: readWheel,
  Stage: WheelStage,
};

const SpinTheWheel = createGame(wheelDefinition);
export default SpinTheWheel;
export { SpinTheWheel };
