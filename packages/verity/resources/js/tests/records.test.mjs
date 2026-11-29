// The browser verifier on the records the PHP suite writes (tests/Fixtures/records/, made by the package
// on real drand quicknet rounds): every honest record verifies, BLS included; the tampered one fails.
// The Python verifier reads the same files (verifiers/python/tests/test_records.py).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { allocateChoice, prizeValue, verifyRecord, verifyCarried, externalSeal, externalDrawSeed, EXTERNAL_NOTE } from '../verify-record.js';

const DIR = new URL('../../../tests/Fixtures/records/', import.meta.url);
const load = (name) => JSON.parse(readFileSync(new URL(name, DIR)));
const names = readdirSync(DIR).filter((n) => n.endsWith('.json'));
const all = names.map(load);

test('the fixtures are there', () => {
  assert.ok(names.length >= 9, names.join(', '));
  const specs = new Set(all.map((r) => r.verity.spec));
  assert.deepEqual([...specs].sort(), ['VERITY-1', 'VERITY-2', 'VERITY-3']);
});

for (const name of names) {
  test(`${name} verifies`, async () => {
    const v = load(name);
    const status = v.competition.status;
    if (status === 'carried') {
      const r = await verifyCarried(v);
      assert.equal(r.verdict, 'ok', JSON.stringify(r.checks));
      return;
    }
    if (status === 'void') return; // nothing drawn, nothing to verify (spec §5.4)
    const previous = all.filter((p) => (v.carried_in ?? []).some((c) => c.ref === p.competition.ref));
    const r = await verifyRecord(v, { previous });
    // An external draw (spec §16.2): everything Verity can check passes; the pick itself is the one open check.
    const want = v.verity.draw_method === 'external' ? 'external' : 'ok';
    assert.equal(r.verdict, want, JSON.stringify(r.checks.filter((c) => c.ok !== true)));
    if (want === 'external') assert.deepEqual(r.checks.filter((c) => c.ok !== true).map((c) => c.key), ['external']);
  });
}

test('the tampered record fails', async () => {
  const v = JSON.parse(readFileSync(new URL('tampered/planned-round-moved.json', DIR)));
  const r = await verifyRecord(v);
  assert.equal(r.verdict, 'bad');
});

test('a close timestamped after its drand round fails, and only on that check', async () => {
  // Threat model G-8: tests/Feature/RecordFixturesTest::test_a_close_timestamped_after_its_round_fails writes it.
  const v = JSON.parse(readFileSync(new URL('tampered/close-timestamped-after-round.json', DIR)));
  const bad = await verifyRecord(v);
  assert.equal(bad.verdict, 'bad');
  assert.deepEqual(bad.checks.filter((c) => c.ok === false).map((c) => c.key), ['witness']);
  // The same record with the timestamp five seconds before the round was published verifies.
  const tsa = v.close_witnesses.find((w) => w.kind === 'rfc3161');
  tsa.witnessed_at = new Date(Date.parse(tsa.witnessed_at) - 6000).toISOString().replace('.000Z', 'Z');
  const ok = await verifyRecord(v);
  assert.equal(ok.verdict, 'ok', JSON.stringify(ok.checks.filter((c) => c.ok !== true)));
  assert.ok(ok.checks.some((c) => c.key === 'witness' && c.ok === true));
});

test('an inflated growing prize, and chosen numbers with instant prizes, fail on that check only', async () => {
  // Written by tests/Feature/RecordFixturesTest::test_an_inflated_growing_prize_and_chosen_numbers_with_instant_prizes_fail.
  for (const [name, key] of [['growing-prize-inflated', 'prizes'], ['chosen-with-instant', 'allocation']]) {
    const r = await verifyRecord(JSON.parse(readFileSync(new URL(`tampered/${name}.json`, DIR))));
    assert.equal(r.verdict, 'bad', name);
    assert.deepEqual(r.checks.filter((c) => c.ok === false).map((c) => c.key), [key], name);
  }
});

test('prize choice and boosts: honest records pass, a changed ranking or a backdated boost fails on that check only', async () => {
  for (const [name, key] of [['v4-prize-choice', 'choice'], ['v4-instant-boost', 'boosts']]) {
    const r = await verifyRecord(JSON.parse(readFileSync(new URL(`${name}.json`, DIR))));
    assert.ok(r.checks.some((c) => c.key === key && c.ok === true), name);
  }
  for (const [name, key] of [['prize-choice-reranked', 'choice'], ['boost-backdated', 'boosts']]) {
    const r = await verifyRecord(JSON.parse(readFileSync(new URL(`tampered/${name}.json`, DIR))));
    assert.deepEqual(r.checks.filter((c) => c.ok === false).map((c) => c.key), [key], name);
  }
  assert.deepEqual(allocateChoice([1, 2, 1], [[2, 1], [2], [2, 3], []]), [2, 2, 3, 1]);
  assert.deepEqual(allocateChoice([1, 2, 1], [[3], [3, 1], [1, 2], [3]]), [3, 1, 2, 2]);
});

test('a growing prize is worth its formula at the close (spec §20)', async () => {
  assert.equal(prizeValue({ base_pence: 50000, per_entry_bp: 1000, cap_pence: 60000 }, 30, 200), 50600);
  assert.equal(prizeValue({ base_pence: 1000, per_entry_bp: 10000, cap_pence: 2000 }, 30, 200), 2000);
  assert.equal(prizeValue({ base_pence: 0, per_entry_bp: 3333, cap_pence: null }, 7, 99), 230); // floor(7 × 99 × 0.3333)
  assert.equal(prizeValue({ base_pence: 0, per_entry_bp: 10000, cap_pence: null }, 5_000_000, 10_000), 50_000_000_000);
  const r = await verifyRecord(JSON.parse(readFileSync(new URL('v4-growing-prize.json', DIR))));
  assert.ok(r.checks.some((c) => c.key === 'prizes' && c.ok === true));
});

test('changing any winner, entry or the beacon of a drawn record fails', async () => {
  for (const name of ['v1-drawn-instant.json', 'v2-drawn-labels.json', 'v3-drawn-redrawn.json']) {
    for (const tamper of [
      (v) => (v.winning_tickets[0] += 1),
      (v) => v.entries.pop(),
      (v) => (v.verity.beacon_randomness = '0'.repeat(64)),
      (v) => (v.verity.revealed_seed = '1'.repeat(64)),
    ]) {
      const v = load(name);
      tamper(v);
      assert.equal((await verifyRecord(v)).verdict, 'bad', name);
    }
  }
});

test('an external draw: the statement, and every edit to its seal, tool, ticket or link fails', async () => {
  const ok = await verifyRecord(load('v3-external-redrawn.json'));
  assert.equal(ok.checks.find((c) => c.key === 'external').note, EXTERNAL_NOTE);
  assert.ok(['external-tool', 'external-ticket', 'external-livestream', 'seed', 'audit', 'redraw-1'].every((k) => ok.checks.find((c) => c.key === k)?.ok === true));
  for (const tamper of [
    (v) => (v.verity.external.tool = { name: 'My dice', url: 'https://example.com/dice' }), // tool swapped after the pick
    (v) => (v.verity.external.seal = '0'.repeat(64)),
    (v) => (v.winning_tickets = [v.entries.find((e) => e.ticket !== v.winning_tickets[0]).ticket]),
    (v) => (v.verity.external.livestream_url = 'https://example.com/another-stream'),
    (v) => v.entries.splice(v.entries.findIndex((e) => e.ticket === v.winning_tickets[0]), 1),
    (v) => (v.verity.draw_method = 'verity'),
  ]) {
    const v = load('v3-external-redrawn.json');
    tamper(v);
    assert.equal((await verifyRecord(v)).verdict, 'bad', tamper.toString());
  }
});

test('close & draw now: the next round after the close, never a later one', async () => {
  assert.equal((await verifyRecord(load('v3-draw-now.json'))).verdict, 'ok');
  const v = load('v3-draw-now.json');
  // Closed 10 minutes before the round (the verifier takes the later of closed_at and the close event's time,
  // so the event goes too): the round is no longer the next one after the close.
  v.verity.closed_at = new Date(Date.parse(v.verity.closed_at) - 600_000).toISOString().replace('.000Z', 'Z');
  delete v.audit;
  const bad = await verifyRecord(v);
  assert.equal(bad.verdict, 'bad');
  assert.equal(bad.checks.find((c) => c.key === 'beacon').ok, false);
  const quiet = load('v3-draw-now.json');
  quiet.verity.draw_now = false; // hiding the live close: then it's not the planned round, and the close record disagrees
  assert.equal((await verifyRecord(quiet)).verdict, 'bad');
});

test('external-draw known answers (docs/verity/test-vectors-external.json)', async () => {
  const vec = JSON.parse(readFileSync(new URL('../../../docs/verity/test-vectors-external.json', import.meta.url)));
  for (const c of vec.seal) assert.equal(await externalSeal(c.ref, c.entries_hash, c.tool_name, c.tool_url), c.seal, c.ref);
  for (const c of vec.draw_seed) assert.equal(await externalDrawSeed(c.ref, c.entries_hash, c.ticket), c.draw_seed, c.ref);
});

// Spec §17: instant prizes added after launch.
test('v3-instant-added: the added prizes re-derive from drand, and tampering is caught', async () => {
  const doc = load('v3-instant-added.json');
  const r = await verifyRecord(doc);
  assert.equal(r.verdict, 'ok', JSON.stringify(r.checks.filter((c) => c.ok !== true)));
  assert.ok(r.checks.some((c) => c.key === 'addition-1' && c.ok === true));
  const tampers = [
    (d) => { d.instant_additions[0].table[0].ticket += 1; },
    (d) => { d.instant_additions[0].beacon_randomness = 'a'.repeat(64); },
    (d) => { d.instant_additions[0].excluded_numbers.pop(); },
    (d) => { d.instant_additions[0].window_numbers.push(99); },
    (d) => { d.instant_additions[0].prizes[0].value_pence = 99999; },
    (d) => { d.instant_additions = []; },
  ];
  for (const [i, t] of tampers.entries()) {
    const d = structuredClone(doc);
    t(d);
    assert.equal((await verifyRecord(d)).verdict, 'bad', `tamper ${i}`);
  }
});

// Spec §18: a hunt board, sealed before any ticket and revealed after the hunt.
test('v3-hunt: the map re-derives from the hunt seed, every pick matches it, and tampering is caught', async () => {
  const doc = load('v3-hunt.json');
  const r = await verifyRecord(doc);
  assert.equal(r.verdict, 'ok', JSON.stringify(r.checks.filter((c) => c.ok !== true)));
  assert.deepEqual(r.hunt, { revealed: true });
  for (const key of ['hunt-prizes', 'hunt-picks', 'hunt-committed', 'hunt-chain', 'hunt-seed', 'hunt-map']) assert.ok(r.checks.some((c) => c.key === key && c.ok === true), key);
  const tampers = [
    (d) => { d.hunt.picks[0].prize = (d.hunt.picks[0].prize % d.hunt.size) + 1; },
    (d) => { d.hunt.seed = 'a'.repeat(64); },
    (d) => { [d.hunt.map[0], d.hunt.map[1]] = [d.hunt.map[1], d.hunt.map[0]]; },
    (d) => { d.hunt.prizes[0].value_pence = 99999; },
    (d) => { d.hunt.picks.pop(); },
    (d) => { d.hunt = null; },
  ];
  for (const [i, t] of tampers.entries()) {
    const d = structuredClone(doc);
    t(d);
    assert.equal((await verifyRecord(d)).verdict, 'bad', `tamper ${i}`);
  }
  // Before the reveal the map is pending, not failed.
  const live = structuredClone(doc);
  live.hunt.seed = null;
  live.hunt.map = null;
  live.audit = live.audit.filter((e) => e.type !== 'hunt.revealed');
  const pending = await verifyRecord(live);
  assert.deepEqual(pending.hunt, { revealed: false });
  assert.ok(!pending.checks.some((c) => c.key.startsWith('hunt') && c.ok === false), JSON.stringify(pending.checks.filter((c) => c.key.startsWith('hunt'))));
});
