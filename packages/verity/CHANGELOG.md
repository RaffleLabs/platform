# Changelog

## verity-v4.1.0 — 2026-11-28

Two additions for the RaffleLabs platform. The draw, the vectors and every earlier record are unchanged.

### Added

- **Prize Choice for end draws** (spec §21, VERITY-CHOICE-1): `prize_choice` at publish (end prizes of the same name
  are one option), `Verity::prizeOptions()`, the `ranking` entry option (on `order.paid`). Each winner, in draw
  order, gets the best option left in their ranking; `draw.completed.prize_allocation`. Guards
  `verity_comp_choice_fixed`, `verity_groups_ranking_fixed`.
- **Boosted instant wins** (spec §22, VERITY-BOOST-1): `Verity::boostInstantPrizes()` (multiplier or fixed amount, for
  a set time), announced on the chain as `instant.boosted` before it starts, never edited; tickets issued while it
  runs are paid the boosted value. Table `verity_instant_boosts`, guards `verity_boost_no_update`, `verity_boost_no_delete`.
- All three verifiers check both ("prize choice re-allocated", "instant-win boosts announced before they start").
  Shared records `v4-prize-choice.json`, `v4-instant-boost.json`, `tampered/prize-choice-reranked.json`,
  `tampered/boost-backdated.json`.
- Migration `2026_11_28_000200_add_prize_choice_and_instant_boosts` (additive).

## verity-v4.0.0 — 2026-11-28

RaffleLabs' own package: `rafflelabs/verity`, namespace `RaffleLabs\Verity`, licensed by RaffleLabs, at
`github.com/RaffleLabs/Verity`. Rebuilt from `sprouthub/verity-engine` v3.3.0 plus the platform work, as a separate
package: sites on `sprouthub/verity-engine` are unaffected and can move across one at a time. **The draw is
unchanged**: VERITY-1/2/3, R2 and every test vector are byte for byte the same, and every record made by earlier
versions still verifies (the committed v3 fixtures are kept as they were). The engine fingerprint changes only
because the namespace line of each `src/Engine/` file did.

### Breaking

- Package and namespace renamed: `composer require rafflelabs/verity:^4.0`, and replace `Sprouthub\Verity` with
  `RaffleLabs\Verity` in the host (`use` lines, config `verity.php` if published). Tables, config keys,
  environment variables, audit event types and the record format are unchanged (event classes move with the namespace).

### Added

- **Many operators on one installation** (spec §19): `Verity::useTenants($runner, $configure)`, `TenantRunner`,
  `ClosureTenantRunner`; every scheduled command per operator, or `--tenant=KEY`; per-operator settings, cache keys,
  anchor logs and alert emails; one operator failing doesn't stop the rest; a shared drand cache whose rounds are
  BLS-verified again on every read.
- **Live draws** (spec §16.3): `Verity::liveDraw()` closes, commits the next safe round and queues
  `DrawWhenReady` for the moment it's out; `Verity::liveDrawStatus()` for the live page (countdown, then winners),
  which also draws on a poll once the round is out.
- **Entrants choose their numbers** (spec §9.1): `ticket_allocation = chosen` (not with instant wins), the
  `numbers` entry option, `Verity::takenNumbers()`. Lucky dips in the same competition.
- **Growing prizes** (spec §20, VERITY-PRIZE-1): an end prize's `formula {base_pence, per_entry_bp, cap_pence}`,
  on `competition.published`; the value fixed at the close (`competition.closed.prize_values`) and paid to winners.
  Migration `2026_11_28_000100_add_formula_to_verity_end_prizes` (additive).
- **All three verifiers** recompute growing prizes (check "growing prizes re-computed") and fail a record with
  instant prizes and non-random numbers (check "ticket allocation"). Shared records `v4-growing-prize.json`,
  `v4-chosen-numbers.json`, `tampered/growing-prize-inflated.json`, `tampered/chosen-with-instant.json`.
- **Cached records**: a finished competition's verification record is cached under a key that changes with every
  new audit event, witness, edit or engine version (`VERITY_RECORD_CACHE_SECONDS`, default a day; 0 off).

### Changed

- Random allocation near sell-out (spec §9, §9.1): candidates are checked against the sold numbers in chunks, and
  the fallback picks ranks among the unsold numbers and streams the sold ones in order. Memory O(quantity), no
  list of every unsold number; still uniform (chi-squared tests on both paths, and a 200,000-ticket test near sell-out).
- `RecordFixturesTest` writes only missing fixtures unless `WRITE_FIXTURES=all`, so older versions' records stay as made.

## verity-v3.3.0 — 2026-11-26

Hunts (spec §18, VERITY-HUNT-1). `src/Engine/` is unchanged: the engine fingerprint is still `bba741fd…f4eaff`; the
hunt map is built from its HmacDrbg and Sampler. The draw-path fingerprint changes.

### Added

- `Verity::createHunt($competition, $symbol, $prizes, $by)`: before any ticket, seals a hunt seed of its own and puts
  its SHA-256, the prize list and the board size (the symbol prize's quantity) on the chain (`hunt.committed`).
- `Verity::pickHuntNumber($competition, $number, $ticket, $claimRef, $by)`: the holder of a played symbol win picks a
  number; only that prize is derived and returned (`hunt.picked`). One pick per number and per symbol win.
- `Verity::revealHunt($competition)`: once off sale, publishes the seed (`hunt.revealed`); no pick after it.
  `Verity::hunt($competition)`.
- Guards `verity_hunt_insert`, `verity_hunt_fixed`, `verity_hunt_no_delete`, `verity_hunt_pick_insert`,
  `verity_hunt_pick_no_update`, `verity_hunt_pick_no_delete`.
- The record's `hunt` (seed and map once revealed), checked by all three verifiers, with a shared record
  `v3-hunt.json`; the verify page labels the new checks. `verity:invariants` check `hunts`. Hunt seeds are sealed
  and re-sealed with the server seeds (`verity:check`, `verity:seal-seeds`).
- Migration `2026_11_26_000100_create_verity_hunts` (additive; reinstalls the guards).


## verity-v3.2.0 — 2026-11-23

Instant prizes added after launch (spec §17, VERITY-ADD-1). `src/Engine/` is unchanged: the engine fingerprint is
still `bba741fd…f4eaff`; the addition table is built from its HmacDrbg and Sampler. The draw-path fingerprint changes.

### Added

- `Verity::addInstantPrizes($competition, $prizes, $reason, $by)`: adds instant prizes to a competition on sale.
  Commits first (the excluded numbers: every issued ticket and winning number; the prize list; a drand round still
  to come) on the audit chain (`instant.prizes_committed`), then seals once the round is out
  (`instant.prizes_added`): the new numbers are drawn only from numbers nobody holds, tickets sold in between are
  left out (the window), and the original table is never touched. `verity:process-due` seals any addition whose
  round came out later; one that closes first is abandoned (`instant.prizes_abandoned`).
- A ticket issued on an added number wins it through the usual `play` (it's linked when issued).
- Guards: after publish, rows reach the instant tables only for an open addition, while on sale, never on an issued
  number; additions are never deleted and are written once (`verity_add_insert`, `verity_add_fixed`, `verity_add_no_delete`).
- The record's `instant_additions[]` (excluded numbers and window published at the draw), checked by all three
  verifiers (PHP `RecordVerifier`, browser `verify-record.js`, Python `verity_ref`), with a shared record
  `v3-instant-added.json` made on real drand rounds; the verify page labels the new checks.
- `verity:invariants` check `instant_additions`.
- Migration `2026_11_23_000100_create_verity_instant_additions` (additive; reinstalls the guards).


## verity-v3.1.0 — 2026-11-12

Draw methods. `src/Engine/` and the vectors are unchanged: the engine fingerprint is still
`bba741fd…f4eaff`. The draw-path fingerprint changes (SOURCE-MANIFEST.txt regenerated).

### Added

- **Close & draw now** (spec §16.1): `Verity::closeAndDrawNow()` commits to the first drand round safely after an
  early close, not the planned round, so a livestream draw follows about a minute after the button.
  `draw_now` on the close record; verifiers check the round was the next one.
- **External draws** (spec §16.2): `draw_method = external` at publish (fixed by a new guard). The close seals and
  fingerprints the list without a drand round; `Verity::recordExternalResult()` records the host's winning ticket
  with its livestream link on the audit chain. Forfeit and R2 redraw work as before.
- **The random number tool** of an external draw: named at publish (`external_tool`, name + https link), changeable
  with `Verity::setExternalTool()` until the close (`competition.external_tool`), then sealed with the entry
  fingerprint (`external_seal` on `competition.closed`; guard `verity_comp_tool_sealed`). A result is refused
  without a sealed tool; the livestream link is required.
- **All three verifiers** know both methods: the PHP `RecordVerifier`, the browser `verify-record.js` (new verdict
  `external`, and the verify page shows the method, tool, seal and livestream) and the Python `verity_ref`. Every
  one states: "Verity verified the sealed entry list and that the winning ticket was on it. The random selection
  was made externally on the linked livestream."
- Known answers `docs/verity/test-vectors-external.json` (seal and draw seed); shared records
  `v3-draw-now.json` and `v3-external-redrawn.json` (with an R2 redraw), read by all three verifiers.
- THREAT-MODEL.md §5.12 and R-10: external draws (re-rolls off-stream, a favourable number, an edited stream).
- Migration `2026_11_12_000100_add_draw_method_to_verity_competitions` (additive; reinstalls the guards).

## verity-v3.0.3 — 2026-11-11

MySQL trigger privilege (error 1419), found in the first client integration. `src/Engine/` and the test vectors
are unchanged; the engine fingerprint is still `bba741fd…f4eaff`.

### Fixed

- **The migration no longer leaves tables without guards.** On MySQL 8.4 with binary logging on (the default)
  and `log_bin_trust_function_creators = 0`, a user without `SUPER` can't create triggers. The migration used to
  create every `verity_*` table, fail on the first trigger, and then fail again on re-run because the tables
  existed. It now checks first (`IntegrityGuards::assertInstallable()`): if `@@log_bin = 1`,
  `@@log_bin_trust_function_creators = 0` and the user lacks `SUPER` (directly, by `ALL PRIVILEGES ON *.*`, or
  through an active role), it stops before creating anything. The message gives both fixes:
  `SET PERSIST log_bin_trust_function_creators = 1`, or migrate as a privileged user.
  `IntegrityGuards::install()` makes the same check before it drops anything, so a reinstall can't leave the
  database with no guards either.

### New

- **verity:check row `trigger_privilege`** for the same condition: FAIL while guards are missing; a warning
  when they are in place (installed by a privileged user) but this user couldn't reinstall them.
- **CI job "MySQL 8.4 · non-root · binary logging on"**, run as a non-SUPER user: (a) with the variable at 0
  the migration fails cleanly, twice, and creates no tables, and `CREATE TRIGGER` really is refused (1419);
  (b) with it at 1, the full, production and concurrency suites pass.
- INTEGRATION.md §1: MySQL privileges and the 1419 fixes, what to do with a migration published before
  v3.0.3, and how to recover from a half-done earlier attempt.

## verity-v3.0.2 — 2026-11-11

Laravel 13 support. `src/Engine/` and the test vectors are unchanged (the provenance pins still hold), and so
are every spec's outputs and the trigger SQL the guards install (byte-identical on SQLite and MySQL).

### Supported versions

- **Laravel 11, 12 and 13.** The `illuminate/*` constraints are now `^11.0|^12.0|^13.0`; PHP stays `^8.2`
  (Laravel 13 itself needs PHP 8.3+). Dev: `orchestra/testbench ^9|^10|^11`, `larastan ^3.14`.
- **PostgreSQL is not supported**, now said plainly in INTEGRATION.md (no triggers for it; `verity:check`
  FAILs). ext-gmp is required, as before.

### Changed

- `IntegrityGuards`: Laravel 13 types `Connection::unprepared()` as taking a `literal-string`. The trigger SQL
  is now built only from literals (the fragment closures became typed static helpers, and the messages are
  written as SQL string bodies, `can''t`, instead of being escaped at install), so PHPStan level 8 proves it
  on both Laravel 12 and 13. A new test checks every message is a safe SQL string body.

### Tests and CI

- **CI** (`.github/workflows/ci.yml`): PHP 8.3 and 8.5 × Laravel 12 and 13 × MySQL 8.4 and SQLite. Each leg
  runs the full suite, the production suite and the concurrency suite; the SQLite legs also run the large PHP
  vectors, `composer vectors`, PHPStan, Pint and the manifest check. A separate job runs the JS and Python
  verifiers and vectors, the CAVP check and the secret scan over the history.
- **The whole suite on MySQL**: `VERITY_TEST_DB=mysql` (with `VERITY_TEST_MYSQL_*`) runs every test against
  MySQL, migrated once and truncated between tests. The concurrency races run there through the row locks
  (`VERITY_TEST_MYSQL_DATABASE`), which had never run before.
- The claim-path test compares SQL without identifier quotes, so it holds on SQLite and MySQL; the close-witness
  test compares the audit payload without key order (MySQL's JSON type reorders keys; the chain hashes
  canonical JSON, so verification is unaffected).
- Found by CI: Laravel applies SQLite `transaction_mode` only on PHP 8.4+. INTEGRATION.md now says so, and the
  IMMEDIATE race test skips on older PHP. On PHP 8.3 with SQLite, concurrent fulfilments can still fail with
  "database is locked" (safe, nothing half-written; the host retries).

## verity-v3.0.1 — 2026-11-11

Hardening before the first client site. `src/Engine/` is unchanged (the provenance pins still hold), and so
are the test vectors and every spec's outputs. The draw-path fingerprint changes because the Laravel layer did.

### Refused now

- **Sequential numbering with instant wins.** `Verity::publish` throws `Publisher::SEQUENTIAL_WITH_INSTANT`
  for `ticket_allocation = sequential` with any instant prize, before anything is created. Numbered in order,
  the next ticket number is predictable, and so is who gets each instant win. `EntryAllocator` refuses entries
  to such a row made some other way. Sequential numbering stays available for draws with no instant wins.
- **Unknown entry options.** `Verity::addEntries` refuses any option other than `source`, `host_ref`, `label`,
  `ordered_at` and `total_pence` (`VerityEngine::ENTRY_OPTIONS`), instead of ignoring it, so nobody can believe
  they asked for a ticket number.
- **Turning the drand clock check off in production.** `VERITY_DRAND_CLOCK_CHECK=false` now applies only
  outside production. A live site always reads drand's latest round at close (REV-1).

### New

- **Late-close alert (threat model G-11).** Every close more than 120 seconds after its closing time, or whose
  planned drand round was already public (`beacon_late`), emails `VERITY_ALERT_EMAILS`. It also dispatches
  `AlertRaised` with alert `late-close` and kind `event` (new: `Alerts::notify`, for one-off alerts). Carried
  competitions are covered too.
- **`verity:check` looks at the data (G-5).** The new FAIL row `local_draws` lists every competition or redraw
  committed to a beacon other than drand. Every `check.run` of the settings check now records `env`, the
  environment that ran it, and the first line of `verity:check` shows it.
- **The PHP record verifier checks close and redraw witnesses,** as the JS and Python verifiers already did:
  an RFC 3161 time must be before the drand round was published.

### Fixed

- `verity:process-due` measured the stuck-draw delay, its heartbeat and the alert reminder interval with PHP's
  `time()` instead of the application clock (`now()`). The two agree in production, but every other time check
  in the engine uses `now()`.

### Tests

Every engine control in `docs/verity/THREAT-MODEL.md` now cites a test; none says "No dedicated package test".

- `tests/Production/`: every production-only behaviour, with `APP_ENV=production`
  (`vendor/bin/phpunit -c phpunit.production.xml`, `composer test:production`; also part of the main run).
  Each test sits beside the same step allowed outside production. It covers:
  - the local beacon at close, draw and redraw
  - the ignored fallback
  - no gmp
  - an ignored requested spec
  - the forced clock check
  - `verity:check` failing the deploy on each unsafe setting, and on local draws
  - `verity:evidence` refusing to run
  - rollback detection on by default
- `ConcurrencyTest`: real races, as separate PHP processes released together on one database (a SQLite file
  here; MySQL when `VERITY_TEST_MYSQL_DATABASE` is set). It races concurrent plays of one entry, `playNext`
  and one label. It also asserts the claim path and the guards underneath, and runs SQLite with `IMMEDIATE`
  transactions.
- `ThreatModelControlsTest` covers:
  - ticket allocation: the sequential refusal, the refused options, and both allocation paths uniform by
    chi-squared
  - equal odds for paid, free, postal and bonus entries (structurally and over 4,000 draws)
  - withdrawing a played group
  - a group written in by hand
  - a label swap, REV-11, an extra winner and a moved closing time, each with the guards dropped
  - no API that names a winner
  - `live → void` with entries
  - close witnesses (TSA and email, and a failed witness)
  - the stuck-draw alert, the late-close alert, and `verity:anchor --local`
- `tests/Fixtures/records/tampered/close-timestamped-after-round.json` is derived and pinned by
  `RecordFixturesTest`, and fails in all three verifiers.

### Documentation

- INTEGRATION.md:
  - every operator alert, by name
  - SQLite hosts should use `transaction_mode = IMMEDIATE`
  - new go-live checks: a production database that starts empty of engine data, and an alert test
- SPEC §4.3, §9 and §10, THREAT-MODEL (§4–§8, G-3, G-5, G-8, G-9, G-11, G-12, G-16) and the LAB pack are
  updated to match.

## verity-v3.0 — 2026-11-11

The first release of the engine as a standalone Laravel package, extracted from the upstream application
at its tag `Verityv3` (commit `746fb3f4a09ae1219721d1c589fb4e48e916a4ac`).

### The engine (unchanged)

- `src/Engine/` is the upstream engine **code for code**. Only the namespace (`RaffleLabs\Verity\Engine`) and
  comments were changed. `tests/Unit/EngineProvenanceTest.php` pins each file's code hash (tokens without
  comments or whitespace, `tools/provenance/code-hash.php`) to the upstream value. VERITY-1, VERITY-2,
  VERITY-3, redraw protocols R1/R2, the samplers, HMAC_DRBG, drand BLS and the audit chain therefore behave
  identically.
- The known-answer files `docs/verity/test-vectors.json` (VERITY-1/2, frozen), `test-vectors-v3.json`,
  `tests/Fixtures/verity-vectors.json` and the NIST CAVP file are the upstream files, pinned by SHA-256. Their
  generators (`tools/vectors/`) reproduce all of them byte for byte from the packaged engine (`--check`).

### The Laravel layer (new shape, same rules)

- Tables are the engine's own, all prefixed `verity_`. Entries belong to an opaque host **owner reference**,
  not a user id. An entry group (the spec's "order") replaces the shop's orders. Integrity guards were
  translated to these tables (`verity_*` triggers).
- The integration API is `Verity::publish / goLive / addEntries / addPostalEntry / withdrawEntries / entriesFor
  / close / void / extend / draw / redraw / forfeit / runRedraw / play / playNext / playGroup / verification /
  auditEvents / fingerprint / schedule`, with events for every step (`RaffleLabs\Verity\Events`).
- Ticket labels replace the upstream product's specific labels. They are generic strings: one entry per label
  under VERITY-1/2, several (label #1, #2 …) under VERITY-3. `order.paid` records `owner_hash` and
  `label_hash` (pepper `VERITY_OWNER_PEPPER`).
- A carry-over always goes to the competition's next round `{ref}-C{n+1}`.
- A competition with no entries at close is void (`competition.void`).
- When no redraw is possible, the prize is unawarded (`draw.forfeited`). What happens next is the host's
  decision.
- Removed, because they are the host's job: payments, basket and checkout, accounts, emails to customers,
  admin UI, prize claims and ID checks, two-person approval (the redraw API records `by` / `approved_by`),
  spend limits, live-draw presentation, draw certificates, demo data, branding.
- New: the PHP record verifier (`src/Verifier/RecordVerifier.php`, `verifiers/php/verify.php`), the drop-in
  `<verity-verify>` web component, the package's optional public routes (`VERITY_ROUTES`), and
  `SOURCE-MANIFEST.txt` with provenance.
- New: shared fixture records made by the package on real drand rounds (`tests/Fixtures/records/`). They are
  verified by all three verifiers.
- New: the live end-to-end cycle in `example/`.

### Verifiers

- The browser verifier's fail-closed rule for "an end draw is due" now uses the launch record and the
  published end prizes, instead of the upstream product's competition kind. The Python verifier fails a
  record with end prizes but no winner count. Both read the record's embedded `audit` events.
- The Python `fetch` command uses the package's routes (`--prefix`, default `verity`).
