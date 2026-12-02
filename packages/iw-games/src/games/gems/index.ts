import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planGems, readGems } from './plan';
import type { GemsPlan } from './plan';
import { gemsSkins } from './skins';
import { GemsStage } from './Stage';

export const gemsDefinition: GameDefinition<GemsPlan> = {
  id: 'gems',
  name: 'Gems',
  hint: 'Smash 6 tiles. 3 matching gems win.',
  aspect: 0.82,
  mascot: 'diamond',
  skins: gemsSkins,
  plan: planGems,
  read: readGems,
  Stage: GemsStage,
};

const Gems = createGame(gemsDefinition);
export default Gems;
export { Gems };
