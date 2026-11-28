# Verity draw specification: VERITY-1, VERITY-2 and VERITY-3

Status: normative. This document defines, byte for byte, how an operator running the Verity engine (`rafflelabs/verity`, a Laravel package) commits to, runs and publishes every prize draw and instant-win table. It is written so that an independent party can re-implement a verifier from this document alone. The algorithms are implemented three times: the server engine (`src/Engine/`, PHP), the browser verifier (`resources/js/verity.js`, with `resources/js/drand.js` and `resources/js/verify-record.js`), and a clean-room reference verifier written from this document (`verifiers/python/`, package `verity_ref`). All three must give identical output on `docs/verity/test-vectors.json` and `docs/verity/test-vectors-v3.json`. Published records are checked by three record verifiers: the browser one (`verify-record.js`), the Python one (`python -m verity_ref verify`), and the PHP record verifier (`src/Verifier/RecordVerifier.php`, run as `php verifiers/php/verify.php`), which uses only the pure engine classes in `src/Engine/`. All three are run on the same records, written by the package on real drand quicknet rounds (`tests/Fixtures/records/*.json`).

This file specifies three versions:

- **VERITY-2** (§5–§7): competitions created after VERITY-1 and before VERITY-3. The random stream is HMAC_DRBG (NIST SP 800-90A Rev. 1).
- **VERITY-1** (§8): every competition created before VERITY-2. It's kept unchanged so those draws verify for ever.
- **VERITY-3** (part C, §13–§15): the current version (`Specs::CURRENT`); every new competition is published under it. VERITY-2's construction under its own label, with an entry list that records where each entry came from (entries carried over from a draw that didn't reach its minimum). VERITY-1 and VERITY-2, and `test-vectors.json`, are frozen and unchanged; VERITY-3's known answers are in `docs/verity/test-vectors-v3.json`.

A competition records its version in `verity_competitions.spec`, written once when its seed is created and fixed by a database guard (`verity_comp_spec_fixed`). The public verification record shows it as `verity.spec`, and a verifier must use the algorithm of that version. A missing value means VERITY-1.

Division of responsibility. The engine owns competitions, entries, the draw, redraws, instant-win tables, the drand beacon, the audit chain, the database guards and the verification payload. The host application that installs the package owns its users, payments and refunds, basket and checkout, UI, emails, admin panel, prize claims and eligibility checks. Where this document says "the host", the behaviour is outside the engine and outside what a verifier can check.

Conventions:
- `||` is byte concatenation.
- `"…"` is an ASCII/UTF-8 string with no terminator.
- `hex(x)` is lowercase hexadecimal; `unhex(h)` is its inverse, and requires even length and lowercase.
- `SHA-256` is FIPS 180-4; `HMAC-SHA256(K, M)` is RFC 2104 / FIPS 198-1.
- Integers in strings are decimal, with no sign, leading zeros or separators.
- `ref` is the competition reference (for example `VTY-K3H9QZ`): ASCII letters, digits and `-`.

---

## 1. Roles and timeline

| When | What happens | Public |
|---|---|---|
| Creation (`Verity::publish`) | Server seed generated (§2). Spec version and ticket allocation mode recorded. Instant-win table derived (§6), if any. For a competition with end prizes, the drand round is fixed from the closing time (§4.2). All in one transaction. | Seed commitment, spec, allocation mode, `winner_count` and `end_prizes`, table hash (withheld from public view until the draw; §6.4) and `beacon_planned_round`, on the audit chain (`competition.published`) |
| Live | At once, or later from a draft: `Verity::goLive`, or at `publish_at` by `verity:process-due` | `competition.status` (`draft` → `live`) when it went live from a draft |
| Sales | Ticket numbers allocated (§9); an entry group can be withdrawn while the competition is open (§3) | Each entry group's ticket numbers on the audit chain (`order.paid`; `order.withdrawn` for a withdrawal) |
| Close | Entries frozen, entries hash taken (§3), beacon round committed (§4.3) | Entry count, entries hash, round on the audit chain (`competition.closed`) |
| Draw | Beacon fetched and BLS-verified (§4.4), winners derived (§5), seed revealed | Seed, beacon randomness and signature, draw seed, winning tickets (`draw.completed`) |
| Afterwards | A redraw (`Verity::redraw`), only for a reason the host records and with the host's approval (`approved_by`). Under protocol R2 (§5.6) the forfeit commits to a fresh future drand round, and the redraw runs once that round is out. Or a forfeit with no redraw (`Verity::forfeit`) | `draw.winner_forfeited`, `draw.redraw_scheduled`, then `draw.redrawn`; or `draw.forfeited` |

The order is enforced: the entry list is hashed in the same database transaction that stops sales, and the beacon round used is always published after that moment (§4.3), so nobody, the operator included, can know the randomness while entries can still change.

## 2. Server seed and commitment

- `server_seed`: 32 bytes from the operating system's CSPRNG (PHP `random_bytes(32)`), stored as 64 lowercase hex characters. It's encrypted at rest (the `SealedSeed` cast, `src/Casts/SealedSeed.php`, keyed by `VERITY_SEED_KEY`) and never shown before the draw.
- `commitment = hex(SHA-256(ASCII(server_seed_hex)))`: the SHA-256 of the 64-character hex *string*, not of the 32 raw bytes. It's published on the audit chain (`competition.published`) when the competition is created, before any sale.
- After the draw, `revealed_seed = server_seed_hex` is published. A verifier checks `SHA-256(ASCII(revealed_seed)) == commitment` before anything else.
- The seed can't change after creation: the `verity_comp_committed` database guard fixes `commitment` and `ref` once the competition leaves draft, and the commitment is on the hash-chained audit log, anchored daily (`verity:anchor`).

## 3. The entry list (both versions)

Every entry row (`verity_entries`) of the competition is an entry, whatever its source: `paid`, `free`, `postal` (a free postal entry) or `bonus`, as the host declares it, or `carried` for an entry carried over (§13.3). The source is recorded for the host's own records (and on `order.paid`).

All are created by the same function (the engine's entry API, `EntryAllocator::add`, called by the host through `Verity::addEntries` or `Verity::addPostalEntry`) and carry no flag that the draw reads. Each entry is a pair:
- `ticket`: the ticket number, an integer ≥ 1, unique within the competition;
- `owner`: the entry group's owner tag, `hex(SHA-256(ASCII("owner|" || order_reference)))[0..12)` (12 lowercase hex characters), where `order_reference` is the engine's entry-group reference (`verity_entry_groups`, of the form `ORD-XXXXXXXX`). The published list contains no names or emails.

**Canonical form.**
1. Reject the list if any ticket number repeats, any ticket is < 1, or any owner isn't 1–64 lowercase hex characters (`^[0-9a-f]{1,64}$`). This keeps the encoding unambiguous.
2. Sort by `ticket`, ascending.
3. Write one line per entry: `"{ticket}|{owner}"`.
4. Join the lines with `"\n"` (0x0A). There's no trailing newline, and an empty list gives the empty string.

**Entries hash.**
- VERITY-1: `entries_hash = hex(SHA-256("VERITY-1|entries|" || ref || "\n" || lines))`
- VERITY-2: `entries_hash = hex(SHA-256("VERITY-2|entries|" || ref || "\n" || lines))`

**Frozen at close.**
- `DrawService::close()` locks the competition row, sets status `closed`, and stores `entries_hash` and `entries_count` with the beacon commitment, all in one transaction, and records `competition.closed`.
- Database guards then refuse any insert, delete or change of an entry in a closed, drawn or void competition (`verity_entries_frozen_*`), and any change to `entries_hash` and `entries_count` (`verity_comp_sealed`).
- `DrawService::draw()` recomputes the hash from the stored entries and refuses to draw if it differs, or if the close doesn't match its `competition.closed` record (`closeProblem`).

**Withdrawals and refunds.** While a competition is `draft`, `live` or `paused`, the host can take an entry group out (it refunded it): `Verity::withdrawEntries($groupOrHostRef, $reason)` (`EntryAllocator::withdraw`) deletes that group's entries, sets `verity_entry_groups.withdrawn_at`, and records `order.withdrawn` `{competition, order, tickets, reason}` on the audit chain. It is refused once the competition has closed (the entries are frozen), and refused if any of the group's entries has been played (its instant-win outcome revealed). `tickets_sold` never goes down. The engine never removes an entry after close: a refund the host makes after close is money only (refunds are the host's), and the entry stays in the frozen list and in the draw. This is consistent across all versions.

**Payments and postal entries arriving after close.** The engine refuses an entry for a competition that isn't `live` (status `closed` or later included); the host must then refund any payment it took. An entry group passed with an `ordered_at` before `closes_at` that reaches the engine while the competition is still `live` (before the scheduler's close runs) *is* entered: the entrant committed in time (`ordered_at` < `closes_at`), and the beacon round is still in the future when the list freezes (§4.3). An entry whose `ordered_at` is at or after the closing time is refused (the engine checks `closes_at`, not only the status), as is an entry without `ordered_at` once the closing time has passed, and the database guard refuses any entry in a closed competition. None of these can change a frozen list.

## 4. Public randomness: drand quicknet

### 4.1 The beacon

- League of Entropy drand, chain `quicknet`, chain hash `52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971`.
- Public key (G2, compressed): `83cf0f2896adee7eb8b5f01fcad3912212c437e0073e911fb90022d3e760183c8c4b450b6a0a6c3ac6a5776a2d1064510d1fec758c921cc22b0e17e63aaf4bcb5ed66304de9cf809bd274ca73bab4af5a6e9c76a4bc09e76eae8991ef5ece45a`.
- Genesis time `G = 1692803367` (Unix seconds); period `P = 3` seconds.
- `round_time(r) = G + (r − 1) · P`; `round_at(t) = max(1, ceil((t − G) / P) + 1)`, the first round published at or after time `t`.
- Scheme `bls-unchained-g1-rfc9380`:
  - the signature `σ` is a compressed G1 point (48 bytes) on `m = SHA-256(uint64_be(r))`;
  - hash-to-curve is RFC 9380 `BLS12381G1_XMD:SHA-256_SSWU_RO_` with DST `BLS_SIG_BLS12381G1_XMD:SHA-256_SSWU_RO_NUL_`;
  - `randomness = hex(SHA-256(σ))`.

### 4.2 Choosing the round (at publish)

`beacon_planned_round = round_at(closes_at + 60)`. It's fixed when the competition is published, from the advertised closing time (`VERITY_DRAND_CLOSE_DELAY = 60` seconds after it), and recorded on the audit chain. Nobody chooses a round later. The one exception is an audited extension (`Verity::extend` or `verity:extend`, live or paused competitions only, later only, with a public reason of at least 10 characters): the planned round moves with the new closing time and the new round is on `competition.extended`. The guard `verity_comp_closes_fixed` refuses any other change to `closes_at` once anything has sold or the competition has closed. Before anything sells the host could still edit `closes_at` directly; the model then re-plans the round, but this package records no event for such an edit, so the record's `beacon_planned_round` no longer matches the chain and the verifiers fail it. (The verifiers also accept a `competition.updated` event carrying a round; this package never records one.) The verification record publishes the delay and the late-round margin (`drand.close_delay_seconds`, `drand.commit_ahead_seconds`).

### 4.3 Committing at close; the late-round rule

At close, `earliest = round_at(now + 9)` (`VERITY_DRAND_AHEAD`, at least 3 seconds).

**drand's own clock (REV-1).** `now` above is the server's clock. If it ran behind real time, a planned round that looks 60 seconds away could already be public. So just before the close, the server reads drand's latest round `L` from the relays (`GET /{chain}/public/latest`, BLS-verified; relays from `VERITY_DRAND_RELAYS`). Then `earliest = max(earliest, L + 1 + ceil((AHEAD + s) / 3))`, where `s` is the time since `L` was read, on a monotonic clock. `L` is recorded on `competition.closed` as `drand_latest_round` and published in the verification record. If no relay answers, the close goes ahead on the server clock alone and `drand_latest_round` is absent: NTP on the server is a deployment requirement. The check can be turned off only outside production, for tests that move the clock (`VERITY_DRAND_CLOCK_CHECK`); in production it always runs (since verity-v3.0.1).
- If `beacon_planned_round ≥ earliest`: `beacon_round = beacon_planned_round` and `beacon_late = false`. The normal case: the round is 60 seconds after the advertised close and still in the future.
- Otherwise (the close ran late, for example because the scheduler or the database was down): `beacon_round = earliest`, a round still in the future, and `beacon_late = true`. A close more than 120 seconds after `closes_at` also records `closes_at` and `closed_late_seconds` on `competition.closed` and in the verification record (the public notice). Either kind of late close (more than 120 seconds, or `beacon_late`) alerts the operators straight after it commits (`VERITY_ALERT_EMAILS`, and `AlertRaised` with alert `late-close`; threat model G-11).

**Guard.** `DrawService::draw()` refuses to draw if `round_time(beacon_round) ≤ closed_at`, or if `beacon_round ≤ drand_latest_round`, that is, if the round was already public when entries froze. A verifier checks the same: `round_time(beacon_round) > closed_at`; `beacon_round > drand_latest_round` when that is present; and `beacon_round == beacon_planned_round`, or, when `beacon_late`, `beacon_round > beacon_planned_round`. A late round is still one nobody could know: it's the first one safely in the future at close.

### 4.4 Fetching and verifying

- The draw waits (status `closed`, "waiting for drand") until `round_time(beacon_round)` has passed. It then fetches the round from any relay and accepts it only if its BLS signature verifies against the public key above and `randomness == hex(SHA-256(σ))`. A relay is never trusted.
- **drand unavailable:** the draw keeps waiting and `verity:process-due` retries every minute; once the competition is `VERITY_STUCK_DRAW_MINUTES` (default 15) past its round time and still not drawn, an alert email goes to the operators (`VERITY_ALERT_EMAILS`, also dispatched as `AlertRaised`). There is no fallback to server randomness in production: `VERITY_BEACON` must be `drand`; the local demo source is refused when `APP_ENV=production` (`Beacon::assertAllowed`), `VERITY_BEACON_FALLBACK` is ignored there (`Beacon::fallbackAllowed`), and `verity:check` FAILs on either setting.
- **Verification:** the browser verifier (`resources/js/drand.js`) and the PHP engine (`src/Engine/Drand.php`) implement the pairing check independently: `e(σ, −g2) · e(H(m), pk) = 1`, with `σ` checked to be in the prime-order subgroup.

`beacon_randomness` (32 bytes, 64 hex characters) is the only public-randomness input to a draw.

## 5. VERITY-2 main draw

### 5.1 HMAC_DRBG

The draw stream is HMAC_DRBG with SHA-256, exactly as NIST SP 800-90A Rev. 1 §10.1.2: no prediction resistance, no reseed, no additional input, security strength 256. With `HMAC = HMAC-SHA256` and `outlen = 32` bytes:

```
Update(provided_data):
    K = HMAC(K, V || 0x00 || provided_data);  V = HMAC(K, V)
    if provided_data is empty: return
    K = HMAC(K, V || 0x01 || provided_data);  V = HMAC(K, V)

Instantiate(entropy_input, nonce, personalization_string):
    K = 0x00 × 32;  V = 0x01 × 32
    Update(entropy_input || nonce || personalization_string)
    reseed_counter = 1

Generate(n bytes), 1 ≤ n ≤ 65536:
    temp = empty
    while len(temp) < n:  V = HMAC(K, V);  temp = temp || V
    output = the leftmost n bytes of temp
    Update(empty);  reseed_counter += 1
```

Each call to `Generate` is one SP 800-90A generate request. Requesting 6 bytes and then 6 bytes is not the same as requesting 12 bytes, because every request ends with an `Update`. The implementation (`src/Engine/HmacDrbg.php`) passes all 120 NIST CAVP HMAC_DRBG SHA-256 vectors with PredictionResistance False and AdditionalInputLen 0 (`tests/Fixtures/cavp-hmac-drbg-sha256.json`).

Here the DRBG is a deterministic expansion: its "entropy input" is the committed server seed (256 bits from the OS CSPRNG, §2), and its nonce carries the public randomness. Anyone with the revealed inputs can regenerate the stream. Unpredictability before the draw comes from the secrecy of the server seed and from the drand round, which nobody can know before it's published.

### 5.2 Seeding the draw stream

```
entropy_input          = unhex(server_seed)                      (32 bytes)
nonce                  = unhex(beacon_randomness) || unhex(entries_hash)   (32 + 32 bytes)
personalization_string = "VERITY-2|main|" || ref
draw_seed              = hex(SHA-256(entropy_input || nonce || personalization_string))
```

- In other words, the seed material is `seed || beacon || entries hash || purpose`.
- `draw_seed` is a public fingerprint of the inputs. It's stored, published and compared on a redraw. It isn't a key.
- Domain separation: the main draw uses the purpose string `"VERITY-2|main|" || ref`, and the instant-win table uses `"VERITY-2|instant|" || ref` (§6). The two streams are independent even though they share the seed, and every competition's streams differ.

### 5.3 Unbiased index selection: the Simple Discard Method

`below(n)`, for an integer `1 ≤ n ≤ 2^48`, is NIST SP 800-90A Rev. 1 Appendix A.5.1:

```
if n = 1: return 0                      (no Generate call)
m     = bit length of (n − 1)           (1 ≤ m ≤ 48)
bytes = ceil(m / 8)
repeat (at most 256 times):
    b = Generate(bytes)                 (one request)
    c = big-endian integer of b, shifted right by (8·bytes − m) bits   (the leftmost m bits)
    if c < n: return c
fail (probability < 2^−256)
```

**Why there's no bias.**
1. Each attempt's `c` is uniform on `{0, …, 2^m − 1}`: the DRBG output is modelled as uniform bits, and taking the leftmost `m` bits of a uniform string is uniform.
2. Conditioned on acceptance (`c < n`), every value in `{0, …, n − 1}` has probability `(1/2^m) / (n/2^m) = 1/n`.
3. Attempts use disjoint, successive generate requests, so the accepted value is independent of how many attempts were rejected.
4. With no modulo reduction, there's no modulo bias.
5. Because `2^(m−1) < n ≤ 2^m` (for `n ≥ 2`), each attempt is accepted with probability `n/2^m > 1/2`. The expected number of attempts is under 2, and 256 failures in a row has probability below `2^−256`.

`counter` in the output is the number of discarded attempts for that pick (0 means the first attempt was kept).

### 5.4 Winners without replacement, and redraws

- Let `E` be the canonical entry list (§3, sorted by ticket), `N = |E| ≥ 1`, and `k` the number of winners, `1 ≤ k ≤ N`.
- Winners are the first `k` positions of a Fisher–Yates (Durstenfeld) shuffle of the indices `0 … N−1`, run forwards on the draw stream:

```
a = [0, 1, …, N−1]
for i = 0 … k−1:
    j = i + below(N − i)
    swap a[i], a[j]
    winner at position i + 1 is E[a[i]]
```

**Properties.**
- Stopping after `k` steps gives exactly the first `k` entries of the full shuffle.
- Every ordered sequence of `k` distinct entries has probability `(N − k)! / N!`.
- Every entry has probability exactly `1/N` of being first, and `k/N` of being among the `k` winners.
- No entry can win twice.

An implementation may keep `a` as a sparse map from positions to values (only the positions that differ from the identity), so a draw over a million entries costs `k` steps.

**No entries.**
- A live competition with no entries at its closing time and no minimum is made **void** by `verity:process-due` (`DrawService::voidIfEmpty`): status `void`, and `competition.void` `{competition, reason}` is recorded. Nothing is drawn, no drand round is committed, and the seed is never revealed. (A VERITY-3 competition with a minimum carries over instead: §13.3.)
- The host can also void a live or paused competition that has no entries with `Verity::void($competition, $reason)`. The engine voids only a competition with no entries (`voidIfEmpty` returns false otherwise), and the database guard `verity_comp_void_empty` refuses to set a competition that has entries to `void`. What happens to its prize is the host's decision.
- `DrawService::close()` refuses to close a competition with an end draw and no entries, and the engine refuses `N = 0`.

**Prizes.** Position 1 gets the first end prize (`verity_end_prizes`), position 2 the second, and so on, as published. With fewer entries than end prizes, `k` was lowered to `N` at close, before the beacon was known, with top prizes first; this is recorded on `competition.closed`.

**Redraws** are specified in §5.6. Every redraw made from now on uses protocol R2. R1, "position `k + 1` of the same shuffle", is kept only to verify redraws published before R2 existed.

### 5.6 Redraws: protocols R1 and R2

A redraw replaces an end-draw winner whose prize was forfeited: for example a failed eligibility check, or no claim within the host's claim period (claims and eligibility checks are the host's). The host requests it through the engine's redraw API, `Verity::redraw($winner, $reason, $by, $approvedBy)` (`src/Services/Redraws.php`), with a reason of at least 5 characters, who asked (`by`) and who approved (`approved_by`), as actor strings the host supplies (for example `"operator:7"`; they are recorded publicly, so they carry no personal data). A host whose terms don't redraw a forfeited prize calls `Verity::forfeit(...)` with the same arguments instead, which records `draw.forfeited` and no redraw. Each redraw records its protocol, and a verifier uses the algorithm of that protocol. The protocol is independent of the competition's spec (VERITY-1, VERITY-2 or VERITY-3): every redraw made from now on is R2, including redraws on VERITY-1 competitions.

| Protocol | Used for | How the replacement is chosen |
|---|---|---|
| **R1** | Redraws published before R2 existed: a `draw.redrawn` event with no `protocol` field, recorded before `redraw_r2_since`. After that time a `draw.redrawn` without `protocol: "R2"` is a failure (a downgrade to R1 would make the replacement known in advance) | Position `k + 1` of the main draw's own shuffle (§5.4 for VERITY-2, §8 step 4 for VERITY-1); `winner_count` becomes `k + 1` |
| **R2** | Every redraw from now on | A fresh HMAC_DRBG stream seeded with a drand round committed when the forfeit became final (below). `winner_count` doesn't change |

**Why R2.** Under R1, once a draw is published (seed, beacon and entry list), anyone can compute positions `k + 1`, `k + 2`, …, and so knows who a redraw would pick. That gives an incentive to get a winner rejected (review M1). Under R2 the replacement depends on a drand round that is published only after the forfeit is final and on the audit chain. Nobody, the operator included, can know it when the forfeit is approved.

**Numbering.** Redraws of a competition are numbered `n = 1, 2, …` in audit-chain order, counting R1 and R2 redraws together. At most `VERITY_MAX_REDRAWS` (default 3) redraws are made per competition.

#### 5.6.1 Step 1: the forfeit (one database transaction)

The forfeit becomes final when the host calls `Verity::redraw(...)`, which it does once its own approval is complete (under two-person approval, after the second approver's decision; the engine records `approved_by` but doesn't enforce how many people approved). That call does the following in one transaction. There is no schedule without the forfeit, and no forfeit without the schedule.

1. **The forfeit record.** The winner's status (`verity_winners`) becomes `forfeited`. An audit event `draw.winner_forfeited` is recorded with payload `{competition, redraw: n, forfeited_ticket, position, reason, by, approved_by}`. Its event hash (appendix A) is `forfeit_hash`.
2. **The eligible list.**
   - Let `E` be the frozen canonical entry list (§3), and `W` the set of every ticket that has won an end-draw place in this competition so far: the `winning_tickets` of `draw.completed` and the `winning_ticket` of every earlier redraw (R1 or R2), forfeited or not. The forfeited ticket is in `W`.
   - The eligible list is `R = E` without the entries whose ticket is in `W`, in ticket order. No other entry is excluded: an entry refunded after close stays in the frozen list (§3), as it does for the main draw.
   - `M = |R|`.
   - `eligible_hash = hex(SHA-256("VERITY-R2|eligible|" || ref || "|" || n || "\n" || lines))`, where `lines` are the `"{ticket}|{owner}"` lines of `R` joined by `"\n"`, as in §3.
3. **The round, with the same margins as the close (§4.3).**
   - Let `t` be the transaction's time (`scheduled_at`, Unix seconds).
   - `planned_round = round_at(t + VERITY_DRAND_CLOSE_DELAY)` (60 s).
   - `earliest = round_at(t + VERITY_DRAND_AHEAD)` (9 s), raised to `L + 1 + ceil((AHEAD + s) / 3)` when drand's latest round `L` was read just before the transaction (§4.3, REV-1). Here `s = ms_since_latest / 1000`, where `ms_since_latest` is the time since that read in whole milliseconds, rounded up, on a monotonic clock. Both are published, so the round can be recomputed exactly.
   - If `planned_round ≥ earliest`: `beacon_round = planned_round` and `beacon_late = false`.
   - Otherwise (the server's clock was behind drand's): `beacon_round = earliest` and `beacon_late = true`, which is shown publicly.
   - Either way, the round is at least 9 seconds in the future by drand's own clock when the forfeit is recorded, and normally 60 seconds.
4. **The schedule record.** An audit event `draw.redraw_scheduled` is recorded with payload `{competition, redraw: n, protocol: "R2", forfeit_seq, forfeit_hash, eligible_count: M, eligible_hash, scheduled_at, beacon_source, beacon_planned_round, beacon_round, beacon_late, close_delay_seconds, commit_ahead_seconds}`. `scheduled_at` is `t` in the ISO form of appendix A, and `drand_latest_round` and `ms_since_latest` are added when `L` was read. With the local demo beacon (never in production), `beacon_source` is `local-demo` and the rounds are null. The schedule row is in `verity_redraws`.
5. **After the commit,** the schedule record is witnessed outside the server, like a close (§4.3, G-8):
   - an RFC 3161 timestamp of `imprint = hex(SHA-256("VERITY-redraw|" || ref || "|" || n || "|" || seq || "|" || event_hash || "|" || eligible_hash || "|" || beacon_round))` when `VERITY_TSA_URL` is set, where `seq` and `event_hash` are those of the `draw.redraw_scheduled` event;
   - an email to the anchor recipients (`VERITY_ANCHOR_EMAILS`).

If `M = 0` (every entry has already won), or `n > VERITY_MAX_REDRAWS`, no redraw is scheduled, and none of steps 1–5 happens. The forfeit then follows the forfeit rule, recorded instead of `draw.winner_forfeited`:
- the prize isn't awarded by the engine; what happens to it (for example adding it to a later draw) is the host's decision;
- the event is `draw.forfeited` `{competition, winning_ticket, reason, amount_pence, by, approved_by}`, with the reason `"No entries left to redraw from"` or `"Redraw limit reached"` (`Verity::redraw` then returns null). `Verity::forfeit` records the same event with the host's own reason.

While one redraw of a competition is scheduled and not yet run, no other can be scheduled, because its eligible list depends on that redraw's winner.

What the operator chooses here is only *when* to approve. Approving later can only move the round later, to a round that is still unknown: `beacon_round` is a non-decreasing function of `t`, and it is always after `t`.

#### 5.6.2 Step 2: the redraw (once round `beacon_round` is out)

The scheduler (`verity:process-due`, every minute) runs each scheduled redraw once `round_time(beacon_round)` has passed. It fetches the round and BLS-verifies it (§4.4). There is no fallback in production; the redraw waits, as a draw does.

```
entropy_input          = unhex(draw_seed) || "redraw" || uint32_be(n) || unhex(forfeit_hash)
                         || unhex(eligible_hash) || unhex(beacon_randomness)        (32+6+4+32+32+32 = 138 bytes)
nonce                  = SHA-256("VERITY-R2|redraw-nonce|" || ref || "|" || n)       (32 raw bytes)
personalization_string = "VERITY-R2|redraw|" || ref || "|" || n
redraw_seed            = hex(SHA-256(entropy_input || nonce || personalization_string))

stream = HMAC_DRBG Instantiate(entropy_input, nonce, personalization_string)        (§5.1)
index  = below(M) on that stream                                                    (§5.3)
the replacement winner is R[index]
```

- `draw_seed` is the competition's published draw seed (§5.2 for VERITY-2, §8 for VERITY-1, §13.2 for VERITY-3), 32 bytes.
- `uint32_be(n)` is `n` as 4 bytes, big-endian; `1 ≤ n ≤ 2^32 − 1`, and `n = 0` is refused.
- Every hex input (`draw_seed`, `forfeit_hash`, `eligible_hash`, `beacon_randomness`) is exactly 64 lowercase hex characters, otherwise the input is refused.
- `W` is a set: a ticket listed twice counts once.
- The replacement takes the forfeited winner's prize and place (`position`). `winner_count` is unchanged, so the main draw (§5.4, §8) still re-runs with the `winner_count` it had.
- **Exactly once.** The redraw runs under a lock on the competition and its schedule row, and only while the row is `scheduled`. A retry after a dropped database, or a second scheduler, finds it `done`.
- **Late scheduler.** If the scheduler runs well after the round (more than 120 seconds), the result doesn't change: the round was fixed in step 1. The delay is recorded as `ran_late_seconds` and shown publicly.

It records `draw.redrawn` with payload `{competition, redraw: n, protocol: "R2", schedule_seq, beacon_source, beacon_round, beacon_randomness, beacon_signature, redraw_seed, eligible_count, index, position, forfeited_ticket, winning_ticket}`, plus `ran_late_seconds` when it ran late, and the code fingerprints that ran (`engine_sha256`, `draw_path_sha256`).

The engine implementation is `src/Engine/RedrawR2.php`.

**Why the pick is uniform.** `below(M)` is exactly uniform on `0 … M − 1` (§5.3). So each eligible entry has probability exactly `1/M`, and an entry that has already won has probability 0.

#### 5.6.3 Verifying a redraw

For each redraw `n`, in order:

**R1** (no `protocol` field):
- re-run the main draw with the `winner_count` including the R1 redraws (§7 step 4);
- the redraw's `winning_ticket` is the next position.

**R2:**
1. `draw.winner_forfeited` (redraw `n`) is on the chain, and its event hash equals `forfeit_hash` in `draw.redraw_scheduled`, whose `forfeit_seq` is that event's `seq`. Its `forfeited_ticket` is a current winner at the time: in `W` and not already forfeited.
2. Rebuild `W` from the chain and `R` from the published entries. `eligible_count` and `eligible_hash` must match.
3. Round rules:
   - `close_delay_seconds ≥ 60` (the published minimum) and `commit_ahead_seconds ≥ 3`, from the schedule event;
   - re-run step 1.3 with the event's `scheduled_at`, margins, `drand_latest_round` and `ms_since_latest`: `beacon_planned_round`, `beacon_round` and `beacon_late` must equal its result exactly;
   - `round_time(beacon_round) > occurred_at` of the `draw.redraw_scheduled` event;
   - if the record has an RFC 3161 witness for this redraw (`ok` true), its time is strictly before `round_time(beacon_round)`;
   - `|occurred_at − scheduled_at|` is at most a few seconds: both come from the same transaction. A verifier may warn on more than 5 seconds.
4. The beacon's BLS signature verifies (§4.4), and its randomness is `beacon_randomness` in `draw.redrawn`.
5. Re-derive `redraw_seed` and `index` (§5.6.2). `R[index].ticket` must equal `winning_ticket`, and `redraw_seed` must equal the published one.

A scheduled redraw that hasn't run yet is published as `status: "scheduled"`, with its round and `round_time`. A verifier reports it as scheduled, neither passed nor failed.

**In the verification record.**
- `redraws[]` lists every redraw in order: `{redraw, protocol, status}` plus the fields below. `winning_tickets` stays the main draw's output, positions `1 … winner_count`.
- R1 adds `{forfeited_ticket, winning_ticket, position}`.
- R2 adds the schedule fields: `{forfeited_ticket, position, forfeit_seq, forfeit_hash, eligible_count, eligible_hash, scheduled_at, schedule_seq, beacon_source, beacon_planned_round, beacon_round, beacon_late, drand_latest_round and ms_since_latest (when read), round_time (ISO), witnesses[] ({kind, ok, imprint, witnessed_at, token})}`.
- Once drawn, `ran_late_seconds` is added when the scheduler ran more than 120 seconds after `round_time(beacon_round)`, measured from that time to the redraw's commit.
- The record's top-level `redraw_r2_since` (ISO time) is when protocol R2 came in. It is fixed by a marker (`verity_markers`) written by the package's migration.
- Once `status` is `done`, R2 also has `{beacon_source, beacon_randomness, beacon_signature, redraw_seed, index, winning_ticket}`.
- `status` is `scheduled` or `done`; R1 is always `done`.
- `forfeits[]` lists the end-draw places forfeited with no redraw (`draw.forfeited`): `{position, ticket, amount_pence}`.
- The audit events for these are in the record's embedded `audit` array (§7).

**Test vectors.** Two kinds in `docs/verity/test-vectors.json`:
- `redraw_r2` cases give `ref, draw_seed, n, forfeit_hash, entries (E), won (W), beacon_randomness` and expect `eligible_count, eligible_hash, redraw_seed, index, counter, ticket`;
- `redraw_round` cases give `scheduled_at, close_delay_seconds, commit_ahead_seconds` and, optionally, `drand_latest_round` with `seconds_since_latest`, and expect `beacon_planned_round, beacon_round, beacon_late`.

### 5.5 Output

```
{ spec: "VERITY-2", competition_ref, commitment, entries_hash, entry_count, beacon, draw_seed,
  winners: [ { position, ticket, owner, index, counter } … ] }
```

`index` is the winner's 0-based position in `E`.

## 6. VERITY-2 instant-win table

### 6.1 Slots

The instant prizes (`verity_instant_prizes`) are listed in publish order. Each prize `p` has a key (for example `p1`) and a quantity `q_p ≥ 0`. Expand them into slots in order: `q_1` copies of `p1`, then `q_2` copies of `p2`, and so on, so that slot `s` (1-based) holds the prize key at expanded position `s`. `T = Σ q_p` must satisfy `T ≤ max_tickets`.

### 6.2 Stream and shuffle

```
entropy_input          = unhex(server_seed)
nonce                  = SHA-256("VERITY-2|instant-nonce|" || ref)          (32 raw bytes)
personalization_string = "VERITY-2|instant|" || ref
```

Take the first `T` positions of a forward Fisher–Yates shuffle (§5.4) of the indices `0 … max_tickets − 1` on this stream. Slot `s` (1-based) gets ticket number `a[s − 1] + 1`.

Every set of `T` distinct ticket numbers, in every assignment to slots, is equally likely. Each ticket number holds a given prize with probability `q_p / max_tickets`.

The table depends only on the server seed and the published prize list, so it's fixed (committed) the moment the seed's commitment is published, before any sale. No beacon is involved, because the table must exist before sales.

### 6.3 Table hash

1. Sort the table rows by ticket, ascending.
2. Write each row as `"{ticket}|{prize_key}"`.
3. Join the lines with `"\n"`.
4. Take `instant_table_hash = hex(SHA-256("VERITY-2|instant-table|" || ref || "|" || max_tickets || "\n" || lines))`, with `max_tickets` in decimal.

`max_tickets` is in the hash because the table's range depends on it, and the stream alone doesn't pin it down: shuffles of `0 … M−1` and `0 … M` usually give the same first `T` values (they differ only when an attempt in `below` lands on the boundary). Hashing it means one committed hash fits exactly one ticket range. (Correction during review: the clean-room Python verifier found that the first draft of VERITY-2 hashed only the rows. It was changed before any VERITY-2 competition existed. VERITY-1's table hash doesn't cover `max_tickets`; there it's bound by the `competition.published` audit event and the guards.)

### 6.4 Secrecy

The table hash is recorded on the audit chain at publish, but `PublicAudit` (`src/Support/PublicAudit.php`) withholds it from every public view, and from anything the engine gives the host's admin, until the competition is drawn.
- Reason: the hash isn't salted, so for a small table anyone could test every arrangement against it.
- Unrevealed tickets' outcomes (`verity_instant_tickets`) are never loaded or shown.
- A ticket's outcome is revealed only when it's played (the host calls the engine's play API, `Verity::play`, `Verity::playNext` or `Verity::playGroup`, in `src/Services/InstantWins.php`; one `playGroup` call reveals at most `InstantWins::BATCH` = 100 entries), after it was bought. A revealed win is recorded as `instant.won`. How the reveal is presented is the host's.
- Database guards fix the table and its prizes once the competition is published (`verity_iwt_locked_*`, `verity_iwp_locked_*`, `verity_comp_committed`), and a played entry stays played (`verity_entries_played`).

## 7. VERITY-2 verification procedure

Given a competition's published verification record (`Verity::verification($competition)`, which the host exposes from its own route, or through the package's optional routes when `VERITY_ROUTES=true`: `GET /{prefix}/competitions/{ref}/verification`, prefix `VERITY_ROUTE_PREFIX`, default `verity`, the record wrapped as `{"data": …}`) and its audit events, check the following in order. The record embeds the competition's audit events in `audit` (every event of that competition, in `seq` order, withheld fields nulled: §6.4); `GET /{prefix}/audit?competition={ref}&limit=N` returns the latest `N` of them (default 200, at most 1000). The event types a verifier reads are `competition.published`, `competition.extended`, `competition.closed`, `competition.carried`, `competition.finished`, `draw.completed`, `draw.winner_forfeited`, `draw.redraw_scheduled`, `draw.redrawn` and `draw.forfeited` (and, for records made elsewhere, `competition.prizes_changed` and `competition.updated`, which this package never records).

The verifier **fails closed**:
- A check the record can't support is a failure, not a skip.
- Which checks run follows from what the competition is (whether it was published with end prizes, has instant prizes, publishes winners), never from optional fields.
- A draw whose `beacon_source` isn't `drand-quicknet` can't be verified independently, and is reported as such. It is never reported as passing.
- The implementations are `resources/js/verify-record.js` (browser and Node), `verifiers/python/verity_ref/verify.py` and `src/Verifier/RecordVerifier.php` (PHP).

1. `spec == "VERITY-2"` (otherwise use §8, or §13 for VERITY-3).
2. `revealed_seed` is 64 lowercase hex characters, and `SHA-256(ASCII(revealed_seed)) == commitment`.
3. If it has instant prizes: re-derive the table (§6) from `revealed_seed`, `max_tickets` and `instant_prizes` (key, quantity, in order). Its hash must equal `instant_table_hash`, and its rows the published `instant_table`.
4. If it has an end draw (`winner_count ≥ 1`):
   - a competition has an end draw if and only if it was published with end prizes (`winner_count` = the number of end prizes, recorded on `competition.published` as `winner_count` and `end_prizes`). A verifier treats the draw as due, and fails a record that doesn't carry it out, if the `competition.published` event's `winner_count` is above 0, or the record's `competition.end_prizes` is non-empty, or `verity.winner_count` is above 0, or winning tickets are published; then `1 ≤ winner_count ≤ |entries|`. A record whose `winner_count` is 0 while its end prizes or its `competition.published` event say otherwise fails;
   - every ticket is a safe integer ≥ 1 (a JSON number, not a string);
   - the entries hash (§3) of the published `entries` must equal `entries_hash`, and `entries_count` must equal `|entries|`;
   - the beacon must be drand: the BLS signature verifies (§4.4), and the round checks of §4.3 hold;
   - `beacon_planned_round` is present and its round time is after `closes_at`;
   - re-run §5 with `winner_count`: `draw_seed` and the winning tickets must equal the published ones, in order. Redrawn positions are included, and `winner_count` includes them.
5. Each audit event re-hashes to its published hash (appendix A), and the events match the record:
   - `competition.published`: `commitment` and `spec` (a missing spec means VERITY-1, so a downgrade is caught), and `winner_count` (step 4);
   - the last of `competition.published` and `competition.prizes_changed`: `instant_table_hash`;
   - the last of `competition.published`, `competition.extended` and `competition.updated` carrying a round: `beacon_planned_round`;
   - `competition.closed`: `entries_hash`, `entries_count`, `beacon_round`, `beacon_late` and `drand_latest_round`;
   - `draw.completed`: `draw_seed`, `server_seed`, and `winning_tickets`, followed by each R1 `draw.redrawn`'s `winning_ticket`, equal to the published winners;
   - each R2 redraw: as in §5.6.3, against the record's `redraws[]`.

   Each event's hash covers its `prev_hash`, so an event can't be moved to another place in the chain without its hash changing. (A competition's events are interleaved with other competitions' in the chain, so they don't link to each other directly; given a full-chain export, `python -m verity_ref verify --audit <file>` also checks that it links from genesis.) The whole chain is re-hashed from genesis on the server every hour (`verity:verify-chain`, recorded as `check.run` `{check: "chain", ok, events, head}`), and its head is anchored outside the database (`verity:anchor`: daily by email, hourly to the local anchor log). A record and events rewritten together would break the chain against the anchors.

Notes for implementers:
- **VERITY-1 records** are checked with the same steps, using the §8 algorithms (and the `"VERITY-1|…"` prefixes) in steps 3 and 4.
- **Field names in the record.** The record's top-level fields are `competition`, `verity`, `entries`, `carried_in`, `carried_to`, `instant_prizes`, `instant_table`, `winning_tickets`, `redraws`, `redraw_r2_since`, `forfeits`, `notice` (the public notice, for example an early close's reason), `close_witnesses`, `drand`, `engine` (the package version and code fingerprints) and `audit` (the competition's audit events). Within them: `verity.entries_count` (the engine output in §5.5 calls it `entry_count`), `verity.winner_count`, `competition.winner_count` and `competition.end_prizes`, `winning_tickets` (ticket numbers in position order), `instant_prizes[]` as `{prize, name, quantity}` (the prize key is `prize`; the `competition.published` audit event lists the same prizes as `{key, name, quantity}`), `instant_table[]` as `{ticket, prize}`, and `competition.max_tickets` (with `tickets_sold`, published once the competition has closed). Times (`closed_at`, `closes_at`) are ISO 8601 UTC with whole seconds; compare `round_time(beacon_round) > closed_at` in Unix seconds.
- **Entries hash without an end draw.** An instant-only competition (`winner_count = 0`) is closed like any other, so `entries_hash` and `entries_count` are published for it too, and a verifier can check them the same way.
- **Void.** A void competition (§5.4, `competition.void`) has no entries, no winners and no revealed seed; there's nothing to re-run, and a verifier reports it as void, not as verified.
- **Audit events.** Use the record's embedded `audit`, which holds every event of the competition. `GET /{prefix}/audit?competition={ref}&limit=N` returns only the latest `N` (default 200, at most 1000): for a competition with more events than that, `competition.published` is out of reach through that route. Neither shows a whole-chain verdict: that is the server's hourly check (`check.run` events with `check: "chain"`), not something a client can recompute from one competition's events.

## 8. VERITY-1 (competitions created before VERITY-2)

These are the same commitments (§2), the same entry list (§3, with prefix `"VERITY-1|entries|"`) and the same beacon (§4). Only the stream and the selection differ. Here `HMAC(key, msg)` means HMAC-SHA256 where **`key` is the ASCII bytes of the given hex string**, not its decoded bytes, and the output is used as 64 lowercase hex characters.

**Sampler** `sample(key, label, n)`, for `1 ≤ n ≤ 2^48`:
```
limit = floor(2^48 / n) · n
for c = 0, 1, …, 999:
    h = hex(HMAC(key, label || "|" || c))
    x = integer value of the first 12 hex characters of h        (48 bits)
    if x < limit: return { value: x mod n, counter: c }
fail
```
This is rejection sampling: `x` is uniform on `[0, 2^48)`, and values at or above `limit` are rejected, so `x mod n` is exactly uniform.

**Main draw.**
1. `draw_seed = hex(HMAC(server_seed_hex, "VERITY-1|draw|" || ref || "|" || entries_hash || "|" || beacon_randomness))`.
2. Set `pool = E`, sorted by ticket.
3. For `p = 1 … k`: take `s = sample(draw_seed, "pick|" || p, |pool|)`; the winner at position `p` is `pool[s.value]`; then remove that element from `pool`, keeping the order of the rest.
4. A redraw made under protocol R1 re-runs the draw with `k + 1` and takes position `k + 1`. Redraws made from now on use R2 (§5.6), whatever the competition's spec.

**Instant-win table.**
1. `key = hex(HMAC(server_seed_hex, "VERITY-1|instant|" || ref))`.
2. Slots are as in §6.1. For slot `s`: for `a = 0, 1, …`, the candidate is `1 + sample(key, "slot|" || s || "|" || a, max_tickets).value`. Take the first candidate not already used by an earlier slot.
3. Sort the table by ticket. The table hash is as in §6.3 with prefix `"VERITY-1|instant-table|"`.

VERITY-1 is unbiased (rejection sampling), but it's an ad hoc HMAC-counter construction. VERITY-2 moves the stream to a named standard (HMAC_DRBG) and the selection to the named Simple Discard Method and Fisher–Yates shuffle. VERITY-1's code (`src/Engine/DrawEngine.php`, `Picker.php`, `InstantWinAllocator.php`, `EntrySnapshot::hash`) is frozen, and its known-answer vectors are checked on every test run.

## 9. Ticket allocation at purchase

Ticket numbers are assigned inside the engine's entry API (`src/Services/EntryAllocator.php`, reached through `Verity::addEntries`), which the host calls once it has taken payment (or accepted a free entry). The competition row is locked (`lockForUpdate`, plus SQLite's write lock), and availability, the optional per-person cap (`max_per_person`, §14) and any label rule (§10, §14) are re-checked inside the same transaction. A retry with the same `host_ref` returns the first entry group and allocates nothing. The numbers go on the audit chain in the `order.paid` record `{competition, order, owner_tag, owner_hash, tickets, total_pence, source}`, plus `label_hash` for a labelled group and `carried_from`, `from_order` and `from_tickets` for a carried one. `owner_hash = SHA-256(pepper || "|" || owner_ref)` and `label_hash = SHA-256(pepper || "|label|" || label)`, with the pepper `VERITY_OWNER_PEPPER` (`src/Support/OwnerHash.php`); neither is part of the draw. The allocation mode is chosen by the host at publish (`ticket_allocation`: `random`, the default, or `sequential`), for any spec. Each competition records it in `verity_competitions.ticket_allocation` (written once, guard `verity_comp_spec_fixed`) and on `competition.published`.

**`random` (the default).** So no ticket number says how many entries a draw has: entrants see only how far along it is, as a share.
- `pickNumbers(competition, q)` returns `q` distinct unsold numbers, uniformly at random among all unsold numbers, using PHP's `Random\Randomizer` with its default engine `Random\Engine\Secure` (the OS CSPRNG, like `random_int`).
- It draws uniform numbers in `1 … max_tickets`, discards ones already sold or already picked, and keeps the first `q` survivors. This is uniform: discarding sold numbers from i.i.d. uniform draws leaves a uniform choice among the unsold.
- If that falls short, it picks `q` distinct uniform ranks among the unsold numbers and maps each rank to its number (since verity-v4.0.0; before, it shuffled a list of every unsold number). See §9.1 for both paths.
- The numbers are then sorted for display.
- A `bonus` (or `free`, or `postal`) entry group is an ordinary entry group: its numbers are picked in exactly the same way.
- The first path runs for at most 8 rounds; otherwise the second finishes the job, so the result is uniform either way. A mixture of uniform choices is uniform: the first path's chance of success is the same for every arrangement of the unsold numbers.
- An entry withdrawn while the competition is open (the host refunds it and calls `Verity::withdrawEntries`, §3) frees its number. Only unplayed entries can be withdrawn. In random mode, a later buyer can be given that number again (and, in an instant-win competition, any prize it holds, still unplayed). `order.withdrawn` lists the numbers removed (`tickets`), so the `order.paid` ticket lists reconcile with the frozen entry list. In sequential mode, numbers are never reused (`max(highest, tickets_sold) + 1`, and `tickets_sold` never goes down).

**Why random allocation matters (the threat).** If instant-win tickets were numbered in sale order, anyone who learned the prize table (an insider, a leak or a backup) could time purchases to land on winning numbers. With random allocation from the unsold pool:
- the buyer can't choose or predict their numbers;
- a purchase's chance of hitting any given prize is the same however the table is arranged, because a uniform random unsold number holds a prize with probability (unclaimed winning numbers) / (unsold numbers);
- knowing the table, or arranging it, gives no advantage at purchase time.

**`sequential` (the host's choice at publish, only without instant wins).**
- Entry `n` gets ticket number `max(highest sold, tickets_sold) + 1`.
- For an end draw the order of numbering has no effect on anyone's chance: the winner is drawn from the whole frozen list by the random stream (§5).
- For instant wins it does matter: with sequential numbers, anyone who knew the table and the sales count could time a purchase to land on a winning number, which random allocation prevents (above). So the engine refuses it: publishing a competition with `ticket_allocation = sequential` and any instant prize throws (`Publisher::SEQUENTIAL_WITH_INSTANT`), and `EntryAllocator` gives no entries to such a row made some other way (since verity-v3.0.1).
- The mode is recorded per competition and never changes, and the draw doesn't depend on it: either way the entry list is the tickets as sold, sorted by number (§3).

### 9.1 `chosen`: entrants pick their own numbers (verity-v4.0.0)

The host's choice at publish, **only without instant wins**, like `sequential`: publishing `ticket_allocation = chosen`
with any instant prize throws (`Publisher::CHOSEN_WITH_INSTANT`), and `EntryAllocator` refuses chosen numbers in any
competition whose mode isn't `chosen`, or that has an instant-win table.

- `Verity::addEntries($c, $owner, $q, ['numbers' => [...]])` (and `addPostalEntry`, so a free entrant can choose too)
  gives exactly those numbers: one per entry, each a whole number from 1 to `max_tickets`, none twice. Inside the
  same locked transaction as every allocation (§9), each is checked to be unsold; a number sold a moment earlier is
  refused with "Number N has just been taken: choose another." and nothing is allocated.
- Without `numbers` (a lucky dip) the entry gets random unsold numbers exactly as in `random` mode, in the same competition.
- `Verity::takenNumbers($c)` lists the sold numbers, for the host's number picker (only in `chosen` mode: in the
  other modes the sold numbers would show how far along the competition is).
- The numbers go on `order.paid` like any others. The draw doesn't depend on how a number was chosen: the entry
  list is the tickets as sold, sorted by number, and every entry has the same `1/N` chance (§5.4, §10).
- Why not with instant wins: an entrant who chose their number would be choosing whether they hold a prize, if
  they knew or guessed the table (the threat in §9). All three record verifiers fail a record that has instant
  prizes and a `ticket_allocation` other than `random` (check "ticket allocation").

**Allocation near sell-out (verity-v4.0.0).** `random` mode keeps its rule (every unsold number equally likely) with
two paths that each give that distribution, so their mixture does too: up to eight rounds of uniform candidates in
`1 … max_tickets` with sold ones discarded (sold numbers are looked up for the candidates only, in chunks); then, if
that falls short, `q` distinct uniform ranks among the `free` unsold numbers, mapped to numbers by streaming the sold
numbers in order. Memory is O(q) and no path lists every unsold number, so a very large competition stays fast
near sell-out. `ThreatModelControlsTest` checks both paths for uniformity (chi-squared) and a 200,000-ticket
competition near sell-out for speed.

## 10. Label draws: one label, one entry, equal chance

- A ticket label is a string the host attaches to an entry group (`EntryAllocator::add` option `label`, up to 64 printable characters; stored in `verity_entries.label`). In a VERITY-1/2 competition, a label has one entry per competition: the quantity must be 1, and a second entry for the same label is refused (checked by `EntryAllocator`, and by the database guard `verity_entries_label_once`). VERITY-3 allows several (§14).
- A label never enters the entry list or any hash of the draw. `order.paid` carries its peppered `label_hash` (§9), so a label changed later no longer matches the chain (`verity:verify-chain`, `verity:invariants`).
- Paid entries, free postal entries, and any other free entries the host offers are all created by the engine's entry API as ordinary entry rows.
- The canonical entry list (§3) contains every row as a `(ticket, owner)` pair. Neither the source, the label nor the price is part of it, and the draw code has no branch on them (`DrawService::entries` selects only the ticket number and owner tag, plus origin and `from` under VERITY-3).
- With `N` entries, every entry, paid or free, has probability exactly `1/N` of winning (§5.4).
- `ThreatModelControlsTest::test_free_postal_and_paid_entries_have_equal_odds` checks both: the list the draw runs on has no source in it, and over 4,000 draws with fresh seeds and beacons each of paid, free, postal and bonus wins a quarter of the time (within five standard deviations). `LifecycleTest::test_local_beacon_cycle_with_instant_wins_free_and_postal_entries` draws a competition with paid, free and postal entries and re-verifies it, and `RedrawAndCarryTest::test_labels_one_entry_each_under_verity_2_several_under_verity_3` checks the label rules.

## 11. Operator actions that touch draws

Nothing an operator does through the engine can choose or influence a winner. The host's admin panel reaches draws only through the engine's API (`VerityEngine`). The complete list, with what each action can and can't do, is in `docs/verity/THREAT-MODEL.md`. In summary:
- **Create or publish** (`Verity::publish`, `Publisher`): sets the seed (CSPRNG), the table and the planned round. A draft goes live with `Verity::goLive`, or at its `publish_at` through `verity:process-due` (`competition.status`).
- **Pause:** the engine's API has no pause call. The status `paused` exists (entries are refused while a competition is paused; withdrawals, extensions and voiding still work), but nothing in the package sets it, and `verity:process-due` and `close()` act only on `live` competitions.
- **Withdraw entries:** `Verity::withdrawEntries`, only while the competition is draft, live or paused and only for unplayed entries (§3, `order.withdrawn`).
- **Extend:** `Verity::extend` or `verity:extend {ref|slug} "Y-m-d H:i" --reason=… [--tz=UTC]`, live or paused competitions only, to a later time, with a reason of at least 10 characters. This changes the closing time, which is audited first (`competition.extended`). The planned round is re-fixed from the new time before close.
- **Close or draw:** `verity:process-due`, every minute. It closes a live competition when its closing time has passed, and early on its own when it has sold out (`tickets_sold ≥ max_tickets`) or, for an instant-only competition (`winner_count = 0`), when every instant-win ticket number has been sold. The host can also close early with `Verity::close($competition, $reason)` into the same `DrawService::close()`: while the closing time is still in the future and the competition hasn't sold out, this needs a public reason of at least 15 characters, recorded first as `competition.closed_early` `{competition, reason, closes_at}` and stored as the competition's public notice. `Verity::draw` runs `DrawService::draw()` (which `verity:process-due` also does once the round is out). Either way the close commits to the planned round, or a later future one. Neither path chooses the round, the entries or the time of the draw: the round is the one fixed at publish (or the first one safely in the future), and the draw waits for it to be published.
- **Void:** `verity:process-due` voids a competition that ends with no entries and no minimum; the host can void one with no entries with `Verity::void` (§5.4).
- **Redraw or forfeit:** §5.6, `Verity::redraw` or `Verity::forfeit`. The host supplies `by` and `approved_by`; two-person approval is the host's to enforce. The approvers choose only when the forfeit is approved. That fixes a drand round that is still in the future, so nobody can know the replacement.
- **Reject a claim:** claims are the host's; the engine sees only the forfeit (§5.6.1).

Nothing re-runs a drawn competition. The status flow and the guards refuse it: a drawn competition can't change status, seed, beacon or entries. Should the guards be dropped and the status set back to `closed` by hand, `DrawService::draw()` still refuses, because a `draw.completed` or `competition.finished` record, or a main winner, already exists (REV-11).

A forfeit reaches the engine only when the host calls `Verity::redraw` or `Verity::forfeit` with a reason, and with the `by` and `approved_by` actor strings it supplies (the engine records them; it doesn't require them to be non-empty or different). The host is responsible for when that may happen (its claim deadlines, and requiring a second approver: REV-2, REV-3 and REV-5 of the original review covered this in the reference host application).

A host should test that none of its admin routes can change draw records: call every admin write route against closed and drawn competitions, with a payload that tries every draw field, and check that the draw records are unchanged (`AdminCannotInfluenceDrawsTest` in the reference host).

## 12. Test vectors

`docs/verity/test-vectors.json` holds known-answer cases for VERITY-1 and VERITY-2:
- edge cases (1, 2 and N entries; N = 999,999; non-power-of-two sizes);
- multi-winner draws and R1 redraws;
- R2 redraws (§5.6): 1, 2 and 3 redraws, a late round, small and large lists, VERITY-1 and VERITY-2 competitions;
- instant tables, the sampler and the DRBG.

It is written by `tools/vectors/make-verity-test-vectors.php` (`php -d memory_limit=3G tools/vectors/make-verity-test-vectors.php --check` regenerates it and compares byte for byte; `composer vectors` runs this and the VERITY-3 check). PHPUnit (`TestVectorsTest`) runs every case; the 999,999-entry cases run there only with `VERITY_VECTORS_LARGE=1`, and the JS and Python verifiers run them always. A further PHP-generated set, `tests/Fixtures/verity-vectors.json` (`tools/vectors/make-verity-vectors.php`), is run by the browser verifier's tests (`resources/js/tests/verity.test.mjs`). Each implementation must reproduce every value.

## Part C. VERITY-3 (the current version)

VERITY-3 is used by every competition created since it was introduced; it is `Specs::CURRENT`. Everything in §1–§7 and §9–§11 applies unchanged except where this part says otherwise. A competition created before keeps VERITY-1 or VERITY-2, and its rules here (§10: one entry per label; no minimum, so §5.4's empty-draw rule) for ever.

## 13. VERITY-3

### 13.1 The entry list

Every entry carries its **origin** (the draw it was bought in) and **from** (the entry it was carried from, if any):

```
line         = ticket || "|" || owner || "|" || origin || "|" || from
  origin     = ref of the draw the entry was bought in (this draw's own ref for an entry bought here)
  from       = "-"                       for an entry bought in this draw
               from_ref || ":" || t      for an entry carried from ticket t of draw from_ref
entries_hash = hex(SHA-256("VERITY-3|entries|" || ref || "\n" || lines sorted by ticket ascending, joined by "\n"))
```

- `ticket` and `owner` are as in §3: an integer ≥ 1, unique in the list, and 1–64 lowercase hex characters (the owner tag).
- `origin` and `from_ref` are refs: 1–64 ASCII letters, digits and `-`. `t` is an integer ≥ 1.
- An entry bought here has `from = "-"` and `origin = ref`. A carried entry has `from = from_ref:t` with `from_ref ≠ ref`, and `origin ≠ ref`. An implementation must refuse anything else (the vectors' `error-*` cases).
- An empty list hashes `"VERITY-3|entries|" || ref || "\n"`.
- A ticket label never enters the list (§14): several entries with one label are several tickets.

### 13.2 The draw, the instant table and redraws

The same as VERITY-2 (§5, §6), with the label `VERITY-3` in place of `VERITY-2` in every string:

```
draw stream    : entropy = unhex(server_seed), nonce = unhex(beacon) || unhex(entries_hash),
                 personalisation = "VERITY-3|main|" || ref
draw_seed      = hex(SHA-256(entropy || nonce || personalisation))
instant stream : entropy = unhex(server_seed), nonce = SHA-256("VERITY-3|instant-nonce|" || ref),
                 personalisation = "VERITY-3|instant|" || ref
table_hash     = hex(SHA-256("VERITY-3|instant-table|" || ref || "|" || max_tickets || "\n" || lines))
```

Winners are the first `winner_count` positions of the Fisher–Yates shuffle of the list of §13.1 sorted by ticket (§5.4). Redraws are protocol R2 (§5.6) whatever the spec: its eligible list is `ticket|owner`, as there.

The engine implementation is `src/Engine/VerityThree.php`.

### 13.3 Minimum entries and carry-over

A competition may have a minimum (`verity_competitions.min_entries`; null = none). It's published with the competition (`competition.published.min_entries`) and fixed once anything sells (guard `verity_comp_minimum_locked`). Only VERITY-3 competitions without instant prizes have one.

At close, with `N` entries:

- **N ≥ minimum:** the competition closes and is drawn as in §4–§5.
- **N < minimum (N = 0 included):** nothing is drawn, no drand round is committed, and the seed is never revealed. The entry list is frozen and hashed as at any close (§13.1), the status becomes `carried`, and `competition.carried` is recorded:

  ```
  { competition, reason: "minimum not reached", min_entries, entries_count: N, entries_hash, carried_to }
  ```

  It is witnessed like a close (§4.3, threat model G-8: an RFC 3161 timestamp of the record when a TSA is configured).

Then every entry of the carried draw `P` is entered into its target `C` (`carried_to`): its next round, `{ref}-C2`, `-C3`… (if `P` is `{ref}-C{n}`, `C` is `{ref}-C{n+1}`), published by the engine (`Carryovers`) with the same terms, closing `carry_days` later (default 7).

Each entry `t` of `P` becomes one entry of `C` with:
- `from = P.ref:t`;
- the same owner tag (a carried entry group's `owner_tag` is the tag of the entry group it came from, not §3's formula over its own reference; its `order.paid` says `source: "carried"`, `carried_from` and `from_order`, and §13.4 checks the tag against `P`'s list);
- `origin` = its origin in `P`.

Each entry is carried once (`verity_entries.carried_from_entry_id`), and the prize of `C` doesn't change. `entries.carried { competition: P.ref, to: C.ref, entries_count, orders }` records it once complete. Carried entries count towards `C`'s minimum; `C` may carry over in its turn.

### 13.4 Verifying a carry-over

For a carried draw `P` (status `carried`):
1. The published list hashes to `P.entries_hash` (§13.1).
2. `entries_count` is the list's length.
3. `entries_count < min_entries`.
4. `competition.carried` on the chain has that hash, count, minimum and `carried_to`.

For a drawn VERITY-3 draw `C`, and every draw `P` whose `carried_to` is `C` (the record's `carried_in`):
1. `P`'s list hashes to its frozen hash.
2. The entries of `C` with `from` starting `P.ref:` are exactly `P`'s whole list, one for each ticket `t` of `P` (`from = P.ref:t`), with the same owner and origin. No entry of `P` is missing or carried twice.
3. With a minimum, `C` has at least `min_entries` entries.

Then `C` is verified as in §7. The vectors' `carry` cases give `carries_previous` for a chain A → B → C and three tampered carries (an entry dropped, an owner swapped, an entry carried twice).

### 13.5 Two rules for an empty or short draw, side by side

| | No minimum (every VERITY-1/2 draw, and VERITY-3 without one) | With a minimum (VERITY-3) |
|---|---|---|
| Closes with no entries | `void` (`competition.void`, by `verity:process-due`): nothing drawn, no round committed, the seed never revealed (§5.4) | `carried`: nothing drawn, `carried_to` the next round, the prize does not grow |
| Closes with 1 to minimum − 1 entries | Drawn | `carried`: every entry moves to the next round |
| Closes with at least the minimum | Drawn | Drawn |
| What moves | Nothing (the engine never moves a prize; that is the host's decision) | The entries; never the prize |

## 14. Draws under VERITY-3: several entries per label

§10 holds for VERITY-1/2 draws. In a VERITY-3 draw a ticket label may have any number of entries:
- each entry is a separate ticket, numbered label #1, #2… (`verity_entries.label_seq`, `1 … n` across every entry group with that label);
- entries are unique by `(competition, label, label_seq)`;
- the label never enters the entry list (§13.1); `order.paid` carries its `label_hash` (§9);
- the database guard `verity_entries_label_once` still refuses a second entry for a label in a VERITY-1/2 draw;
- every entry has probability `1/N`, so a label with `k` entries has `k/N`;
- the engine enforces an optional per-person cap, `max_per_person` (set at publish): the entries one `owner_ref` holds in the competition, counted across every source, can't exceed it (`EntryAllocator::assertPerPerson`; entries carried in by a carry-over are never refused by it). There is no other limit on how many entries one entry group may have, beyond the tickets left. Any spend limits are the host's.

## 15. VERITY-3 test vectors

`docs/verity/test-vectors-v3.json` (written by `tools/vectors/make-verity-v3-vectors.php`) holds:
- entries hashes (own, carried, empty, and inputs that must be refused);
- draws with carried entries (generated lists, every k-th entry carried);
- redraws;
- instant tables (among them a 2,000-ticket table with 268 prizes);
- carry-over chains.

PHP (`TestVectorsV3Test`), the browser verifier (`resources/js/tests/verity-vectors-v3.test.mjs`) and the Python verifier (`verifiers/python/tests/test_vectors.py`, `TestVectorsV3Test`; `python -m verity_ref vectors ../../docs/verity/test-vectors-v3.json`) reproduce every case. `php -d memory_limit=1G tools/vectors/make-verity-v3-vectors.php --check` regenerates the file and compares it byte for byte. `test-vectors.json` is frozen: its generators run over VERITY-1 and VERITY-2 only, and regenerate it byte for byte.

## 16. Draw methods (verity-v3.1.0)

A competition's draw method is part of its terms: set at publish (`draw_method`, default `verity`), on the
`competition.published` event when it isn't the default, and fixed from then on (guard
`verity_comp_method_fixed`). Neither method changes `src/Engine/`, the vectors or VERITY-1/2/3.

### 16.1 `verity` with "close & draw now"

For a draw on a livestream. `Verity::closeAndDrawNow($competition, $reason)` closes at once, through the same
`DrawService::close()` as any close (an early close needs its public reason, recorded first as
`competition.closed_early`). Instead of the round planned at publish (§4.2), it commits to the first round safely
after the close, with the margins of a late close (§4.3): at least `commit_ahead_seconds` after the close and
after drand's own latest round. The close record (`competition.closed`) carries `draw_now: true`; the planned
round stays as published. `verity:process-due` draws it once that round is out, about a minute later. If nobody
presses the button, the advertised closing time is the backstop and the planned round is used, as before.

Verification: `verity.draw_now = true`. Instead of "on-time close used the planned round", a verifier checks the
round was published after the close and no more than `commit_ahead_seconds + 30` seconds after it, so the host
can't pick a later round.

### 16.2 `external`

For a host that draws with its own RNG on a livestream. Only for one end prize, with no instant wins and no
minimum.

**The random number tool.** An external draw names, at publish, the random number tool it will be picked with:
`external_tool = {name, url}` (a name of 1 to 80 characters with no `|` or control characters; an `https://` link
of up to 300 characters with no spaces or `|`). It is on `competition.published`. Until the close it can be changed
with `Verity::setExternalTool($competition, $name, $url, $by)`, each time recorded as
`competition.external_tool {competition, external_tool, changed_by}`. From the close it is fixed (guard
`verity_comp_tool_sealed`).

**The close seals the list and the tool together**: entries freeze and `entries_hash` is fixed exactly as for a
Verity close, but no drand round is committed (`beacon_source = external`). `competition.closed` carries
`draw_method: external`, `external_tool` and

```
external_seal = hex(SHA-256("VERITY-EXTERNAL-SEAL|" || ref || "|" || entries_hash || "|" || tool_name || "|" || tool_url))
```

(UTF-8), so the tool is fixed, with the list it will pick from, before the pick. Verity never draws it, and
`verity:process-due` closes (seals) it at its closing time (the backstop) but doesn't try to draw it.

`Verity::recordExternalResult($competition, $ticket, $livestreamUrl, $by)` then records the host's result, once.
The livestream link is required and must be `https://`; the ticket must be in the sealed list; the close must have
sealed a tool (otherwise it is refused). The ticket's entry becomes the winner and the server seed is revealed.
The audit chain gets `draw.completed` `{competition, spec, method: external, entries_hash, winning_tickets:
[ticket], livestream_url, external_tool, external_seal, recorded_by, draw_seed, server_seed}` plus the code
fingerprints. `draw_seed = SHA-256("VERITY-EXTERNAL|{ref}|{entries_hash}|{ticket}")`
seeds any R2 redraw (§5.6), so a forfeit and redraw work as for a Verity draw, from a future drand round.

Verification: `verity.draw_method = external` and `verity.external = {tool, seal, livestream_url, recorded_by,
recorded_at}` (`seal` and the result fields are null until the close and the result). In place of §7 steps 4 and 5
a verifier checks:

1. the seal recomputed from the record's `entries_hash` and `tool` equals `external.seal`, and the
   `competition.closed` event's `external_tool` and `external_seal` are the record's;
2. the entries hash, and that the single winning ticket is in the list;
3. the livestream link is `https://`, and `draw.completed` has `method: external`, the same ticket, link, seal and
   `entries_hash`;
4. `draw_seed`, and any R2 redraws from it, as usual;
5. the draw method on `competition.published` and `competition.closed` is the record's.

The pick itself can't be checked. Every verifier reports it with the same statement: **"Verity verified the sealed
entry list and that the winning ticket was on it. The random selection was made externally on the linked
livestream."** (PHP and Python: a WARN; the browser verifier: verdict `external`, reached only when every other
check passes.) This is the one API method that names a winner; the risks are in the threat model (§5.12).
Known answers for the seal and the draw seed: `docs/verity/test-vectors-external.json`, checked by all three
verifiers; the shared records `tests/Fixtures/records/v3-external-redrawn.json` (with an R2 redraw) and
`v3-draw-now.json`.

### 16.3 Live draws: "spin for the winner" (verity-v4.0.0)

For an operator drawing on a livestream with method `verity`. `Verity::liveDraw($competition, $reason)` is
"close & draw now" (§16.1, nothing about the commitment changes) plus a queued job, `DrawWhenReady`, dispatched to
run one second after the committed round's publication time, which draws as soon as the round is out (a round
that is late is retried every few seconds; the job is per operator on a platform, §19). So the winner is known
about a minute after the button, on stream.

`Verity::liveDrawStatus($competition)` is what the live page polls (every second or two):
`{competition, status, draw_method, beacon_round, round_time, seconds_to_round, drawn, winners: [{position, ticket,
owner_ref, prize}], verify_url}`. While `seconds_to_round > 0` the page shows a countdown (the wheel spinning);
once drawn it shows the winners (the wheel stopping on the ticket). A poll after the round time draws the
competition itself if no queue worker has yet, so a live draw works without a queue. The animation is
presentation only: the winner is the one the draw produced from the committed round, and the record verifies as
any `draw_now` record does (§16.1).

## 17. Instant prizes added after launch (VERITY-ADD-1, verity-v3.2.0)

An operator may **add** instant prizes to a competition that is on sale and was published with instant wins. Nothing is ever removed or changed: the table fixed at publish (§6), its prizes and hash, and every ticket already issued stay exactly as they are. The added prizes are a separate, additional table per addition, numbered `n = 1, 2, …` within the competition, derived from a drand round that the operator committed to before it was published.

### 17.1 Commit

With the competition row locked (the lock every ticket issue takes), in one transaction:

- `E`, the **excluded numbers**: every ticket number issued so far and every winning number already in the competition (the original table and every earlier addition), ascending, without duplicates.
- the prize list in slot order: key `a{n}p{i}`, name, quantity, value in pence.
- a drand round `R` still in the future, chosen like a "close & draw now" round (§16.1): at least `commit_ahead_seconds` after now, and after drand's own latest round when it could be read (`drand_latest_round`).
- `instant.prizes_committed` `{competition, addition: n, reason, spec: "VERITY-ADD-1", prizes, max_tickets, excluded_count, excluded_hash, beacon_source, beacon_round, drand_latest_round}` goes on the audit chain, where `excluded_hash = hex(SHA-256(join("\n", E as decimal)))`.

Only one addition can be committed and unsealed at a time. Sales carry on.

### 17.2 Seal

Once `R` is out, with the competition locked again:

- `W`, the **window**: tickets issued since the commit (every issued number not in `E`), ascending.
- `candidates = [1 … max_tickets] \ E`, ascending; `N = |candidates|`; `k = Σ quantities`.
- ```
  entropy_input          = the 32 bytes of R's randomness (BLS-verified, §4.4)
  nonce                  = SHA-256("VERITY-ADD-1|nonce|" || ref || "|" || n)          (32 raw bytes)
  personalization_string = "VERITY-ADD-1|" || ref || "|" || n
  order = the first min(N, k + |W|) positions of a forward Fisher–Yates shuffle (§5.4) of 0 … N−1
  ```
- Walk `order`, skipping any `candidates[i]` that is in `W`; the first `k` give the tickets of slots `1 … k` (slots expand the prize list as in §6.1). Because a forward Fisher–Yates run is the prefix of any longer run, skipping the window never changes which numbers the rest get.
- The rows are written, and `instant.prizes_added` `{competition, addition: n, beacon_round, beacon_randomness, window_count, window_hash, tickets: k, table_hash}` goes on the chain, where `window_hash` is `W`'s list hash and `table_hash = hex(SHA-256("VERITY-ADD-1|addition-table|" || ref || "|" || n || "|" || max_tickets || "\n" || rows))`, the rows sorted by ticket as `"{ticket}|{prize_key}"` joined by `"\n"`.

If the competition has closed (or passed its closing time) before `R` is out, nothing is added: `instant.prizes_abandoned` `{competition, addition, reason}`.

From the seal on, a ticket issued on an added number is linked to its prize when it is issued, like any instant win, and `play` reveals it (`instant.won`). Database guards let rows into the instant tables after publish only with an `addition_id` whose addition is committed and unsealed, for that competition, while it is on sale, and never on a ticket number that has been issued (`verity_iwt_locked_insert`, `verity_iwp_locked_insert`); an addition is never deleted and only its seal is written, once (`verity_add_*`).

### 17.3 The record and the checks

The record's `instant_additions[]` lists each addition: `addition`, `status` (`committed`, `sealed`, `abandoned`), `reason`, `committed_at`, `sealed_at`, `prizes[] {prize, name, quantity, value_pence}`, `max_tickets`, `excluded_count`, `excluded_hash`, `window_count`, `window_hash`, `beacon_source`, `beacon_round`, `drand_latest_round`, `beacon_randomness`, `beacon_signature`, `table[] {ticket, prize}` and `table_hash`. `instant_prizes` and `instant_table` keep only the table fixed at publish. `E` holds the original winning numbers, which are secret until the draw (§6.4), so `excluded_numbers` and `window_numbers` are published once the competition is drawn; the added tables themselves are public at once.

A verifier, once the competition is drawn, checks for each addition (fail closed):
1. the number of `instant.prizes_committed` events equals the number of additions in the record;
2. the addition's prizes, `excluded_hash`, `excluded_count`, `beacon_round`, `max_tickets` and `reason` equal its `instant.prizes_committed` event; a sealed one's `table_hash`, `window_hash`, `beacon_randomness` and ticket count equal its `instant.prizes_added` event (an abandoned one has `instant.prizes_abandoned` and no table);
3. `E` is ascending without duplicates and hashes to `excluded_hash`; `W` hashes to `window_hash`;
4. `E` contains every original winning number and every earlier addition's tickets, and nothing else that isn't a ticket on the published entry list; every number in `W` is a ticket on the list and not in `E`;
5. for drand: `round_time(R) > committed_at`, `R > drand_latest_round` when present, and the BLS signature verifies (`randomness == SHA-256(signature)`); any other beacon source is reported as not independently verifiable;
6. re-deriving §17.2 gives exactly the published table, and its hash.

The engine re-checks every sealed addition on its own every day (`verity:invariants`, `instant_additions`), including that no added number was issued before the addition was sealed, and alerts on an addition left committed for more than 10 minutes.

## 18. Hunts (VERITY-HUNT-1, verity-v3.3.0)

A **hunt** is a board of numbers `1 … N` with one prize behind each. The competition's instant-win table (§6) holds `N` copies of one instant prize, the **symbol**; whoever wins a symbol picks a number nobody has picked and wins the prize behind it. Which prize is behind which number is fixed before any ticket is issued, by a seed of the hunt's own, so the operator can't place prizes after seeing who found a symbol. The hunt's seed is separate from the competition's server seed because players keep picking after the draw (for a claim window the host sets); revealing the server seed at the draw must not reveal the board.

### 18.1 Commit

Before any ticket of the competition is issued (a draft, or a live competition with no entries), with the competition locked:

- `S`, 32 random bytes from the CSPRNG, written as 64 lowercase hex characters and sealed at rest like a server seed (VERITY_SEED_KEY);
- `commitment = hex(SHA-256(S as hex text))`;
- the symbol: an instant prize of the table fixed at publish, by key; `N` = its quantity;
- the prize list, prizes numbered `1 … N` in list order: name and value in pence; `prizes_hash = hex(SHA-256("VERITY-HUNT-1|prizes|" || ref || "|" || symbol || "|" || N || "\n" || lines))`, the lines `"{i}|{value_pence}|{name}"` joined by `"\n"`;
- `hunt.committed` `{competition, spec: "VERITY-HUNT-1", symbol, symbol_name, size: N, prizes[] {prize, name, value_pence}, prizes_hash, commitment}` goes on the audit chain. It precedes every `order.paid` event of the competition.

### 18.2 The map

```
entropy_input          = the 32 bytes of S
nonce                  = SHA-256("VERITY-HUNT-1|nonce|" || ref)          (32 raw bytes)
personalization_string = "VERITY-HUNT-1|" || ref
order = Sampler.firstK(drbg, N, N)       a full forward Fisher–Yates shuffle (§5.4) of 0 … N−1
map[j] = order[j − 1] + 1                the prize behind number j, for j = 1 … N
```

### 18.3 Picks

A pick names a board number `j` and the ticket that won a symbol. It is accepted only while the hunt is unrevealed, for `1 ≤ j ≤ N` not yet picked, and a ticket of the competition whose instant win is the symbol, has been played and hasn't picked yet. The engine derives `map[j]` and returns that prize only; `hunt.picked` `{competition, number: j, ticket, owner_tag, prize: map[j], name, value_pence}` goes on the chain. Symbols nobody claims are not won: their numbers stay unpicked. Database guards keep the hunt fixed once committed (only its reveal is written, once, and never while on sale), refuse a hunt for a competition with any entry, and refuse a pick for a revealed hunt, a number off the board or a ticket that didn't win the symbol; picks are never changed or deleted (`verity_hunt_*`).

### 18.4 Reveal

Once the competition is off sale (closed, drawn, carried or void) and the host's last claim window has passed, `S` is published: `hunt.revealed` `{competition, seed: S, picks}`. No pick is accepted after it.

### 18.5 The record and the checks

The record's `hunt` (null without one): `spec`, `symbol`, `symbol_name`, `size`, `prizes[] {prize, name, value_pence}`, `prizes_hash`, `commitment`, `committed_at`, `picks[] {number, ticket, prize, picked_at}` (public as they are made), `revealed_at`, and once revealed `seed` and `map` (the prize behind each number, `map[j − 1]`). A verifier checks (fail closed):
1. the prizes are numbered `1 … N`, `N = size`, and hash to `prizes_hash`;
2. picks are unique by number and by ticket, on the board, and (once the instant table is public) each on a ticket whose instant prize is the symbol;
3. exactly one `hunt.committed` event, before every `order.paid`, whose symbol, size, prizes, `prizes_hash` and commitment equal the record's; one `hunt.picked` event per pick with the same ticket and prize, none after `hunt.revealed`;
4. once revealed: `S` is 64 lowercase hex, `SHA-256(S) = commitment`, it equals `hunt.revealed`'s seed, §18.2 re-derives exactly `map`, and every pick's prize is `map[number − 1]`. Until then the map is pending, not failed.

The engine re-checks every hunt every day (`verity:invariants`, `hunts`): the sealed seed still opens its commitment and every pick follows the map.

## 19. One installation, many operators (verity-v4.0.0)

Nothing in this section changes a draw: it is how one installation runs the draws of many operators, each kept
apart. Each operator has **its own database** (a tenancy package such as stancl/tenancy switches the connection),
so each has its own competitions, entries, audit chain, guards and seeds, exactly as a single-site install does.
Records, verifiers and test vectors are unchanged; a record says nothing about the platform it was drawn on.

- `Verity::useTenants($runner, $configure)`. `$runner` (`TenantRunner`, or `ClosureTenantRunner` built from three
  closures) lists the operators, runs code inside one, and says which one is current. `$configure($key)` returns
  that operator's overrides of `config('verity.*')` (its alert and anchor recipients, its verify URL, its ref
  prefix, for example), applied while its code runs and restored after.
- Every scheduled command (`verity:process-due`, `verity:verify-chain`, `verity:anchor`, `verity:check`,
  `verity:invariants`, `verity:seal-seeds`; `verity:extend` needs one) runs once per operator, printing
  `== operator {key}`, or for one with `--tenant=KEY`. One operator failing doesn't stop the rest; the command's
  exit code is the worst.
- Kept per operator: cache keys (heartbeats, the last chain and invariants runs, alert throttles:
  `verity.tenant.{key}:…`), the anchor log (`storage/logs/verity-anchors-{key}.log`), and alert and anchor emails
  (subject prefixed `[key]`, body naming the operator).
- Shared: drand rounds. A round fetched and BLS-verified for one operator is cached for a day
  (`verity.drand.round:{n}`) and **verified again from its signature** whenever another operator reads it, so the
  cache can save a fetch but can never supply a round.
- `DrawWhenReady` and the live draw (§16.3) carry their operator's key and run inside it.

## 20. Growing prizes (VERITY-PRIZE-1, verity-v4.0.0)

An end prize can grow with sales: "£500 plus 10% of ticket sales, up to £5,000". Who wins doesn't change (§5);
only what the prize is worth, and that is fixed by a formula published in advance and worked out from public numbers.

**Formula.** At publish an end prize may carry `formula = {base_pence, per_entry_bp, cap_pence}`: whole numbers,
`0 ≤ base_pence ≤ 10^10`, `1 ≤ per_entry_bp ≤ 10000` (basis points of the ticket price added per entry; 1000 = 10%),
`cap_pence` null or `base_pence ≤ cap_pence ≤ 10^10`. It is on `competition.published` (`end_prizes[].formula`), and
fixed with the rest of the prize (guards `verity_ep_locked_*`). The prize's `value_pence` at publish is the base.

**Value.** At the close, from the frozen entry count `N` and the ticket price `P` (pence):

```
value_pence = min(cap_pence, base_pence + floor(N × P × per_entry_bp / 10000))      (no min when cap_pence is null)
```

Every entry counts at the ticket price, free and postal ones too, so anyone can check it from the record (the
entry list doesn't say how an entry was paid for). `competition.closed` carries `prize_values: [{position,
value_pence}]` for the prizes with a formula, and winners (and any R2 replacement) are paid that value. A round
carried over below its minimum (§13.3) isn't valued: the next round carries the formula and is valued at its own
close, over all its entries, carried ones included. Before the close the record shows the base; a host that
displays a running value would reveal its sales, which §9 avoids, so that is the host's choice.

**Verification.** In the record, `competition.end_prizes[]` has `formula`, and `value_pence` is the base until the
close and the computed value after. Every verifier (check "growing prizes re-computed") recomputes it from
`verity.entries_count` and `competition.ticket_price_pence`, and, when the audit events are in the record, checks
that the formulas are the ones on `competition.published` and that `prize_values` on the last `competition.closed`
match. A close that fixed values for a record with no formula fails too. Shared records:
`tests/Fixtures/records/v4-growing-prize.json` and `tampered/growing-prize-inflated.json`.

## 21. Prize Choice for end draws (VERITY-CHOICE-1, verity-v4.1.0)

The end prizes become a pool that entrants rank. **Who wins doesn't change** (§5): the draw picks the winners in
order, exactly as before; this section only decides which prize each of them gets.

**Options.** Published with `prize_choice = true` (fixed: guard `verity_comp_choice_fixed`). End prizes with the
same name are one option, and must have the same value; an option's quantity is how many there are. Options are
numbered 1, 2, … in order of their first end prize. `competition.published` carries `prize_choice = {spec, options:
[{option, name, value_pence, quantity}]}`. Not with a growing prize (§20), a minimum (§13.3) or an external draw (§16.2).

**Rankings.** An order may rank the options when it's placed: `ranking`, a list of option numbers, best first, each
once, not necessarily all of them. It is on the order's `order.paid` (`ranking`) and fixed (guard
`verity_groups_ranking_fixed`). An order without one (a postal entry, say) has the empty ranking.

**Allocation.** With `quantity[o]` left of each option, for the winners in draw order (positions 1 … k):

```
option = the first o in the winner's ranking with quantity[o] > 0,
         else the first o (in option order) with quantity[o] > 0;
quantity[option] -= 1
```

A winner's ranking is that of the order that issued the winning ticket. `draw.completed` carries `prize_allocation:
[{position, ticket, option}]`; the winner is paid that option's value. An R2 replacement (§5.6) gets the prize of
the winner it replaces. (Letting winners choose after they win, instead, is the host's: it needs nothing here.)

**Verification.** The record's `verity.prize_choice = {spec, options, allocations}`, where `allocations` (once drawn)
lists `{position, ticket, option, ranking}` per winner. Every verifier (check "prize choice re-allocated"): the options
are well-formed and those on `competition.published`; the allocation tickets are `winning_tickets` in order; the
allocation re-computes from the rankings; and, with the audit events in the record, each ranking is the one on the
last `order.paid` that issued its ticket and `prize_allocation` on `draw.completed` matches. Shared records
`v4-prize-choice.json` and `tampered/prize-choice-reranked.json`.

## 22. Boosted instant wins (VERITY-BOOST-1, verity-v4.1.0)

For a set time, chosen instant prizes pay more: by a multiplier (`multiplier_bp`, basis points: 20000 = 2×, above 1×
up to 10×) or a fixed amount added (`add_pence`). **Which tickets win never changes** (the table is fixed at publish,
§6); only what a win pays.

- `Verity::boostInstantPrizes($c, $prizeKeys, $multiplierBp, $addPence, $startsAt, $endsAt, $reason, $by)` on a
  competition on sale. The boost is announced first, as `instant.boosted {competition, boost, prizes, multiplier_bp,
  add_pence, starts_at, ends_at, reason, by}`, and starts no earlier than the next whole second after it: a boost
  can't be backdated to tickets already sold. It is never edited or withdrawn (guards `verity_boost_no_update`,
  `verity_boost_no_delete`), and two boosts on the same prize can't overlap.
- A ticket issued (its order placed) at time `t` with `starts_at ≤ t < ends_at` is paid
  `floor(value × multiplier_bp / 10000)` or `value + add_pence`. `instant.won` carries `boost` and `value_pence`
  when boosted; `play` shows the boosted value (and the base).
- The record's `instant_boosts: [{boost, prizes, multiplier_bp, add_pence, starts_at, ends_at, reason}]`. Every
  verifier (check "instant-win boosts announced before they start"): well-formed, numbered 1, 2 …, no two on a prize
  at once, and, with the audit events, each is its `instant.boosted` event and that event came no later than its
  start. Shared records `v4-instant-boost.json` and `tampered/boost-backdated.json`.

## Appendix A. The audit chain (for completeness)

```
hash = hex(SHA-256(prev_hash || "|" || seq || "|" || type || "|" || canonical_json(payload) || "|" || occurred_at))
```

- The genesis `prev_hash` is 64 zeros.
- `canonical_json` sorts keys recursively, doesn't escape slashes or Unicode, and allows no floats.
- `occurred_at` is the event's UTC timestamp as stored, which is the form the API shows: `YYYY-MM-DDTHH:MM:SSZ` (for example `2026-11-06T21:49:21Z`; whole seconds, a literal `T` and `Z`).
- `seq` is decimal; `payload` is the stored payload (`verity_audit_events`), the same object the published events (`Verity::auditEvents`, the record's `audit`, `GET /{prefix}/audit`) show once nothing in it is withheld (§6.4).

See `src/Engine/AuditChain.php` (hashing) and `src/Services/AuditLog.php` (recording).
