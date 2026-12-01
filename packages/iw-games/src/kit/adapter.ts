import type { Outcome, PrizeTier, TicketResult } from './contract';
import { LOSE, validateResults, win } from './contract';
import { createRng } from './rng';

/**
 * The engine adapter. The platform provides the real one (backed by Verity); games never decide
 * an outcome themselves. `getResults` must return a result for every ticket asked for.
 *
 * With Verity, `getResults` is the play call (`Verity::play` / `playGroup`): the engine marks the
 * entry revealed as it returns the outcome, so `markRevealed` there only needs to record that the
 * animation was watched (or do nothing). Both calls must be safe to repeat.
 */
export interface EngineAdapter {
  getResults(ticketIds: readonly string[]): Promise<TicketResult[]>;
  markRevealed(ticketId: string): Promise<void>;
}

export type MockAdapterOptions = {
  tiers: readonly PrizeTier[];
  /** Forced outcomes by ticket id; anything not listed is drawn from `winRate`. */
  forced?: Record<string, Outcome>;
  winRate?: number;
  latencyMs?: number;
  /** Fail the first n getResults calls, to exercise the retry state. */
  failFirst?: number;
};

/** A stand-in engine for the playground and tests. Deterministic: outcomes come from the ticket id. */
export function createMockAdapter(
  opts: MockAdapterOptions,
): EngineAdapter & { revealed: string[]; calls: number } {
  let failures = opts.failFirst ?? 0;
  const state = {
    revealed: [] as string[],
    calls: 0,
    async getResults(ticketIds: readonly string[]) {
      state.calls++;
      if (opts.latencyMs) await new Promise((r) => setTimeout(r, opts.latencyMs));
      if (failures > 0) {
        failures--;
        throw new Error('Network error (mock)');
      }
      const results = ticketIds.map((ticketId, i): TicketResult => {
        const rng = createRng(`mock-engine:${ticketId}`);
        const forced = opts.forced?.[ticketId];
        const outcome: Outcome =
          forced ?? (rng.next() < (opts.winRate ?? 0.3) ? win(rng.pick(opts.tiers).id) : LOSE);
        const n = Number(ticketId.replace(/\D+/g, ''));
        return {
          ticketId,
          ticketNumber: Number.isSafeInteger(n) && /\d/.test(ticketId) ? n : i + 1,
          outcome,
        };
      });
      return validateResults(results, opts.tiers);
    },
    async markRevealed(ticketId: string) {
      if (!state.revealed.includes(ticketId)) state.revealed.push(ticketId);
    },
  };
  return state;
}
