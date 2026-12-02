import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planBalloon, readBalloon } from './plan';
import type { BalloonPlan } from './plan';
import { balloonSkins } from './skins';
import { BalloonStage } from './Stage';

export const balloonDefinition: GameDefinition<BalloonPlan> = {
  id: 'balloon',
  name: 'Balloon Pop',
  hint: 'Pop up to 3 balloons to find a prize.',
  aspect: 0.72,
  mascot: 'gift',
  skins: balloonSkins,
  plan: planBalloon,
  read: readBalloon,
  Stage: BalloonStage,
};

const Balloon = createGame(balloonDefinition);
export default Balloon;
export { Balloon };
