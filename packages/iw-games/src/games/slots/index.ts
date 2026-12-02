import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planSlots, readSlots } from './plan';
import type { SlotsPlan } from './plan';
import { slotsSkins } from './skins';
import { SlotsStage } from './Stage';

export const slotsDefinition: GameDefinition<SlotsPlan> = {
  id: 'slots',
  name: 'Slots',
  hint: 'Spin for a full line to win.',
  aspect: 0.76,
  mascot: 'cherry',
  skins: slotsSkins,
  plan: planSlots,
  read: readSlots,
  Stage: SlotsStage,
};

const Slots = createGame(slotsDefinition);
export default Slots;
export { Slots };
