# How draws work with Verity

The Verity draw engine, explained. Part 1 is for everyone, including solicitors, journalists and entrants; an operator may publish it on its own site (it is written as the operator speaking, "we"). Part 2 is for auditors and test labs.

# Part 1. In plain English

## The short version

Every draw is decided by a computer process that nobody can steer, including us. Before we sell a single entry, we lock in a secret number. When entries close, we lock in the full list of entries. The winner is then worked out from those two things and a random number published by an independent public service a minute or so after entries close. Nobody knows that number in advance, including us. Afterwards we publish everything, so anyone can repeat the draw on their own computer and check they get the same winner.

## What "a draw" means here

There are two kinds of prize.

- **Drawn prizes**: recurring cash draws, and competitions with a first, second or third prize. Everyone's entries go into one list, and the winners are picked from it after entries close.
- **Instant wins**: some competitions have prizes that are already set aside on particular entry numbers when the competition opens. When you buy, your entry numbers are given to you at random. If one of them is a winning number, you've won. Revealing it only shows a result that was already decided.

## How a drawn prize is decided

**1. Before any entries are sold, we seal a secret number.**
The computer creates a long random number, the "seed", and keeps it secret. We publish its fingerprint. A fingerprint is a short code worked out from the number in a way that can't be reversed and can't be matched by any other number. Once the fingerprint is public, we can't swap the seed for a different one without everyone being able to tell.

**2. We also fix, in advance, which public random number will be used.**
The public random number comes from drand, a service run by a group of independent universities and companies (the League of Entropy). It publishes a new random number every three seconds, each with a digital signature that proves it's genuine. When a competition opens, we record which of those future numbers its draw will use: the first one published a minute after entries close. We can't pick a different one later.

**3. When entries close, the entry list is frozen.**
At the closing time, the full list of entries is fingerprinted and published. That includes paid entries and free entries, all in the same list. From that moment the system refuses any change to the list. Entries arriving afterwards aren't added.

**4. The draw.**
About a minute later, drand publishes the number we fixed in step 2. Nobody knew it before then: it didn't exist yet. The computer checks its signature, then combines three things: our secret seed, the frozen list, and the drand number. A published, standard method turns that combination into a winner. Every entry has exactly the same chance.

**5. Everything is published.**
After the draw we publish the secret seed, the list of entries (by ticket number, with a code instead of a name), the drand number and its signature, and the winners. Anyone can check:
- that the seed matches the fingerprint we published before sales;
- that the entry list matches the fingerprint taken at the close;
- that the drand number is genuine and was published after entries closed;
- that the published method gives the same winners.

The verify page does all of this in your own web browser, with its own copy of the method. It doesn't ask our server for the answer.

## Why nobody, including us, can choose or predict a drawn winner

- We know the seed, but the winner also depends on the drand number, which doesn't exist until after entries close. So we can't know the winner while entries can still change.
- Once drand publishes, the entry list and the seed are already fixed and public, so we can't change either to get a different winner.
- We can't choose which drand number to use: it was fixed when the competition opened.
- If anything delays the close (for example a server outage), the system takes a later drand number that is still in the future and marks the draw as "closed late" in public, with how late it was.
- Changing the seed, the list or the drand number would break a fingerprint or a signature that's already public.

## If a draw doesn't get enough entries

A competition can have a minimum number of entries. If it closes with fewer, nothing is drawn: every entry moves, unchanged, into the next round of the same competition, which closes a few days later. Nobody loses an entry, and the prize stays the same.

A competition without a minimum that closes with no entries at all is void: nothing is drawn, and that is recorded publicly.

## How instant wins are kept fair

- The winning entry numbers are worked out from the sealed seed when the competition opens, so they're fixed before anyone buys. We can't move a prize after that.
- Your entry numbers are picked at random by the computer from the numbers not yet sold. You can't choose them, and neither can we.
- So your chance of winning is the same whoever you are and whenever you buy: it depends only on how many prizes and how many entries are left.
- After the competition ends, we publish the seed, so anyone can check that the winning numbers were the ones fixed at the start.

## Free entries

Where a free entry route is offered (for example by post), a free entry goes into exactly the same list as a paid one, gets an entry number in exactly the same way, and has exactly the same chance. The draw can't tell the difference: it doesn't know which entries were paid for.

## How you can check a draw

1. Open the verify page and choose a finished draw.
2. The page fetches the published record and re-runs the draw in your browser.
3. Each check shows a tick: seed against fingerprint, entry list against fingerprint, drand signature, round published after the close, and winners.
4. If you entered, look for your ticket number in the entry list.

Our tests of the method (millions of simulated draws, and the standard US government randomness test battery) are in the randomness evidence (`docs/verity/evidence/`).

## What this doesn't promise

We'd rather be clear about the limits.

- **Instant wins are decided in advance.** The winning numbers are fixed when a competition opens, and our server could work them out. What stops anyone using that is the random allocation of entry numbers. Nobody outside can check, purchase by purchase, that the numbers were handed out at random. That is checked statistically, and the test lab reviews the code.
- **The checks cover the draw, not everything around it.** They prove the winner was picked fairly from the published list. They don't, on their own, prove the list contains everyone who paid, so check your own entry number is in it. They don't prove a winner will pass any eligibility or ID checks. And they don't cover delivery of prizes.
- **We rely on drand being honest.** drand is run by many independent organisations, and enough of them would have to work together to cheat. Even then, they wouldn't know our secret seed.
- **The checks need the published record.** It stays public, and every day a fingerprint of the whole record is sent to people who keep it away from our systems, so the record can't be rewritten without it showing.
- **Winning is down to chance.** Nothing here changes the odds. Please play within your limits.

# Part 2. Technical description

## 1. Scope and versions

Verity is a commit–reveal draw engine with a public randomness beacon, packaged for Laravel 11/12/13 as `rafflelabs/verity`. The host application keeps users, payments, checkout, UI, emails, admin, and prize claims; the engine owns competitions, entries, the draw, redraws, instant-win tables, the drand beacon, the audit chain, the database guards and the verification payload. The normative specification is `docs/verity/SPEC.md`, which defines every version byte for byte:

| Version | Used by | Stream | Selection | Instant table |
|---|---|---|---|---|
| **VERITY-1** (frozen) | Competitions created before VERITY-2 | HMAC-SHA256 counter construction keyed on the hex seed | Rejection sampling on 48-bit values, without replacement | Per-slot rejection sampling with collision skip |
| **VERITY-2** (frozen) | Competitions created after VERITY-1 and before VERITY-3 | HMAC_DRBG, SHA-256, NIST SP 800-90A Rev. 1 §10.1.2 (no reseed, no prediction resistance) | Simple Discard Method (SP 800-90A Appendix A.5.1), forward Fisher–Yates (Durstenfeld) prefix | Fisher–Yates prefix over all ticket numbers, on a separate personalised stream |
| **VERITY-3** (current) | Every new competition | As VERITY-2, under the label `VERITY-3` | As VERITY-2 | As VERITY-2 |

VERITY-3's entry list also records each entry's origin and, for an entry carried over from a competition that missed its minimum, where it was carried from (spec §13). Each competition records its version (`verity_competitions.spec`, write-once) and is verified with that version forever. VERITY-1's and VERITY-2's code is frozen and their known-answer vectors run on every test run. Changing any output for existing inputs requires a new version.

## 2. Constructions (VERITY-2; VERITY-3 identical under its own label)

- **Seed**: `server_seed` = 32 bytes from the OS CSPRNG, stored encrypted (`VERITY_SEED_KEY`). `commitment = SHA-256(ASCII(hex(server_seed)))`, published before any sale.
- **Entries**: the canonical list of `"{ticket}|{owner}"` lines sorted by ticket, where `owner` is a 12-hex tag derived from the entry-group reference. `entries_hash = SHA-256("VERITY-2|entries|" ‖ ref ‖ "\n" ‖ lines)`. (VERITY-3 lines are `ticket|owner|origin|from`: spec §13.1.)
- **Beacon**: drand quicknet (chain `52db9ba7…e971`, period 3 s, scheme `bls-unchained-g1-rfc9380`). `randomness = SHA-256(σ)`, where σ is a BLS signature on `SHA-256(uint64_be(round))` verified against the published group key. Both the server (`src/Engine/Drand.php`) and the browser (`resources/js/drand.js`) implement the pairing check independently.
- **Draw stream**: `HMAC_DRBG.Instantiate(entropy = seed, nonce = beacon_randomness ‖ entries_hash, personalisation = "VERITY-2|main|" ‖ ref)`.
- **Index selection**: `below(n)` takes the leftmost `m = bitlen(n−1)` bits of one `Generate(ceil(m/8))` request and discards values ≥ n. Each attempt is accepted with probability > ½. There is no modulo reduction, so there is no modulo bias.
- **Winners**: positions 1…k of a forward Fisher–Yates shuffle of the indices 0…N−1 (`j = i + below(N−i)`). Every ordered k-tuple of distinct entries has probability (N−k)!/N!. Each entry is first with probability 1/N.
- **Redraw** (protocol R2, spec §5.6): when the host forfeits a winner with `Verity::redraw` (for example a failed eligibility check, or no claim in time, with the host's approval recorded as `approved_by`), the same transaction:
  - freezes the eligible list (everyone who hasn't already won) and hashes it;
  - commits to a drand round about a minute in the future, with the same margins as a close.

  It's on the audit chain, timestamped by an outside authority (when `VERITY_TSA_URL` is set) and emailed to the anchor recipients, and in the public verification record at once (a verify page can show "Redraw 1 scheduled: drand round X, available at about HH:MM"). Once that round is out, the replacement is drawn from a fresh HMAC_DRBG stream seeded with the draw seed, the redraw number, the forfeit record, the eligible list and the new round.

  So nobody, the operator included, can know who a redraw will pick when the forfeit is approved, and getting a winner rejected can't hand the prize to a known person. Choosing when to approve only moves the round later, to a round that's still unknown. Redraws made before this (protocol R1, the next position of the same shuffle) keep verifying exactly as before. If no redraw is possible (nobody left, or `VERITY_MAX_REDRAWS` reached), or the host forfeits the prize without a redraw (`Verity::forfeit`), the engine records `draw.forfeited` and the prize is unawarded; what happens to it is the host's decision.
- **Instant table**: an independent stream (`nonce = SHA-256("VERITY-2|instant-nonce|" ‖ ref)`, personalisation `"VERITY-2|instant|" ‖ ref`). Slots (prizes expanded in published order) take ticket numbers from a Fisher–Yates prefix over 1…max_tickets. `instant_table_hash = SHA-256("VERITY-2|instant-table|" ‖ ref ‖ "|" ‖ max_tickets ‖ "\n" ‖ lines)` (it covers the ticket count too: spec §6.3). It is withheld until the draw, because it isn't salted and a small table could be brute-forced from it. A ticket's outcome is revealed when the host calls the engine's play API.
- **Ticket allocation at purchase** (outside the pure engine, in `src/Services/EntryAllocator.php`; spec §9): by default (`random`) uniform over unsold numbers using PHP's `Random\Randomizer` on the OS CSPRNG. The host may choose `sequential` numbering at publish, for any spec; it makes no difference to an end draw, but it removes the protection random allocation gives instant wins, so it is for competitions without them. The mode is written once (`verity_comp_spec_fixed`). The engine also enforces an optional per-person cap (`max_per_person`) and, under VERITY-1/2, one entry per ticket label; an entry group can be withdrawn (the host refunded it) only while the competition is open and only if none of its entries has been played (`order.withdrawn`).
- **Carry-over** (VERITY-3, spec §13.3): a competition that closes below its minimum is frozen and hashed but not drawn (`competition.carried`), and its entries are entered into its next round `{ref}-C{n+1}`, published with the same terms and closing `carry_days` (default 7) later (`entries.carried`).
- **No entries** (spec §5.4): a competition without a minimum that ends with no entries is made void by the scheduler (`competition.void`); nothing is drawn and the seed is never revealed.
- **Audit chain**: `hash = SHA-256(prev ‖ "|" ‖ seq ‖ "|" ‖ type ‖ "|" ‖ canonical_json(payload) ‖ "|" ‖ occurred_at)`. It is append-only (database triggers), re-hashed hourly (`verity:verify-chain`), and anchored outside the database (`verity:anchor`: daily by email, hourly to a local log).

## 3. Commitments and timeline

```
 time ──────────────────────────────────────────────────────────────────────────►

 PUBLISH            SALES                 CLOSE (closes_at)        ROUND r        DRAW            REVEAL
 seed ← CSPRNG      tickets ← CSPRNG      entries frozen           published      verify σ(r)     seed, entries,
 commitment ────►   order.paid on chain   entries_hash ────►       by drand       winners ←       beacon, winners
 r = round_at(      (ticket numbers)      round r committed        (~60 s after   engine          on chain and
     closes_at+60)                        (or later, flagged late) closes_at)                     verification record
 table fixed

 commitment, r and the table hash are recorded on the chain at PUBLISH. entries_hash at CLOSE.
 Invariant: round_time(r) > closed_at, so no input is known to anyone while entries can change.
```

| Commitment | Made at | Recorded | Fixed by |
|---|---|---|---|
| Seed (`commitment`) | Creation | `competition.published` | `verity_comp_committed` trigger; SHA-256 preimage resistance |
| Planned round | Publish (re-planned only by audited extension) | `competition.published` / `competition.extended` | Follows `closes_at`, which `verity_comp_closes_fixed` fixes once anything sells (except to a chained extension); the chain |
| Instant table | Publish | Table hash on the chain (withheld from view until drawn) | `verity_iwt_locked_*`, `verity_iwp_locked_*` triggers; `verity_comp_committed` |
| Entries | Close | `competition.closed` (hash, count, round, late flag), or `competition.carried` | `verity_entries_frozen_*`, `verity_comp_sealed`; `DrawService::closeProblem` |
| Result | Draw | `draw.completed` (seed, beacon, signature, draw seed, winners, **code fingerprint**) | Write-once columns and a status that can't go back (`verity_comp_sealed`); `verity_winners_*` triggers |

## 4. Verification procedure

From the verification record (`Verity::verification($competition)`, exposed by the host, or the package's optional route `GET /verity/competitions/{ref}/verification` when `VERITY_ROUTES=true`; spec §7):
1. Pick the algorithm by `verity.spec`.
2. `SHA-256(revealed_seed) = commitment`.
3. With instant prizes: re-derive the table from the seed, `max_tickets` and the prize list. It must hash to `instant_table_hash` and equal the published rows.
4. With an end draw (the competition was published with end prizes; the verifiers fail closed if the record leaves it out): the hash of the published entries equals `entries_hash`, and the count matches. σ verifies for `beacon_round`. `round_time(beacon_round) > closed_at`. Unless `beacon_late`, `beacon_round = beacon_planned_round`. Re-running the draw gives the published `draw_seed` and winners, in order. Carried-in entries match the lists they were carried from (spec §13.4). Each redraw verifies by its protocol (spec §5.6.3).
5. The audit events (embedded in the record as `audit`; also `GET /verity/audit?competition={ref}`) verify, and agree with the record.

The server re-runs every drawn competition itself (`DrawReverify`, nightly through `verity:invariants`). Three record verifiers do the same from the published record alone:
- the browser verifier (`resources/js/verify-record.js` with `verity.js` and `drand.js`; a drop-in component `<verity-verify src="…">` in `resources/js/verify-page/verity-verify.js`, with an example page `example.html`, published to `public/vendor/verity` by `php artisan vendor:publish --tag=verity-assets`; from Node, `node example/verify-js.mjs <record.json>`);
- a clean-room Python verifier written from the spec alone, without reading the engine code (`verifiers/python/`, `python -m verity_ref verify <record.json | dir>`);
- the PHP record verifier (`src/Verifier/RecordVerifier.php`, `php verifiers/php/verify.php <record.json | dir>`), which uses only the engine's pure classes in `src/Engine/`.

The engine, the JavaScript and the Python implementations agree on every case of `docs/verity/test-vectors.json` (103 cases: 75, plus 28 R2 redraw and round cases) and `docs/verity/test-vectors-v3.json` (33 cases). All three record verifiers are tested on the same records, written by the package on real drand quicknet rounds (`tests/Fixtures/records/*.json`: `RecordFixturesTest`, `resources/js/tests/records.test.mjs`, `verifiers/python/tests/test_records.py`), including one tampered record that all three must fail. `php example/run-cycle.php` runs the whole cycle on the live drand network (publish, entries, close, a draw on a live round, an R2 redraw on another live round) and verifies the result in PHP, JavaScript and Python. Before extraction, the three were also cross-checked on 16 past draws (9 VERITY-1, 7 VERITY-2) of a rehearsed deployment.

## 5. Which code is live

The server reports the SHA-256 fingerprint of its engine files (`engine`: `src/Engine/*.php`) and of its draw-path files (`draw-path`) (`src/Support/CodeFingerprint.php`). A group fingerprint is the SHA-256 of the lines `"{sha256}  {path}\n"` sorted by path, so from the package root `sha256sum src/Engine/*.php | sha256sum` gives the engine fingerprint. These are on every `draw.completed` and `draw.redrawn` event, every hour on the `verity:check` record (`check.run`), and in every verification record (`engine`), and the host can publish them (`Verity::fingerprint()`, for example on a status endpoint). `SOURCE-MANIFEST.txt` at the repository root (written by `node tools/manifest/manifest.mjs --write`) lists the same fingerprints, and the SHA-256 of each file, for the reviewed source. Its provenance section also pins each engine file's code hash (tokens without comments or whitespace, namespace normalised: `tools/provenance/code-hash.php`) to the upstream release tag the engine was extracted from, checked by `tests/Unit/EngineProvenanceTest.php`. The browser verifier is public code that anyone can download and hash. A server can misreport its own fingerprint, so this is an attestation and not a proof (threat model §5.6). It ties a lab certificate to a public, timestamped record.

## 6. What the design does and doesn't guarantee

Guaranteed by the cryptography and the public data, even against the operator:
- the seed wasn't changed after commitment;
- the entry list wasn't changed after the close;
- the beacon round wasn't chosen after the fact;
- the winners are the spec's output for those inputs.

Unpredictability of main draws to the operator holds as long as the close genuinely precedes the round. The verifier relies on the server's `closed_at` for that, backed by an external RFC 3161 timestamp of the close record when `VERITY_TSA_URL` is configured, and an email to independent recipients (threat model G-8).

Relies on the operator's honest code, and checked indirectly:
- random allocation of instant-win numbers (code review, the live fingerprint, and a host-side statistical win-rate check);
- completeness of the entry list (each entrant can find their ticket; every `order.paid` is on the chain).

Full analysis: `docs/verity/THREAT-MODEL.md`.

## 7. Evidence pack

| Evidence | Where |
|---|---|
| Specification (all versions, redraw protocols) | `docs/verity/SPEC.md` |
| Known-answer vectors (edge cases, R1/R2 redraws, tables, DRBG) | `docs/verity/test-vectors.json` (VERITY-1/2, frozen), `docs/verity/test-vectors-v3.json`; NIST CAVP HMAC_DRBG vectors in `tests/Fixtures/cavp-hmac-drbg-sha256.json` |
| Statistical evidence (NIST SP 800-22, TestU01, Dieharder, PractRand on the stream; chi-square on simulated draws and tables) | `docs/verity/evidence/` (re-run with `scripts/verity-evidence.sh`); `verity:randomness-report` (`vendor/bin/testbench verity:randomness-report` in the package checkout, `php artisan verity:randomness-report` in a host app) |
| Clean-room verifier | `verifiers/python/` |
| PHP record verifier | `src/Verifier/RecordVerifier.php`, `verifiers/php/verify.php` |
| Records written on real drand rounds, verified by all three verifiers | `tests/Fixtures/records/` |
| Threat model | `docs/verity/THREAT-MODEL.md` |
| Source manifest with SHA-256 per file | `SOURCE-MANIFEST.txt` |
| Lab submission pack | `docs/verity/LAB-SUBMISSION-PACK.md` |
