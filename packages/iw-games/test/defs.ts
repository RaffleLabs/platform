import type { GameDefinition } from '../src/kit/game';
import { balloonDefinition } from '../src/games/balloon';
import { bingoDefinition } from '../src/games/bingo';
import { clawDefinition } from '../src/games/claw';
import { duckDefinition } from '../src/games/duck';
import { gemsDefinition } from '../src/games/gems';
import { slotsDefinition } from '../src/games/slots';
import { pinataDefinition } from '../src/games/pinata';
import { plinkoDefinition } from '../src/games/plinko';
import { whackDefinition } from '../src/games/whack';
import { scratchDefinition } from '../src/games/scratch';
import { wheelDefinition } from '../src/games/wheel';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const DEFS: GameDefinition<any>[] = [
  scratchDefinition,
  wheelDefinition,
  gemsDefinition,
  slotsDefinition,
  plinkoDefinition,
  bingoDefinition,
  pinataDefinition,
  whackDefinition,
  clawDefinition,
  duckDefinition,
  balloonDefinition,
];
