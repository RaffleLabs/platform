import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planPinata, readPinata } from './plan';
import type { PinataPlan } from './plan';
import { pinataSkins } from './skins';
import { PinataStage } from './Stage';

export const pinataDefinition: GameDefinition<PinataPlan> = {
  id: 'pinata',
  name: 'Piñata',
  hint: 'Tap until it bursts.',
  aspect: 0.85,
  mascot: 'sweet',
  skins: pinataSkins,
  plan: planPinata,
  read: readPinata,
  Stage: PinataStage,
};

const Pinata = createGame(pinataDefinition);
export default Pinata;
export { Pinata };
