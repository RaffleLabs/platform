# verity_ref: clean-room reference verifier for Verity draws

An independent implementation of the Verity draw engine, in Python, written only from the specification
(`docs/verity/SPEC.md`: VERITY-1, VERITY-2, VERITY-3 and redraw protocols R1/R2), the published test vectors
(`docs/verity/test-vectors.json`, `test-vectors-v3.json`), the NIST CAVP HMAC_DRBG vectors
(`tests/Fixtures/cavp-hmac-drbg-sha256.json`) and the JSON shape of the public verification record. None of
the PHP engine (`src/Engine/`), the browser port (`resources/js/`) or their tests and generators were read
while writing it. Paths below are from the package root; run the commands from `verifiers/python/`.

## What it needs

- Python 3.12 or later (written and tested on 3.14). Hashing is the standard library (`hashlib`, `hmac`).
- Optional, for the drand BLS12-381 signature check: `py_ecc` 8.0.0 (pure Python; has RFC 9380
  `hash_to_G1`). Without it every other check still runs and the BLS check is reported as SKIP.

```powershell
python -m venv $env:TEMP\verity-venv
& $env:TEMP\verity-venv\Scripts\python.exe -m pip install py_ecc==8.0.0
```

Wheel used here: `py_ecc-8.0.0-py3-none-any.whl`, 47,814 bytes,
SHA-256 `c0b2dfc4bde67a55122a392591a10e851a986d5128f680628c80b405f7663e13`.

## How to run (from `verifiers/python/`)

```powershell
# every known-answer case (75) and the NIST CAVP vectors (120)
python -m verity_ref vectors ..\..\docs\verity\test-vectors.json
python -m verity_ref vectors ..\..\docs\verity\test-vectors-v3.json
python -m verity_ref cavp ..\..\tests\Fixtures\cavp-hmac-drbg-sha256.json

# redraw protocol R2 (spec 5.6): this verifier's own known-answer cases, for diffing with PHP and JS
python -m verity_ref vectors tests\fixtures\r2-independent.json
python tests\make_r2_independent.py        # regenerates that file (inputs derived from SHA-256 of labels)

# download verification records (each carries its audit events) from a site with the package's routes on
python -m verity_ref fetch --api https://host.example [--prefix verity] --out .\records <ref> [<ref> ...]

# run the spec's section 7 procedure (VERITY-2) or its section 8 equivalent (VERITY-1)
python -m verity_ref verify .\records                 # a folder: every <ref>.json (its embedded audit events, or <ref>.audit.json)
python -m verity_ref verify .\records\<ref>.json      # one record
python -m verity_ref verify ..\..\tests\Fixtures\records   # the package's own fixture records
python -m verity_ref verify .\records --audit chain.json   # a full audit-chain export: re-hashes and links every event
python -m verity_ref verify .\records --no-bls --strict-beacon

# the tests
python -m unittest discover -s tests -t .
```

`verify` prints each check as PASS, FAIL, WARN, SKIP or SCHEDULED, and exits 1 if any record fails.
SCHEDULED is an R2 redraw that is scheduled and hasn't run yet: neither passed nor failed (spec 5.6.3).
It uses the algorithm named by the record's `verity.spec` (missing means VERITY-1).

### What `verify` checks

1. The spec version.
2. `SHA-256(ASCII(revealed_seed)) == commitment`; the record's drand parameters equal the spec's.
3. Instant prizes: the table re-derived from the seed, `max_tickets` and the prize list (in order)
   has the published hash and the published rows.
4. The entries hash of the published entries (whenever one is published, also for instant-only
   competitions), and `entries_count`. With an end draw: `beacon_randomness == SHA-256(signature)`,
   the BLS signature, `round_time(beacon_round) > closed_at`, the planned round unless `beacon_late`,
   then `draw_seed` and the winning tickets in order.
5. Audit events: each event of the competition re-hashes (spec Appendix A); the commitment, spec,
   table hash and prize list at publish, the entries hash and round at close, and the seed, draw seed,
   beacon and winners at the draw match the record; every `order.paid` owner tag is
   `owner_tag(order)`. With `--audit` and a complete export, the whole chain is re-hashed and linked
   from the genesis. `draw.completed`'s winners, followed by each R1 redraw's ticket, are the
   published winners.
6. Redraws (spec 5.6.3), each `redraws[]` entry in order (numbered 1, 2, ... as on the chain):
   - **R1** (no protocol): the winning ticket is the next position of the main draw's shuffle, as
     before. Downgrades fail: a `draw.redrawn` without `protocol: "R2"` at or after the record's
     `redraw_r2_since`, an R1 redraw after an R2 one, or one with an R2 forfeit or schedule on the
     chain. (An old export with no `redraw_r2_since` gets only the last two.)
   - **R2**: `draw.winner_forfeited` is on the chain at `forfeit_seq` with hash `forfeit_hash`;
     `draw.redraw_scheduled` is at `schedule_seq`, links the forfeit and repeats the record's schedule
     fields; the forfeited ticket is a current winner; W is rebuilt (main winners plus every earlier
     redraw's winner) and the eligible list R = E without W has the published `eligible_count` and
     `eligible_hash`. The round rule is re-run from the schedule event alone: its margins
     (`close_delay_seconds >= 60`, `commit_ahead_seconds >= 3`), `scheduled_at`, `drand_latest_round`
     and `ms_since_latest` must give exactly the published planned round, round and `beacon_late`.
     `round_time` is after the schedule event's `occurred_at`; each RFC 3161 witness (`ok`) is strictly
     before the round and has the spec's imprint. For a done redraw: `beacon_randomness ==
     SHA-256(signature)`, the BLS signature (py_ecc), `redraw_seed`, `winning_ticket == R[index]`
     (never a ticket that had won), and `draw.redrawn` links the schedule and matches the record.
   - A scheduled redraw must be the last one, and is reported SCHEDULED.
   - Redraw events on the chain that the record doesn't list fail (with M = 0 or the limit reached
     there is only a `draw.forfeited`, never a `draw.winner_forfeited`). Without audit events the chain
     checks and the round re-run are SKIP and the rest still runs.

Limits: a record carries its competition's audit events; a whole-chain verdict needs a full-chain
export (`--audit`). Without one, a partial chain is reported as WARN, not re-checked. A beacon that isn't drand
(the local demo source) can't be checked and is a WARN (`--strict-beacon` makes it a FAIL).

## Layout

- `verity_ref/drbg.py`: HMAC_DRBG (SP 800-90A Rev. 1 10.1.2).
- `verity_ref/sampler.py`: Simple Discard `below(n)`, sparse forward Fisher-Yates, the VERITY-1 sampler.
- `verity_ref/entries.py`: hex rules, commitment, owner tag, canonical entry list and its hash.
- `verity_ref/engine_v1.py`, `engine_v2.py`, `engine_v3.py`: main draw and instant-win table for each version.
- `verity_ref/drand.py`: round timing and the BLS check (py_ecc).
- `verity_ref/verify.py`: the verification procedure; `vectors.py`: the known-answer runner.
- `verity_ref/redraw.py`: redraw protocol R2 (eligible list and hash, stream, round rules, witness imprint).
- `tests/`: CAVP and every test vector, refusals, and the verification records the package's PHP suite writes
  on real drand rounds (`tests/Fixtures/records/` at the package root, shared with the browser verifier).
  `test_redraw_r2.py`: R2 units, a synthetic record with redraws, and tampering.
  `fixtures/r2-independent.json` (written by `make_r2_independent.py`): 40 R2 known-answer cases.

The `vectors` command also runs the `redraw_r2` and `redraw_round` kinds of spec 5.6.3 when a file
has them. Field names are read as the spec gives them (`ref`, `n`, `won`, `entries`) or in the file's
own convention (`competition_ref`, `redraw`, `entries_generator`); `scheduled_at` may be ISO or Unix
seconds, and `seconds_since_latest` (a number) or `ms_since_latest` (integer ms) is accepted.
