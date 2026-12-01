import { createGame } from '../../kit/GameHost';
import type { GameDefinition } from '../../kit/game';
import { planBingo, readBingo } from './plan';
import type { BingoPlan } from './plan';
import { bingoSkins } from './skins';
import { BingoStage } from './Stage';

export const bingoDefinition: GameDefinition<BingoPlan> = {
  id: 'bingo',
  name: 'Bingo',
  hint: 'Call the numbers. A full line wins.',
  aspect: 0.78,
  mascot: 'clover',
  skins: bingoSkins,
  plan: planBingo,
  read: readBingo,
  Stage: BingoStage,
};

const Bingo = createGame(bingoDefinition);
export default Bingo;
export { Bingo };
