import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planDuck, readDuck } from './plan';
import type { DuckPlan } from './plan';
import { duckSkins } from './skins';
import { DuckStage } from './Stage';

export const duckDefinition: GameDefinition<DuckPlan> = {
  id: 'duck',
  name: 'Hook a Duck',
  hint: 'Hook a duck to see what is underneath.',
  aspect: 0.77,
  mascot: 'star',
  skins: duckSkins,
  plan: planDuck,
  read: readDuck,
  Stage: DuckStage,
};

const Duck = createGame(duckDefinition);
export default Duck;
export { Duck };
