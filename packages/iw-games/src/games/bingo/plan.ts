import type { Outcome } from '../../kit/contract';
import { LOSE, win } from '../../kit/contract';
import type { PlanInput } from '../../kit/game';
import { createRng, generateFiltered } from '../../kit/rng';
import type { Rng } from '../../kit/rng';

export const CALLS = 12;
export const FREE = 12;

/** The 12 lines of a 5x5 card as cell indexes: 5 rows, 5 columns, 2 diagonals. */
export const LINES: readonly (readonly number[])[] = [
  ...Array.from({ length: 5 }, (_, r) => Array.from({ length: 5 }, (_, c) => r * 5 + c)),
  ...Array.from({ length: 5 }, (_, c) => Array.from({ length: 5 }, (_, r) => r * 5 + c)),
  [0, 6, 12, 18, 24],
  [4, 8, 12, 16, 20],
];

export type BingoPlan = {
  /** 25 numbers, row by row. Column c holds numbers from c*15+1 to c*15+15. Index 12 is the free square (0). */
  card: number[];
  /** The numbers called, in order. */
  calls: number[];
  /** The prize printed for a completed line. Present exactly when the calls complete a line. */
  linePrize: string | null;
  gaps: number[];
  settle: number;
};

/** Which card cells are marked after the first `count` calls (the free square always is). */
export function markedAfter(
  card: readonly number[],
  calls: readonly number[],
  count = calls.length,
): boolean[] {
  const called = new Set(calls.slice(0, count));
  return card.map((n, i) => i === FREE || called.has(n));
}

export function completeLines(marked: readonly boolean[]): number[] {
  return LINES.flatMap((line, i) => (line.every((c) => marked[c]) ? [i] : []));
}

export const maxInAnyLine = (marked: readonly boolean[]) =>
  Math.max(...LINES.map((line) => line.filter((c) => marked[c]).length));

/**
 * Rule 3 for Bingo. A losing card never has more than 3 squares marked in any line (the free square
 * counts), so it is never "one away". A winning card completes exactly one line, on the last call.
 */
export function bingoNearMiss(card: readonly number[], calls: readonly number[], winning: boolean): boolean {
  const end = markedAfter(card, calls);
  if (!winning) return maxInAnyLine(end) > 3;
  if (completeLines(end).length !== 1) return true;
  return completeLines(markedAfter(card, calls, calls.length - 1)).length !== 0;
}

function makeCard(r: Rng): number[] {
  const cols = Array.from({ length: 5 }, (_, c) =>
    r.shuffle(Array.from({ length: 15 }, (_, i) => c * 15 + i + 1)).slice(0, 5),
  );
  return Array.from({ length: 25 }, (_, i) => (i === FREE ? 0 : cols[i % 5]![Math.floor(i / 5)]!));
}

export function planBingo({ result }: PlanInput): BingoPlan {
  const rng = createRng(`bingo:${result.ticketId}`);
  const winner = result.outcome.kind === 'win' ? result.outcome.prizeTierId : null;
  const { card, calls } = generateFiltered(
    rng,
    (r) => {
      const card = makeCard(r);
      const onCard = new Set(card);
      const off = r.shuffle(Array.from({ length: 75 }, (_, i) => i + 1).filter((n) => !onCard.has(n)));
      const cells = r.shuffle(card.map((_, i) => i).filter((i) => i !== FREE));
      const marked = card.map((_, i) => i === FREE);
      const chosen: number[] = [];
      let last: number | null = null;
      if (winner) {
        const line = r.shuffle(r.pick(LINES).filter((c) => c !== FREE));
        line.forEach((c) => (marked[c] = true));
        last = card[line[0]!]!;
        chosen.push(...line.slice(1).map((c) => card[c]!));
      }
      // Add other squares one at a time, skipping any that would push a line too far.
      const extra = winner ? r.int(2, 3) : r.int(5, 7);
      const limit = winner ? 4 : 3;
      let added = 0;
      for (const c of cells) {
        if (added >= extra) break;
        if (marked[c]) continue;
        marked[c] = true;
        if (
          LINES.some((l) => l.includes(c) && l.filter((x) => marked[x]).length > limit) ||
          completeLines(marked).length > (winner ? 1 : 0)
        ) {
          marked[c] = false;
          continue;
        }
        chosen.push(card[c]!);
        added++;
      }
      const body = r.shuffle([...chosen, ...off.slice(0, CALLS - chosen.length - (last === null ? 0 : 1))]);
      return { card, calls: last === null ? body : [...body, last] };
    },
    (c) =>
      c.calls.length === CALLS &&
      new Set(c.calls).size === CALLS &&
      !bingoNearMiss(c.card, c.calls, winner !== null),
  );
  const t = rng.fork('timing');
  return {
    card,
    calls,
    linePrize: winner,
    gaps: calls.map((_, i) => (i === 0 ? 500 : t.int(700, 900))),
    settle: 1000,
  };
}

export function readBingo(plan: BingoPlan): Outcome {
  const lines = completeLines(markedAfter(plan.card, plan.calls));
  if (lines.length > 1) throw new Error('Bingo card shows more than one line');
  if (lines.length === 1) {
    if (!plan.linePrize) throw new Error('Bingo card completes a line with no prize printed');
    return win(plan.linePrize);
  }
  if (plan.linePrize) throw new Error('Bingo card prints a prize but completes no line');
  return LOSE;
}
