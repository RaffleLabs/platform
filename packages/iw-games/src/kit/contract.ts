import * as z from 'zod/mini';

/** The result contract. A game is handed results that are already decided and only reveals them. */
export const outcomeSchema = z.discriminatedUnion('kind', [
  z.object({ kind: z.literal('win'), prizeTierId: z.string().check(z.minLength(1)) }),
  z.object({ kind: z.literal('lose') }),
]);

export const ticketResultSchema = z.object({
  /** Seeds all cosmetic randomness. */
  ticketId: z.string().check(z.minLength(1)),
  ticketNumber: z.number().check(z.int(), z.gte(0)),
  outcome: outcomeSchema,
});

/** An image address an operator may supply: http(s), a site-relative path, or an inline image. */
export const IMAGE_URL = /^(https?:\/\/|\/(?!\/)|data:image\/(png|jpeg|webp|gif|avif);base64,)/i;
export const imageUrlSchema = z
  .string()
  .check(z.regex(IMAGE_URL, 'Expected an http(s), site-relative or data:image URL'));

export const prizeTierSchema = z.object({
  id: z.string().check(z.minLength(1)),
  name: z.string().check(z.minLength(1)),
  imageUrl: z.optional(imageUrlSchema),
  valueLabel: z.optional(z.string()),
  /** 1 is the top prize. */
  rank: z.number().check(z.int(), z.gte(1)),
  /** Optional extension (Verity's value_pence). When every tier won has it, the win total is a sum. */
  valuePence: z.optional(z.number().check(z.int(), z.gte(0))),
});

export type Outcome = z.infer<typeof outcomeSchema>;
export type TicketResult = z.infer<typeof ticketResultSchema>;
export type PrizeTier = z.infer<typeof prizeTierSchema>;

export const LOSE: Outcome = { kind: 'lose' };
export const win = (prizeTierId: string): Outcome => ({ kind: 'win', prizeTierId });

export function sameOutcome(a: Outcome, b: Outcome): boolean {
  if (a.kind === 'lose' || b.kind === 'lose') return a.kind === b.kind;
  return a.prizeTierId === b.prizeTierId;
}

/** `lose` or `win:<tierId>`; the value of the `data-iw-outcome` attribute. */
export function outcomeKey(o: Outcome): string {
  return o.kind === 'lose' ? 'lose' : `win:${o.prizeTierId}`;
}

/** Tiers sorted best first, validated: unique ids, at least one tier. */
export function normaliseTiers(tiers: readonly PrizeTier[]): PrizeTier[] {
  const parsed = z.array(prizeTierSchema).parse(tiers);
  const ids = new Set(parsed.map((t) => t.id));
  if (ids.size !== parsed.length) throw new Error('Prize tier ids must be unique');
  if (parsed.length === 0) throw new Error('At least one prize tier is required');
  return parsed.slice().sort((a, b) => a.rank - b.rank || a.id.localeCompare(b.id));
}

/** Validates results against the tiers. A win for an unknown tier is an error, never a guess. */
export function validateResults(
  results: readonly TicketResult[],
  tiers: readonly PrizeTier[],
): TicketResult[] {
  const parsed = z.array(ticketResultSchema).parse(results);
  const ids = new Set(tiers.map((t) => t.id));
  const seen = new Set<string>();
  for (const r of parsed) {
    if (seen.has(r.ticketId)) throw new Error(`Duplicate ticket ${r.ticketId}`);
    seen.add(r.ticketId);
    if (r.outcome.kind === 'win' && !ids.has(r.outcome.prizeTierId)) {
      throw new Error(`Ticket ${r.ticketId} wins unknown prize tier ${r.outcome.prizeTierId}`);
    }
  }
  return parsed;
}

/* ---- Verity mapping -------------------------------------------------------------------- */

/** The shape Verity's InstantWins::present()/play() returns for one entry (v4.0.0). */
export const verityEntrySchema = z.object({
  entry: z.number(),
  ticket: z.number(),
  revealed: z.boolean(),
  won: z.nullable(z.boolean()),
  prize: z.nullable(z.object({ key: z.string(), name: z.string(), value_pence: z.number() })),
});
export type VerityEntry = z.infer<typeof verityEntrySchema>;

/**
 * Maps a played Verity entry to a TicketResult. Verity never returns an outcome for an unplayed
 * entry, so an unrevealed entry is refused here: a game can only be started from a real result.
 */
export function fromVerityEntry(raw: unknown): TicketResult {
  const e = verityEntrySchema.parse(raw);
  if (!e.revealed || e.won === null) throw new Error(`Verity entry ${e.entry} has not been played`);
  if (e.won !== (e.prize !== null)) throw new Error(`Verity entry ${e.entry} is inconsistent`);
  return {
    ticketId: String(e.entry),
    ticketNumber: e.ticket,
    outcome: e.prize ? win(e.prize.key) : LOSE,
  };
}

const gbp = (pence: number) =>
  `£${(pence / 100).toLocaleString('en-GB', { minimumFractionDigits: pence % 100 ? 2 : 0, maximumFractionDigits: 2 })}`;

/** Maps Verity instant prizes (verity_instant_prizes rows) to prize tiers; `sort` gives the rank order. */
export function tiersFromVerityPrizes(
  prizes: readonly {
    key: string;
    name: string;
    value_pence: number;
    sort: number;
    meta?: { image_url?: string } | null;
  }[],
): PrizeTier[] {
  return prizes
    .slice()
    .sort((a, b) => a.sort - b.sort || b.value_pence - a.value_pence)
    .map((p, i) => ({
      id: p.key,
      name: p.name,
      rank: i + 1,
      // A prize with no cash value (a free ticket, goods) is named, not priced: never "£0".
      ...(p.value_pence > 0 ? { valuePence: p.value_pence, valueLabel: gbp(p.value_pence) } : {}),
      ...(p.meta?.image_url ? { imageUrl: p.meta.image_url } : {}),
    }));
}

export { gbp as formatPence };
