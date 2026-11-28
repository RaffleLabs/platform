// Property-based tests of the browser engine (src/lib/verity.js): the sampler, the shuffle and the
// draw and instant table built on them, for VERITY-1 and VERITY-2. fast-check isn't in the shared
// node_modules (and nothing is installed into it), so this is a small seeded harness: each property
// runs over cases from a fixed-seed generator, so a run is the same every time and a failure names
// its case number and inputs. No shrinking: the inputs are small enough to read as they are.
// The PHP side has the same properties (backend/tests/Unit/Property), and the two engines are
// compared case by case by scripts/fuzz-parity.mjs.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { HmacDrbg, sampleBelow, firstK, sample, runDraw, allocateInstantWins } from '../verity.js';

const MAX_N = 2 ** 48;

/** xoshiro128** seeded through splitmix32: a small, fixed, fast PRNG for generating cases. */
function rng(seed) {
  let s = seed >>> 0;
  const split = () => {
    s = (s + 0x9e3779b9) >>> 0;
    let z = s;
    z = Math.imul(z ^ (z >>> 16), 0x85ebca6b) >>> 0;
    z = Math.imul(z ^ (z >>> 13), 0xc2b2ae35) >>> 0;
    return (z ^ (z >>> 16)) >>> 0;
  };
  const st = [split(), split(), split(), split()];
  const next = () => {
    const r = Math.imul(((Math.imul(st[1], 5) << 7) | (Math.imul(st[1], 5) >>> 25)), 9) >>> 0;
    const t = (st[1] << 9) >>> 0;
    st[2] ^= st[0]; st[3] ^= st[1]; st[1] ^= st[2]; st[0] ^= st[3]; st[2] ^= t;
    st[3] = ((st[3] << 11) | (st[3] >>> 21)) >>> 0;
    return r;
  };
  const g = {
    /** Uniform-enough integer in [lo, hi] (up to 2^53; generating cases, not drawing). */
    int: (lo, hi) => lo + Math.floor(((next() >>> 5) * 2 ** 26 + (next() >>> 6)) / 2 ** 53 * (hi - lo + 1)),
    bytes: (n) => Uint8Array.from({ length: n }, () => next() & 255),
    hex: (n) => [...g.bytes(n)].map((b) => b.toString(16).padStart(2, '0')).join(''),
    pick: (xs) => xs[g.int(0, xs.length - 1)],
    shuffle: (xs) => { const a = [...xs]; for (let i = a.length - 1; i > 0; i--) { const j = g.int(0, i); [a[i], a[j]] = [a[j], a[i]]; } return a; },
  };
  return g;
}

/** Runs prop(g, i) for `runs` cases; a failure says which case and seed. */
async function forAll(name, runs, prop, seed = 20261106) {
  const g = rng(seed);
  for (let i = 0; i < runs; i++) {
    try {
      await prop(g, i);
    } catch (e) {
      e.message = `${name}: case ${i} (seed ${seed}): ${e.message}`;
      throw e;
    }
  }
}

/** A range for below(n): powers of two and their neighbours up to 2^48 on purpose, 1 to 3, or anything. */
const range = (g) => {
  const k = g.int(1, 48);
  switch (g.int(0, 5)) {
    case 0: return 2 ** k;
    case 1: return 2 ** k - 1;
    case 2: return Math.min(MAX_N, 2 ** k + 1);
    case 3: return g.int(1, 2 ** k);
    case 4: return g.int(1, 3);
    default: return g.int(1, MAX_N);
  }
};
const drbgFrom = (g) => {
  const e = g.bytes(32), n = g.bytes(g.int(0, 48)), p = g.bytes(g.int(0, 24));
  return async () => HmacDrbg.create(e, n, p); // the same stream, as often as needed
};
const hexOf = (b) => Buffer.from(b).toString('hex');
const bitLength = (x) => x.toString(2).replace(/^0$/, '').length;

test('below(n) is in [0, n), and is the first Generate block whose leftmost m bits are below n', async () => {
  await forAll('below', 400, async (g) => {
    const n = range(g);
    const make = drbgFrom(g);
    const d = await make();
    const s = await sampleBelow(d, n);
    assert.ok(Number.isInteger(s.value) && s.value >= 0 && s.value < n, `value ${s.value} for n=${n}`);
    assert.ok(Number.isInteger(s.discarded) && s.discarded >= 0);
    // Replay with a fresh stream: discarded blocks were all >= n, the kept one is the value, and nothing more was read.
    const r = await make();
    if (n === 1) {
      assert.equal(s.discarded, 0);
    } else {
      const m = bitLength(n - 1), b = Math.ceil(m / 8);
      for (let a = 0; a <= s.discarded; a++) {
        const c = Math.floor(parseInt(hexOf(await r.generate(b)), 16) / 2 ** (8 * b - m));
        if (a < s.discarded) assert.ok(c >= n, `attempt ${a} (${c}) was below n=${n} but discarded`);
        else assert.equal(c, s.value);
      }
    }
    assert.equal(hexOf(await d.generate(32)), hexOf(await r.generate(32)), `n=${n}: the stream was read further than below() needs`);
  });
});

test('below(1) consumes no randomness, and an empty or too-large range is refused', async () => {
  await forAll('below(1)', 50, async (g) => {
    const make = drbgFrom(g);
    const d = await make();
    for (let i = g.int(1, 5); i > 0; i--) assert.deepEqual(await sampleBelow(d, 1), { value: 0, discarded: 0 });
    assert.equal(hexOf(await d.generate(48)), hexOf(await (await make()).generate(48)));
  });
  const d = await HmacDrbg.create(new Uint8Array(32), new Uint8Array(0));
  for (const n of [0, -1, MAX_N + 1, 1.5, NaN]) await assert.rejects(sampleBelow(d, n));
  assert.ok((await sampleBelow(d, MAX_N)).value < MAX_N);
});

test('firstK gives k distinct values in range, is a prefix of a longer run, and a full run is a permutation', async () => {
  await forAll('firstK', 100, async (g) => {
    const n = g.int(1, 5) === 1 ? g.int(1, 2_000_000) : g.int(1, 200);
    const k = g.int(0, Math.min(n, 30));
    const more = g.int(k, Math.min(n, k + 20));
    const make = drbgFrom(g);
    const a = (await firstK(await make(), n, k)).map((s) => s.value);
    const b = (await firstK(await make(), n, more)).map((s) => s.value);
    assert.equal(a.length, k);
    assert.equal(new Set(a).size, k, 'values repeat');
    assert.ok(a.every((v) => Number.isInteger(v) && v >= 0 && v < n));
    assert.deepEqual(b.slice(0, k), a, 'a longer run changed earlier positions');
    if (n <= 80) {
      const full = (await firstK(await make(), n, n)).map((s) => s.value);
      assert.deepEqual([...full].sort((x, y) => x - y), Array.from({ length: n }, (_, i) => i));
      assert.deepEqual(full.slice(0, more), b);
    }
  });
  const d = await HmacDrbg.create(new Uint8Array(32), new Uint8Array(0));
  assert.deepEqual(await firstK(d, 5, 0), []);
  await assert.rejects(firstK(d, 3, 4));
  await assert.rejects(firstK(d, 3, -1));
});

test('VERITY-1 sample: in [0, n), and the value is the first HMAC under the rejection limit, mod n', async () => {
  await forAll('sample', 300, async (g) => {
    const n = range(g);
    const key = g.hex(32);
    const s = await sample(key, `pick|${g.int(1, 9)}`, n);
    assert.ok(s.value >= 0 && s.value < n && Number.isInteger(s.counter) && s.counter >= 0);
    const x = parseInt(s.hmac.slice(0, 12), 16);
    assert.ok(x < Math.floor(MAX_N / n) * n);
    assert.equal(x % n, s.value);
  });
});

const entriesFrom = (g, n) => {
  const max = g.pick([n, n + g.int(0, n), 999_999]);
  const used = new Set();
  while (used.size < n) used.add(g.int(1, max));
  return [...used].map((t) => ({ ticket: t, owner: g.hex(6) }));
};

for (const spec of ['VERITY-1', 'VERITY-2']) {
  test(`${spec} draw: distinct winners from the entries, whatever their order, and a redraw never moves earlier positions`, async () => {
    await forAll(`${spec} draw`, 60, async (g) => {
      const n = g.int(1, 5) === 1 ? g.int(200, 3000) : g.int(1, 40);
      const entries = entriesFrom(g, n);
      const w = g.int(1, Math.min(n, 8));
      const args = { ref: `PROP-${g.int(1, 999)}`, serverSeed: g.hex(32), beacon: g.hex(32), spec };
      const r = await runDraw({ ...args, entries, winnerCount: w });
      const sorted = [...entries].sort((a, b) => a.ticket - b.ticket);
      assert.equal(r.spec, spec);
      assert.equal(r.winners.length, w);
      assert.equal(new Set(r.winners.map((x) => x.ticket)).size, w, 'a ticket won twice');
      r.winners.forEach((x, i) => {
        assert.equal(x.position, i + 1);
        const e = entries.find((y) => y.ticket === x.ticket);
        assert.ok(e && e.owner === x.owner, 'a winner is not one of the entries');
        if (spec === 'VERITY-2') assert.equal(sorted[x.index].ticket, x.ticket); // index into the sorted list
      });
      const shuffled = await runDraw({ ...args, entries: g.shuffle(entries), winnerCount: w });
      assert.deepEqual(shuffled, r, 'the input order changed the result');
      if (w < n) {
        const redraw = await runDraw({ ...args, entries, winnerCount: w + 1 });
        assert.deepEqual(redraw.winners.slice(0, w), r.winners);
        assert.equal(redraw.drawSeed, r.drawSeed);
        assert.ok(!r.winners.some((x) => x.ticket === redraw.winners[w].ticket));
      }
    });
  });

  test(`${spec} instant table: exactly T distinct tickets in 1..max, sorted, prizes in slot order, earlier slots fixed`, async () => {
    await forAll(`${spec} table`, 60, async (g) => {
      const max = g.pick([1, 2, g.int(1, 50), g.int(50, 5000), g.int(5000, 200000)]);
      const total = g.int(1, 4) === 1 ? Math.min(max, 60) : g.int(0, Math.min(max, 40));
      const prizes = [];
      for (let left = total, k = 1; left > 0; k++) { const q = g.int(1, left); prizes.push({ prize: `p${k}`, quantity: q }); left -= q; }
      const args = { ref: `PROP-${g.int(1, 999)}`, serverSeed: g.hex(32), maxTickets: max, spec };
      const table = await allocateInstantWins({ ...args, prizes });
      assert.equal(table.length, total);
      assert.equal(new Set(table.map((r) => r.ticket)).size, total, 'a ticket has two prizes');
      assert.ok(table.every((r) => Number.isInteger(r.ticket) && r.ticket >= 1 && r.ticket <= max));
      assert.deepEqual(table.map((r) => r.ticket), [...table.map((r) => r.ticket)].sort((a, b) => a - b));
      const bySlot = [...table].sort((a, b) => a.slot - b.slot);
      assert.deepEqual(bySlot.map((r) => r.slot), Array.from({ length: total }, (_, i) => i + 1));
      assert.deepEqual(bySlot.map((r) => r.prize), prizes.flatMap((p) => Array(p.quantity).fill(p.prize)));
      if (total < max) {
        // One more prize at the end of the list: every earlier slot keeps its ticket.
        const bigger = await allocateInstantWins({ ...args, prizes: [...prizes, { prize: 'extra', quantity: 1 }] });
        const keep = (t) => [...t].sort((a, b) => a.slot - b.slot).slice(0, total).map((r) => [r.slot, r.ticket, r.prize]);
        assert.deepEqual(keep(bigger), keep(table));
      }
      if (spec === 'VERITY-2' && total === max) assert.deepEqual(table.map((r) => r.ticket), Array.from({ length: max }, (_, i) => i + 1));
    });
  });
}
