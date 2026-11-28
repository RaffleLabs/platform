// Runs redraw_r2 / redraw_round known-answer cases from any file in the test-vectors.json shape
// through the browser port (verity.js). Used to cross-check the clean-room Python verifier's own
// cases (tools/verity-verify-py/tests/fixtures/r2-independent.json):
//   node scripts/check-r2-cases.mjs <file.json>
import { readFileSync } from 'node:fs';
import { runRedrawR2, redrawRound, ownerTag } from '../verity.js';

const doc = JSON.parse(readFileSync(process.argv[2], 'utf8'));
let ok = 0,
  bad = 0,
  skipped = 0;
async function entriesOf(c) {
  if (c.entries) return c.entries;
  const g = c.entries_generator;
  const tags = await Promise.all(Array.from({ length: Math.min(g.owner_mod, g.count) }, (_, i) => ownerTag(`ORD-${i}`)));
  return Array.from({ length: g.count }, (_, i) => ({ ticket: g.ticket_start + i * g.ticket_step, owner: tags[i % g.owner_mod] }));
}
for (const c of doc.cases) {
  const e = c.expected;
  let match;
  if (c.kind === 'redraw_r2') {
    try {
      const r = await runRedrawR2({ ref: c.competition_ref, drawSeed: c.draw_seed, n: c.n, forfeitHash: c.forfeit_hash, entries: await entriesOf(c), won: c.won, beacon: c.beacon_randomness });
      match =
        !e.error &&
        r.eligibleCount === e.eligible_count &&
        r.eligibleHash === e.eligible_hash &&
        r.redrawSeed === e.redraw_seed &&
        r.index === e.index &&
        r.counter === e.counter &&
        r.ticket === e.ticket;
    } catch {
      match = !!e.error;
    }
  } else if (c.kind === 'redraw_round') {
    const since = c.seconds_since_latest ?? (c.ms_since_latest != null ? c.ms_since_latest / 1000 : 0);
    const r = redrawRound(c.scheduled_at, c.close_delay_seconds, c.commit_ahead_seconds, c.drand_latest_round ?? null, since);
    match = r.planned === e.beacon_planned_round && r.round === e.beacon_round && r.late === e.beacon_late;
  } else {
    skipped++;
    continue;
  }
  if (match) ok++;
  else {
    bad++;
    console.log(`MISMATCH ${c.id}`);
  }
}
console.log(`${ok} matched, ${bad} mismatched, ${skipped} other kinds skipped`);
process.exit(bad ? 1 : 0);
