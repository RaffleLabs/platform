// The public verifier (verify-record.js, used by /verify/[slug]) fails closed (draw-engine review
// REV-7): a valid record passes, and every tampered or incomplete one fails (or, for a draw without
// drand, is "unverifiable"), never "Every check passed". The record is built here with the engine
// itself and a real, signed drand quicknet round (backend/tests/verity-vectors.json).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { sha256, runDraw, allocateInstantWins, instantTableHash, entriesHash, ownerTag, runRedrawR2, eligibleEntries, eligibleHash, redrawRound } from '../verity.js';
import { roundTime } from '../drand.js';
import { verifyRecord, auditHash, canonicalJson, roundAt } from '../verify-record.js';

const vectors = JSON.parse(readFileSync(new URL('../../../tests/Fixtures/verity-vectors.json', import.meta.url)));
const R1000 = vectors.drand.find((d) => d.round === 1000 && d.valid);
const iso = (t) => new Date(t * 1000).toISOString().replace('.000Z', 'Z');

async function chain(events) {
  let prev = '0'.repeat(64);
  const out = [];
  for (const [i, [type, payload, at]] of events.entries()) {
    const e = { seq: 10 + i, type, payload, occurred_at: at, prev_hash: prev };
    e.hash = await auditHash(e);
    prev = e.hash;
    out.push(e);
  }
  return out;
}

/** A complete, valid VERITY-2 record: 7 entries, 2 winners, 3 instant prizes, drand round 1000. */
async function record({ seed = '11'.repeat(32), spec = 'VERITY-2' } = {}) {
  const ref = 'VTY-TEST01';
  const closes = roundTime(1000) - 60;
  const entries = await Promise.all([3, 9, 14, 22, 31, 40, 47].map(async (t, i) => ({ ticket: t, owner: await ownerTag(`ORD-${i % 4}`) })));
  const prizes = [
    { prize: 'p1', name: 'Cash 5', quantity: 2 },
    { prize: 'p2', name: 'Cash 50', quantity: 1 },
  ];
  const table = await allocateInstantWins({ ref, serverSeed: seed, maxTickets: 50, prizes, spec });
  const tableHash = await instantTableHash(ref, table, spec, 50);
  const draw = await runDraw({ ref, serverSeed: seed, entries, beacon: R1000.randomness, winnerCount: 2, spec });
  const verity = {
    spec,
    commitment: await sha256(seed),
    instant_table_hash: tableHash,
    entries_hash: draw.entriesHash,
    entries_count: entries.length,
    closed_at: iso(closes + 1),
    closed_late_seconds: null,
    beacon_source: 'drand-quicknet',
    beacon_planned_round: 1000,
    beacon_round: 1000,
    beacon_late: false,
    drand_latest_round: null,
    beacon_randomness: R1000.randomness,
    beacon_signature: R1000.signature,
    draw_seed: draw.drawSeed,
    revealed_seed: seed,
    winner_count: 2,
  };
  const winning = draw.winners.map((w) => w.ticket);
  const audit = await chain([
    [
      'competition.published',
      { competition: ref, spec, commitment: verity.commitment, instant_table_hash: tableHash, beacon_planned_round: 1000, closes_at: iso(closes), max_tickets: 50 },
      iso(closes - 86400),
    ],
    [
      'competition.closed',
      { competition: ref, entries_count: entries.length, entries_hash: draw.entriesHash, beacon_source: 'drand-quicknet', beacon_round: 1000, beacon_planned_round: 1000, beacon_late: false },
      iso(closes + 1),
    ],
    ['draw.completed', { competition: ref, spec, beacon_round: 1000, draw_seed: draw.drawSeed, server_seed: seed, winning_tickets: winning }, iso(closes + 70)],
  ]);
  return {
    competition: { ref, status: 'drawn', max_tickets: 50, closes_at: iso(closes) },
    verity,
    entries,
    instant_prizes: prizes.map(({ prize, quantity }) => ({ prize, quantity })),
    instant_table: table.map(({ ticket, prize }) => ({ ticket, prize })),
    winning_tickets: winning,
    audit,
  };
}

const clone = (x) => JSON.parse(JSON.stringify(x));
const failed = (r) => r.checks.filter((c) => c.ok === false).map((c) => c.key);

test('a complete record passes every check', async () => {
  const r = await verifyRecord(await record());
  assert.deepEqual(
    r.checks.map((c) => [c.key, c.ok]),
    [
      ['commitment', true],
      ['instant', true],
      ['entries', true],
      ['beacon', true],
      ['seed', true],
      ['winners', true],
      ['audit', true],
    ],
  );
  assert.equal(r.verdict, 'ok');
});

test('a VERITY-1 record passes too, and roundAt / canonical JSON match the spec', async () => {
  assert.equal((await verifyRecord(await record({ spec: 'VERITY-1' }))).verdict, 'ok');
  assert.equal(roundAt(roundTime(1000)), 1000);
  assert.equal(roundAt(roundTime(1000) - 1), 1000);
  assert.equal(roundAt(roundTime(1000) + 1), 1001);
  assert.equal(canonicalJson({ b: [{ z: 1, a: 'x/y' }], a: true }), '{"a":true,"b":[{"a":"x/y","z":1}]}');
});

const attacks = {
  'local demo randomness instead of drand (HIGH: was a silent skip)': (v) => {
    v.verity.beacon_source = 'local-demo';
  },
  'beacon round left out': (v) => {
    v.verity.beacon_round = null;
  },
  'planned round left out (HIGH: was treated as fine)': (v) => {
    delete v.verity.beacon_planned_round;
  },
  'self-declared late with the planned round reused': (v) => {
    v.verity.beacon_late = true;
  },
  'a different round than the one fixed at launch': (v) => {
    v.verity.beacon_planned_round = 999;
  },
  'winner count set to 0 to switch the draw checks off': (v) => {
    v.verity.winner_count = 0;
  },
  'winner count left out on a draw with end prizes': (v) => {
    v.competition.end_prizes = [{ position: 1, name: 'First', value_pence: 0 }];
    v.verity.winner_count = null;
    v.winning_tickets = [];
  },
  'instant-win table left out': (v) => {
    v.instant_table = null;
  },
  'instant-win table hash left out': (v) => {
    v.verity.instant_table_hash = null;
  },
  'more instant prizes than tickets (would loop for ever)': (v) => {
    v.instant_prizes[0].quantity = 999;
  },
  'entries count not the length of the list': (v) => {
    v.verity.entries_count += 1;
  },
  'a ticket number written as "1e3"': (v) => {
    v.entries[0].ticket = '1e3';
  },
  'a malformed seed': (v) => {
    v.verity.revealed_seed = null;
  },
  'spec dropped to VERITY-1 (downgrade)': (v) => {
    v.verity.spec = null;
  },
  'an unknown spec': (v) => {
    v.verity.spec = 'VERITY-9';
  },
  'a winner swapped': (v) => {
    v.winning_tickets = [...v.winning_tickets].reverse();
  },
  'a round that was already public at close': (v) => {
    v.verity.closed_at = iso(roundTime(1000) + 5);
  },
  'audit events left out': (v) => {
    v.audit = null;
  },
  'an audit event altered': (v) => {
    v.audit[1].payload.entries_count = 99;
  },
};

for (const [name, tamper] of Object.entries(attacks)) {
  test(`fails closed: ${name}`, async () => {
    const v = clone(await record());
    tamper(v);
    const r = await verifyRecord(v);
    assert.notEqual(r.verdict, 'ok', JSON.stringify(r.checks));
  });
}

test('a whole new seed published after the fact (commitment, table, draw all consistent) is caught by the chain', async () => {
  const forged = await record({ seed: '22'.repeat(32) });
  forged.audit = (await record()).audit; // the chain still says what was committed at launch
  const r = await verifyRecord(forged);
  assert.equal(r.verdict, 'bad');
  assert.deepEqual(failed(r), ['audit']);
});

test('drand’s latest round at close: the committed round must come after it', async () => {
  const v = await record();
  v.verity.drand_latest_round = 1000;
  v.audit = (await record()).audit.map((e) => e); // the chain lacks it too: also a mismatch
  const r = await verifyRecord(v);
  assert.equal(r.verdict, 'bad');
  assert.ok(failed(r).includes('beacon'));
});

test('without drand the verdict is "unverifiable", never ok', async () => {
  const v = clone(await record());
  v.verity.beacon_source = 'local-demo';
  const r = await verifyRecord(v);
  assert.equal(r.verdict, 'unverifiable');
  assert.equal(r.checks.find((c) => c.key === 'beacon').ok, null);
});

test('entries hash helper agrees with the record', async () => {
  const v = await record();
  assert.equal(await entriesHash(v.competition.ref, v.entries, 'VERITY-2'), v.verity.entries_hash);
});

// ---------------------------------------------------------------------------
// Redraw protocol R2 (spec §5.6): winner 1 forfeits, the redraw commits to drand round 5,000,000 (real
// and signed), scheduled 60 s before it is published.
const R5M = vectors.drand.find((d) => d.round === 5000000 && d.valid);

async function withRedraw({ done = true, edit = () => {} } = {}) {
  const base = await record();
  const ref = base.competition.ref;
  const at = roundTime(5000000) - 60;
  const rule = redrawRound(at, 60, 9);
  const won = [...base.winning_tickets];
  const forfeited = won[0];
  const el = eligibleEntries(base.entries, won);
  const elHash = await eligibleHash(ref, 1, el);
  // Re-chain: the base events, then the forfeit, the schedule and (when done) the redraw.
  const events = base.audit.map((e) => [e.type, e.payload, e.occurred_at]);
  const forfeitPayload = { competition: ref, redraw: 1, forfeited_ticket: forfeited, position: 1, reason: 'Failed the ID check', by: 7, approved_by: 8 };
  events.push(['draw.winner_forfeited', forfeitPayload, iso(at)]);
  let audit = await chain(events);
  const forfeitEvt = audit.at(-1);
  const sched = {
    competition: ref,
    redraw: 1,
    protocol: 'R2',
    forfeit_seq: forfeitEvt.seq,
    forfeit_hash: forfeitEvt.hash,
    eligible_count: el.length,
    eligible_hash: elHash,
    scheduled_at: iso(at),
    beacon_source: 'drand-quicknet',
    beacon_planned_round: rule.planned,
    beacon_round: rule.round,
    beacon_late: rule.late,
    close_delay_seconds: 60,
    commit_ahead_seconds: 9,
  };
  const r = {
    redraw: 1,
    protocol: 'R2',
    status: done ? 'done' : 'scheduled',
    forfeited_ticket: forfeited,
    position: 1,
    forfeit_seq: forfeitEvt.seq,
    forfeit_hash: forfeitEvt.hash,
    eligible_count: el.length,
    eligible_hash: elHash,
    scheduled_at: iso(at),
    beacon_source: 'drand-quicknet',
    beacon_planned_round: rule.planned,
    beacon_round: rule.round,
    beacon_late: rule.late,
    round_time: iso(roundTime(rule.round)),
    witnesses: [],
  };
  const ctx = { base, ref, at, won, sched, r, events };
  edit(ctx, 'before');
  events.push(['draw.redraw_scheduled', ctx.sched, iso(at)]);
  let pick = null;
  if (done) {
    pick = await runRedrawR2({ ref, drawSeed: base.verity.draw_seed, n: 1, forfeitHash: forfeitEvt.hash, entries: base.entries, won, beacon: R5M.randomness });
    events.push([
      'draw.redrawn',
      {
        competition: ref,
        redraw: 1,
        protocol: 'R2',
        schedule_seq: forfeitEvt.seq + 1,
        beacon_source: 'drand-quicknet',
        beacon_round: rule.round,
        beacon_randomness: R5M.randomness,
        beacon_signature: R5M.signature,
        redraw_seed: pick.redrawSeed,
        eligible_count: pick.eligibleCount,
        index: pick.index,
        position: 1,
        forfeited_ticket: forfeited,
        winning_ticket: pick.ticket,
      },
      iso(roundTime(rule.round) + 30),
    ]);
    Object.assign(ctx.r, {
      beacon_randomness: R5M.randomness,
      beacon_signature: R5M.signature,
      redraw_seed: pick.redrawSeed,
      index: pick.index,
      winning_ticket: pick.ticket,
      drawn_at: iso(roundTime(rule.round) + 30),
    });
  }
  audit = await chain(events);
  ctx.r.schedule_seq = forfeitEvt.seq + 1;
  const v = { ...base, audit, redraws: [ctx.r], redraw_r2_since: iso(at - 86400), drand: { close_delay_seconds: 60, commit_ahead_seconds: 9 } };
  ctx.v = v;
  edit(ctx, 'after');
  return { v, pick };
}

test('R2: a drawn redraw re-derives from its own drand round', async () => {
  const { v, pick } = await withRedraw();
  const r = await verifyRecord(v);
  assert.deepEqual(failed(r), []);
  assert.equal(r.verdict, 'ok');
  const note = r.checks.find((c) => c.key === 'redraw-1');
  assert.equal(note.ok, true);
  assert.match(note.note, /protocol R2/);
  assert.ok(!v.winning_tickets.includes(pick.ticket), 'the replacement had not already won');
});

test('R2: a scheduled redraw is shown as scheduled, with its round and time, and nothing fails', async () => {
  const { v } = await withRedraw({ done: false });
  const r = await verifyRecord(v);
  assert.equal(r.verdict, 'ok');
  assert.deepEqual(
    r.scheduled.map((s) => [s.redraw, s.round]),
    [[1, 5000000]],
  );
  assert.match(r.checks.find((c) => c.key === 'redraw-1').note, /^Redraw 1 scheduled: drand round 5,000,000, available at about \d\d:\d\d\./);
});

test('R2: every tampered redraw fails', async () => {
  const cases = {
    'the eligible hash': (x, when) => {
      if (when === 'after') x.r.eligible_hash = 'ab'.repeat(32);
    },
    'a round that is not the rule’s (an admin picking a round)': (x, when) => {
      if (when === 'before') {
        x.sched.beacon_round = 5000001;
        x.r.beacon_round = 5000001;
      }
    },
    'a round already public at the schedule': (x, when) => {
      if (when === 'before') {
        x.sched.scheduled_at = iso(roundTime(5000000) + 5);
        x.r.scheduled_at = x.sched.scheduled_at;
      }
    },
    'margins below the published minimum': (x, when) => {
      if (when === 'before') x.sched.close_delay_seconds = 3;
    },
    'a winning ticket that is not at the index': (x, when) => {
      if (when === 'after') x.r.winning_ticket = x.base.entries.find((e) => !x.won.includes(e.ticket) && e.ticket !== x.r.winning_ticket).ticket;
    },
    'a forfeit hash that is not the chain’s': (x, when) => {
      if (when === 'after') x.r.forfeit_hash = 'cd'.repeat(32);
    },
    'a forfeited ticket that never won': (x, when) => {
      if (when === 'after') x.r.forfeited_ticket = x.base.entries.find((e) => !x.won.includes(e.ticket)).ticket;
    },
    'an earlier winner left in the eligible list': (x, when) => {
      if (when === 'after') x.v.winning_tickets = [x.v.winning_tickets[0]];
    },
    'a timestamp of the schedule after the round': (x, when) => {
      if (when === 'after') x.r.witnesses = [{ kind: 'rfc3161', ok: true, imprint: 'ee'.repeat(32), witnessed_at: iso(roundTime(5000000) + 1), token: 'x' }];
    },
    'a redraw left out of the record': (x, when) => {
      if (when === 'after') x.v.redraws = [];
    },
  };
  for (const [what, edit] of Object.entries(cases)) {
    const { v } = await withRedraw({ edit });
    const r = await verifyRecord(v);
    assert.equal(r.verdict, 'bad', what);
  }
});

test('R2: a forfeited ticket already forfeited by an earlier redraw fails (spec §5.6.3 step 1)', async () => {
  // An R1 redraw listed first that forfeited some ticket; the R2 one after it forfeits winner 1.
  const r1 = (x, forfeited) => ({ redraw: 0, protocol: 'R1', status: 'done', forfeited_ticket: forfeited, position: 2, winning_ticket: x.v.winning_tickets[1] });
  const ok = await withRedraw({
    edit: (x, when) => {
      if (when === 'after') x.v.redraws = [r1(x, x.v.winning_tickets[1]), x.r];
    },
  });
  assert.deepEqual(failed(await verifyRecord(ok.v)), [], 'a different ticket forfeited earlier');
  const twice = await withRedraw({
    edit: (x, when) => {
      if (when === 'after') x.v.redraws = [r1(x, x.r.forfeited_ticket), x.r];
    },
  });
  const r = await verifyRecord(twice.v);
  assert.equal(r.verdict, 'bad');
  assert.match(r.checks.find((c) => c.key === 'redraw-1').note, /already been forfeited/);
});

test('R1 after R2 came in is a downgrade and fails; before it, R1 still verifies', async () => {
  const base = await record();
  const ref = base.competition.ref;
  // An R1 redraw: position 3 of the same draw (the winner count grows), as published before R2.
  const draw3 = await runDraw({ ref, serverSeed: base.verity.revealed_seed, entries: base.entries, beacon: base.verity.beacon_randomness, winnerCount: 3, spec: 'VERITY-2' });
  const third = draw3.winners[2].ticket;
  const events = base.audit.map((e) => [e.type, e.payload, e.occurred_at]);
  const at = base.audit.at(-1).occurred_at;
  events.push(['draw.redrawn', { competition: ref, forfeited_ticket: base.winning_tickets[0], reason: 'No reply', by: 1, approved_by: 2, position: 3, winning_ticket: third }, at]);
  const v = {
    ...base,
    audit: await chain(events),
    winning_tickets: draw3.winners.map((w) => w.ticket),
    redraws: [{ redraw: 1, protocol: 'R1', status: 'done', forfeited_ticket: base.winning_tickets[0], position: 3, winning_ticket: third }],
  };
  v.verity = { ...base.verity, winner_count: 3, draw_seed: draw3.drawSeed };
  v.audit = await chain(events.map(([t, p, o]) => [t, t === 'draw.completed' ? { ...p, winning_tickets: base.winning_tickets } : p, o]));
  assert.equal((await verifyRecord(v)).verdict, 'ok', 'R1 before the cut-over');
  assert.equal((await verifyRecord({ ...v, redraw_r2_since: at })).verdict, 'bad', 'R1 at or after the cut-over');
});
