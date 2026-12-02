import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planClaw, readClaw } from './plan';
import type { ClawPlan } from './plan';
import { clawSkins } from './skins';
import { ClawStage } from './Stage';

export const clawDefinition: GameDefinition<ClawPlan> = {
  id: 'claw',
  name: 'Claw Machine',
  hint: 'Move the claw and press GRAB.',
  aspect: 0.73,
  mascot: 'gift',
  skins: clawSkins,
  plan: planClaw,
  read: readClaw,
  Stage: ClawStage,
};

const Claw = createGame(clawDefinition);
export default Claw;
export { Claw };
