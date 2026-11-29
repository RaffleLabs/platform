# Verity: RNG test lab submission pack

For an independent test lab (GLI, BMM, iTech Labs, eCOGRA or similar) evaluating the random number generation and draw process of the Verity draw engine (`rafflelabs/verity`, a Laravel package) as deployed by an operator in its host application. This pack lists what labs normally ask for, where each item is in the repository, how to rebuild and re-run everything, and what has to come from the operator. Items marked **[operator]** can't be produced from the code.

## 1. System summary

| Item | Answer |
|---|---|
| Product | A draw engine for prize competitions with drawn end prizes and/or instant wins, including recurring draws and competitions with a minimum number of entries (carried into a next round if not reached). The host application provides the product around it: accounts, payments, checkout, any free entry route, UI, emails, admin, prize claims. |
| RNG use | (a) Server seed: 256 bits from the OS CSPRNG (PHP `random_bytes`). (b) End-prize draws, and redraws: HMAC_DRBG (SP 800-90A) seeded from the server seed, the public drand beacon and the frozen entry hash (redraws: a fresh drand round committed at the forfeit). (c) Instant-win table: HMAC_DRBG from the server seed, fixed at publish. (d) Ticket allocation (mode `random`, the default): uniform over unsold numbers via PHP `Random\Randomizer` (engine `Random\Engine\Secure`, the OS CSPRNG). The host may choose `sequential` numbering at publish instead, which uses no randomness (spec §9). |
| Public randomness | drand quicknet (League of Entropy), BLS12-381 signatures checked on the server and in the browser |
| Verifiability | Commit–reveal. Every drawn competition can be re-run by anyone from published data (browser verifier, clean-room Python verifier, PHP record verifier). |
| Spec versions | VERITY-1 and VERITY-2 (frozen, older competitions), VERITY-3 (current). Recorded per competition. Redraw protocols R1 (historic) and R2 (current). |
| Stack | Laravel 11, 12 or 13 package on PHP 8.2+ (8.3+ for Laravel 13) with `ext-gmp`, `ext-openssl`, `ext-json`; MySQL/MariaDB or SQLite (database guards for both; PostgreSQL is not supported). Framework-free ES modules for the browser verifier (Node 20+ for its tests); Python 3 for the clean-room verifier (`py_ecc` 8.0.0 optional, for its BLS check). |
| Operating environment | The host application's server, with the Laravel scheduler running every minute (entries registered by `Verity::schedule($schedule)`; `verity:process-due` publishes scheduled drafts, closes, voids, draws, carries over and runs due redraws) **[operator: hosting details]** |

## 2. Specification

- `docs/verity/SPEC.md`: normative, byte for byte, every version. It covers: seed and commitment (§2), the entry list (§3), drand (§4), the VERITY-2 main draw (§5: DRBG, Simple Discard, Fisher–Yates; redraw protocols R1 and R2 in §5.6), the instant table (§6), verification (§7), VERITY-1 (§8), ticket allocation (§9), equal odds (§10), operator actions (§11), test vectors (§12), and VERITY-3 (§13–§15: entry origins, minimum entries and carry-over).
- `docs/verity/WHITEPAPER.md`: plain English and technical overview.
- `docs/verity/THREAT-MODEL.md`: attackers, controls, tests, residual risks, and which controls are the host's.

## 3. Source list with hashes

`SOURCE-MANIFEST.txt` at the repository root is written by `node tools/manifest/manifest.mjs --write`. It gives the SHA-256 of every reviewed file and two code fingerprint groups, which the running server also reports (`src/Support/CodeFingerprint.php`):

| Group | Contents |
|---|---|
| `engine` | `src/Engine/*.php`: the pure-PHP engine (no framework code): `Verity`, `Specs`, `DrawEngine`, `Picker`, `EntrySnapshot`, `InstantWinAllocator`, `AuditChain`, `HmacDrbg`, `Sampler`, `VerityTwo`, `VerityThree`, `RedrawR2`, `Drand`, `VerityException` |
| `draw-path` | The Laravel layer that enters, freezes, draws, reveals and publishes (`CodeFingerprint::DRAW_PATH`): `config/verity.php`, the migration (`database/migrations/2026_01_01_000100_create_verity_tables.php`), `src/Casts/SealedSeed.php`, the scheduled commands (`src/Console/`: `AnchorCommand`, `ExtendCommand`, `ProcessDueCommand`, `SealSeedsCommand`, `VerifyChainCommand`), the models (`src/Models/`: `AuditEvent`, `Competition`, `Entry`, `EntryGroup`, `Redraw`, `Winner`), `src/Services/` (`AuditLog`, `Beacon`, `BeaconNotReady`, `Carryovers`, `CloseWitnesses`, `DrawService`, `EntryAllocator`, `InstantWins`, `Publisher`, `Redraws`), `src/Support/` (`ChainRollback`, `CodeFingerprint`, `DrawReverify`, `IntegrityGuards`, `Invariants`, `OwnerHash`, `PublicAudit`, `Verification`), `src/Http/VerificationController.php`, `src/VerityEngine.php` (the host's integration API) and `src/VerityServiceProvider.php` |

The manifest also lists, group by group with a fingerprint each, the browser verifier and drop-in verify page (`verifier-js`: `resources/js/verity.js`, `drand.js`, `verify-record.js`, `index.js`, `verify-page/`), the clean-room verifier (`verifier-python`: `verifiers/python/verity_ref/`), the PHP record verifier (`verifier-php`: `src/Verifier/RecordVerifier.php`, `verifiers/php/verify.php`), the spec and every known-answer file (`spec-and-vectors`), and the test suites (`tests`). Its last section (`provenance`) gives each engine file's code hash (tokens without comments or whitespace, namespace normalised: `tools/provenance/code-hash.php`), equal to that of the upstream release tag the engine was extracted from; `tests/Unit/EngineProvenanceTest.php` checks them.

Re-create it:
```
node tools/manifest/manifest.mjs --write    # rewrite SOURCE-MANIFEST.txt
node tools/manifest/manifest.mjs --check    # exit 1 if the committed copy is stale
sha256sum src/Engine/*.php | sha256sum      # from the package root: equals the engine group fingerprint
```
A group fingerprint is the SHA-256 of the group's lines `"{sha256}  {path}\n"`, sorted by path (`CodeFingerprint::of`, `tools/manifest/manifest.mjs`), which is exactly `sha256sum` output over the files, hashed again.
Hashes are of the bytes as stored in git (`git show <commit>:<path> | sha256sum`). Line-ending conversion must be off (`core.autocrlf=false`), so hashes are the same on every platform.

**Version to certify:** the tagged package release that contains the final `SOURCE-MANIFEST.txt` **[operator/maintainer: tag it, e.g. `verity-cert-1`]**. The host's own code is outside the manifest; the lab agrees with the operator whether any of it is in scope.

## 4. Build and run

Requirements: PHP 8.2+ with `gmp`, `sqlite3`, `mbstring`, `openssl`; Composer; Node 20+; Python 3.

```
git clone <repo> && cd verity-engine
composer install
vendor/bin/phpunit                               # the package's test suite (Orchestra Testbench)
vendor/bin/phpunit -c phpunit.production.xml     # the production-only refusals, run with APP_ENV=production
VERITY_VECTORS_LARGE=1 vendor/bin/phpunit --filter TestVectors   # also the 999,999-entry vector cases
composer vectors                                 # regenerate both vector files and compare byte for byte:
                                                 #   php -d memory_limit=3G tools/vectors/make-verity-test-vectors.php --check
                                                 #   php -d memory_limit=1G tools/vectors/make-verity-v3-vectors.php --check
npm test                                         # browser verifier tests (Node 20+), and the 40 independent R2 cases
```

The package's commands run in the package checkout as `vendor/bin/testbench verity:…` (`testbench.yaml` registers the service provider on a throwaway SQLite database), and inside a host application that has installed the package as `php artisan verity:…`:
```
php artisan migrate                              # the verity_* tables and guards
php artisan verity:check [--strict] [--json]     # settings, guards, code against the manifest; recorded as check.run
php artisan verity:process-due                   # publishes scheduled drafts; closes, voids, draws, carries over and redraws whatever is due
php artisan verity:verify-chain [--expect=SEQ:HASH]  # audit chain, owner_hash and label_hash, restored-backup detection, a kept anchor
php artisan verity:invariants [--bls] [--json]   # the 7 whole-database checks, every draw re-run (DrawReverify)
php artisan verity:anchor [--local] [--after-restore="reason"]  # the chain head outside the database
php artisan verity:seal-seeds [--new-key]        # make a seed key, or re-seal stored seeds with it
php artisan verity:extend {ref|slug} "Y-m-d H:i" --reason="…" [--tz=UTC]  # the audited extension
php artisan verity:randomness-report             # NIST SP 800-22 and chi-square report
php artisan verity:evidence …                    # applied-test harness (local and testing only)
```

**Live end-to-end run:** `php example/run-cycle.php` (network access to the drand relays, ext-gmp, Node 20+, Python 3) publishes a competition in a minimal host, takes entries, closes, draws on a live drand round once it is out, forfeits a winner and redraws under R2 on a second live round, and verifies the published record in PHP, JavaScript and Python. It takes about three minutes; the record is written to `example/out/<ref>.json`.

**Clean-room verifier:** `verifiers/python/` (Python 3, package `verity_ref`), written from the spec alone; `py_ecc` 8.0.0 is optional and used for the BLS check (without it that check is skipped and said so):
```
cd verifiers/python
python -m verity_ref vectors ../../docs/verity/test-vectors.json      # every VERITY-1/2 case
python -m verity_ref vectors ../../docs/verity/test-vectors-v3.json   # every VERITY-3 case
python -m verity_ref cavp ../../tests/Fixtures/cavp-hmac-drbg-sha256.json   # NIST CAVP HMAC_DRBG SHA-256
python -m verity_ref fetch --api https://host.example [--prefix verity] --out <dir> <ref> ...   # download records with their audit events
python -m verity_ref verify <record.json | dir> [--no-bls] [--strict-beacon]   # verify records (spec §7, §5.6.3, §13.4), using each record's embedded audit events
python -m unittest discover -s tests -t .                             # its own tests
```
Before extraction it matched all 75 vectors then in the file, and 16 past draws (9 VERITY-1, 7 VERITY-2) of a rehearsed deployment, together with PHP and JS.

**PHP record verifier:** `php verifiers/php/verify.php <record.json | dir> [--no-bls]` (class `src/Verifier/RecordVerifier.php`). It uses only the pure engine classes in `src/Engine/` (no database, no framework) and prints PASS / FAIL / WARN / SKIP / PENDING per check, like the Python verifier.

**Browser verifier:** `resources/js/verity.js`, `resources/js/drand.js` and `resources/js/verify-record.js` are framework-free ES modules. `resources/js/verify-page/verity-verify.js` is a drop-in component (`<verity-verify src="…">`), with an example page in `resources/js/verify-page/example.html`; a host publishes them to `public/vendor/verity` with `php artisan vendor:publish --tag=verity-assets`. They fetch the verification record and re-run every check in the browser. From Node: `node example/verify-js.mjs <record.json>`.

**The same records for all three verifiers:** `tests/Fixtures/records/*.json` are verification records written by the package on real drand quicknet rounds (VERITY-1, -2 and -3, instant-only, carried, redrawn, void, and one tampered record that must fail). `tests/Feature/RecordFixturesTest.php` writes them (`WRITE_FIXTURES=1`) and checks them with the PHP verifier; `resources/js/tests/records.test.mjs` and `verifiers/python/tests/test_records.py` check the same files.

## 5. Evidence pack and how to re-run it

| Evidence | File(s) | Re-run |
|---|---|---|
| Statistical tests of the HMAC_DRBG stream (NIST SP 800-22, TestU01, Dieharder, PractRand, with failing controls) and applied tests of the selection code (chi-square uniformity of winners by position and pairs, redraws, instant tables, ticket allocation) | `docs/verity/evidence/SUMMARY.md`, `docs/verity/evidence/applied/results.md` and `results.json`, `docs/verity/evidence/seeds.json` | `scripts/verity-evidence.sh` (or `scripts/verity-evidence.ps1`; tools in `tools/verity-evidence/`; it records versions, seeds and sample sizes). The applied stage runs `vendor/bin/testbench verity:evidence` in the package checkout. |
| Randomness report (VERITY-1 Picker stream; simulated draws and tables) | generated | `vendor/bin/testbench verity:randomness-report` (or `php artisan verity:randomness-report` in a host app; battery in `tools/randomness/`, its own tests in `tests/Unit/NistTest.php`) |
| NIST CAVP HMAC_DRBG SHA-256 (120 vectors) | `tests/Fixtures/cavp-hmac-drbg-sha256.json` | `vendor/bin/phpunit --filter HmacDrbgTest`; `python -m verity_ref cavp ../../tests/Fixtures/cavp-hmac-drbg-sha256.json` |
| Known-answer vectors | `docs/verity/test-vectors.json` (VERITY-1/2, frozen; 103 cases: 1, 2 and N entries, N = 999,999, non-powers of two, multi-winner, R1 redraws, 28 R2 redraw and round cases, tables, sampler, DRBG; the Python verifier's 40 independent R2 cases are run by the PHP and JS suites too) and `docs/verity/test-vectors-v3.json` (VERITY-3, 33 cases) | `vendor/bin/phpunit --filter TestVectors` (`VERITY_VECTORS_LARGE=1` for the 999,999-entry cases); `npm test`; `python -m verity_ref vectors <file>`. Generators: `tools/vectors/make-verity-test-vectors.php`, `tools/vectors/make-verity-v3-vectors.php` (`composer vectors`: `--check`, byte for byte) |
| PHP ↔ JS ↔ Python agreement on real records | `tests/Fixtures/records/*.json`, written by the package on real drand quicknet rounds | `vendor/bin/phpunit --filter RecordFixturesTest` (PHP record verifier); `npm test` (`resources/js/tests/records.test.mjs`); `python -m unittest tests.test_records` from `verifiers/python` |
| PHP → JS agreement on generated draws and tables | `tests/Fixtures/verity-vectors.json` (`tools/vectors/make-verity-vectors.php`) | `npm test` (`resources/js/tests/verity.test.mjs`) |
| Engine provenance | `SOURCE-MANIFEST.txt` (provenance section) | `vendor/bin/phpunit --filter EngineProvenanceTest` (each engine file's code hash equals the upstream release tag's) |
| Live end-to-end cycle on drand | `example/run-cycle.php` | `php example/run-cycle.php` (verifies in PHP, JS and Python) |
| Equal odds for free and paid entries | The draw reads only `(ticket, owner)` pairs (spec §10). `ThreatModelControlsTest::test_free_postal_and_paid_entries_have_equal_odds` (structural, and 4,000 draws by source); `LifecycleTest::test_local_beacon_cycle_with_instant_wins_free_and_postal_entries` | `vendor/bin/phpunit --filter "equal_odds|LifecycleTest"` |
| Independent implementations | `verifiers/python/` (clean-room), `src/Verifier/RecordVerifier.php` (PHP, engine classes only) | `python -m verity_ref …`; `php verifiers/php/verify.php …` |
| Adversarial tests | the package's `tests/` (THREAT-MODEL §4 maps each attack to its test; every engine control has one. Production-only refusals run with `APP_ENV=production`; races run as concurrent processes. Attacks on host-side features are the host's to test) | `vendor/bin/phpunit`; `vendor/bin/phpunit -c phpunit.production.xml` |

## 6. Proving which code is live

1. **Live fingerprint.** `CodeFingerprint` works out the `engine` and `draw-path` fingerprints from the files on the server at that moment (cached until any listed file changes). `Verity::fingerprint()` returns them with the package version (`VERSION`, for example `verity-v3.0`), and every verification record carries them (`engine`). The host should publish them with the spec version (for example on a status endpoint) **[operator: where]**.
2. **History.** Every `draw.completed` and `draw.redrawn` event carries the fingerprints that were live when that draw or redraw ran. Every hourly `verity:check` `check.run` event (`{check: "settings", ok, failing, version, engine_sha256, draw_path_sha256}`) carries them too. All of these are on the anchored audit chain, published per competition in the verification records and, where the host turns on the package's routes, through `GET /verity/audit`. A change of fingerprint between two hourly records dates a deploy.
3. **Compare** with the certified `SOURCE-MANIFEST.txt`: the `engine` and `draw-path` fingerprints must match. `php artisan verity:check` shows whether the draw code matches the reviewed source (row `manifest`, a FAIL naming the files that differ, if any).
4. **Browser verifier.** Download the host's built JavaScript that contains the verifier and compare it with `resources/js/` of the certified release (allowing for the host's bundler).
5. **Site visit / remote session [operator].** The lab hashes the deployed files itself on the server (`sha256sum` of the paths in the manifest under `vendor/rafflelabs/verity/` of the deploy directory), checks the installed package version (`composer show rafflelabs/verity`, `composer.lock`), and reviews the deploy log.
6. **Limitation, stated:** the fingerprint is the server's own statement. A deliberately falsified server could report honest numbers. Items 4 and 5 don't depend on the server's word.

## 7. Change control

| Control | How it works |
|---|---|
| Versioned spec | Any change to outputs for existing inputs needs a new spec version. Old versions are frozen and stay verifiable (`Specs::ALL`, `Specs::FROZEN`, `verity_competitions.spec` write-once). |
| Frozen VERITY-1 and VERITY-2 | `DrawEngine`, `Picker`, `InstantWinAllocator`, `EntrySnapshot::hash`, `VerityTwo`, `HmacDrbg` and `Sampler` are unchanged, their vectors run on every test run, and `test-vectors.json` regenerates byte for byte (`EngineProvenanceTest::test_the_frozen_vectors_cover_exactly_verity_1_and_2`, `::test_the_vector_files_are_the_upstream_files`) |
| Provenance | Every `src/Engine` file's code hash equals the upstream release tag's (`EngineProvenanceTest::test_the_engine_is_code_identical_to_the_upstream_release`; the provenance section of `SOURCE-MANIFEST.txt`) |
| Agreement | The PHP engine and the JS and Python implementations must agree on both vector files, and the three record verifiers (JS, Python, PHP) on the same records written on real drand rounds (`tests/Fixtures/records/`) |
| Manifest gate | The manifest test and `node tools/manifest/manifest.mjs --check` fail on any draw-path change without a regenerated manifest, so the change and its hashes appear in the reviewed diff |
| Review | Pull requests into the main branch, reviewed by someone other than the author **[operator/maintainer: branch protection, named reviewers]** |
| Two-person approval in operation | **[operator/host]** Forfeits that lead to redraws need a second approver, enforced by the host; the engine records `by` and `approved_by` on `draw.winner_forfeited` |
| Deploy steps | Update to a tagged package release (`composer update rafflelabs/verity` to the certified version) → `php artisan migrate --force` (additive migrations only) → `php artisan verity:check` (no FAIL; the code line ok) → rebuild the host's front end if it bundles the browser verifier → restart. Record the package version and the fingerprints in the deploy log. No deploys shortly before a draw without telling a second person **[operator: confirm as policy]**. |
| Re-certification trigger | Any change in the `engine` or `draw-path` fingerprint after certification **[operator/lab: agree the scope, e.g. engine changes need re-test, draw-path changes need notification]** |
| Audit trail | Every publish, close, carry-over, draw, redraw, forfeit, extension and settings check is on the append-only, anchored audit chain |

## 8. Operational controls a lab will ask about

- **Seed handling:** generated in-process, sealed with `VERITY_SEED_KEY` (not in the database; `SealedSeed` cast), never logged (`#[\SensitiveParameter]`), never shown before the draw. Re-sealing with `verity:seal-seeds` (`--new-key` to rotate).
- **Beacon failure:** the draw waits, retries every minute and alerts (`VERITY_ALERT_EMAILS`) once it is `VERITY_STUCK_DRAW_MINUTES` (default 15) past its round. Never server randomness in production (`VERITY_BEACON=drand`; `VERITY_BEACON_FALLBACK` ignored). Never without a server-side BLS check in production. Relays: `VERITY_DRAND_RELAYS`; margins: `VERITY_DRAND_CLOSE_DELAY`, `VERITY_DRAND_AHEAD`; drand-clock check: `VERITY_DRAND_CLOCK_CHECK` (always on in production).
- **Late close:** a later future round, flagged publicly (`beacon_late`, `closed_late_seconds`). It alerts the operators at once (`VERITY_ALERT_EMAILS`, `AlertRaised` alert `late-close`; THREAT-MODEL G-11).
- **Empty competition:** with no entries at its closing time and no minimum, it is made void (`competition.void`); nothing is drawn and the seed is never revealed.
- **Close and redraw witnesses:** an RFC 3161 timestamp (`VERITY_TSA_URL`) and an email to `VERITY_ANCHOR_EMAILS` for every close of a competition with an end draw (and every carry-over) and every scheduled redraw (`close.witnessed`, `redraw.witnessed`).
- **Monitoring:** registered by `Verity::schedule($schedule)`: `verity:process-due` every minute, `verity:verify-chain` hourly (including owner and label hash checks and restored-backup detection, `VERITY_ANCHOR_LOG_CHECK`), `verity:anchor --local` hourly, `verity:check` hourly, `verity:anchor` daily, `verity:invariants` daily. `verity:check`, `verity:verify-chain`, `verity:invariants` and the daily `verity:anchor` are recorded on the chain (`check.run`; `--local` only when it fails), and failures of the chain check, the anchor, the invariants, a witness, a redraw or a stuck draw are emailed to `VERITY_ALERT_EMAILS` and dispatched as `AlertRaised`. A win-rate check on instant wins needs accounts and is the host's.
- **Restore:** after a real restore, `verity:anchor --after-restore="reason"` records it publicly (`chain.restored`). A restore drill is the host's.
- **Redraw limit:** `VERITY_MAX_REDRAWS` (default 3).
- **Per-person cap:** `max_per_person`, enforced by the engine when set at publish.
- **Access, staff exclusion, spend limits, claims and ID checks:** the host's.

## 9. What must come from the operator

| Item | Notes |
|---|---|
| Operator details | Legal name, company number, registered address, directors, contact for the lab |
| Licences and legal position | The legal basis for the products in each jurisdiction, and a legal opinion. State explicitly if there is no gambling licence. Any voluntary code the operator follows. |
| The lab's own forms | Application, scope of evaluation (RNG only, or RNG plus draw process and platform), jurisdiction list, fee agreement |
| Signed statements | (a) The submitted package version is the one deployed in production. (b) No other code path in the host selects winners or allocates tickets. (c) The production configuration (`APP_ENV=production`, `VERITY_BEACON=drand`, two-person approval on). (d) Change-control and deploy policy. (e) Who holds `VERITY_SEED_KEY` and `VERITY_OWNER_PEPPER`, and where backups go. |
| Server access for the lab | A remote session or site visit to hash the deployed files, read the configuration (with secrets redacted) and watch a live draw. A read-only replica or a scrubbed backup for a restore drill. |
| Hosting details | Provider, region, who has root and database access (named), backup schedule and retention, how restores are authorised |
| Anchor and alert recipients | Named independent recipient(s) for `VERITY_ANCHOR_EMAILS`, with confirmation that they keep the emails |
| Repository governance | Branch protection, the list of people with merge rights, deploy keys, and the deploy log |
| Operational records | Late closes, drand outages, carry-overs, redraws and forfeits since launch, with reasons. All are on the audit chain: provide an export. |
| Payment provider | The host's payment contract and settlement reports (for reconciling entries against payments) |
| Incident and complaints process | Who handles a disputed draw, response times, escalation |

## 10. Contact points in the code

| Question | Look at |
|---|---|
| Where is the seed made? | `RaffleLabs\Verity\Engine\Verity::newServerSeed` (via `RaffleLabs\Verity\Services\Publisher`) |
| Where are winners chosen? | `Engine\VerityThree::run` (VERITY-3), `Engine\VerityTwo::run` (VERITY-2), `Engine\DrawEngine::run` (VERITY-1), dispatched by `Engine\Specs::run` from `Services\DrawService::draw` only. Redraw replacements: `Engine\RedrawR2::run`, from `Services\Redraws::run` only, after the committed drand round is out |
| Where are ticket numbers allocated? | `Services\EntryAllocator` (`add`, `pickNumbers`; withdrawals in `withdraw`), reached from the host only through `VerityEngine` (`addEntries`, `addPostalEntry`, `withdrawEntries`) |
| Where are owner and label hashes made? | `Support\OwnerHash` (`of`, `label`; checked by `ownerMismatches`, `labelMismatches`) |
| Where are the settings and whole-database checks? | `Support\SecurityChecks` (`verity:check`), `Support\Invariants` (`verity:invariants`, `Invariants::CHECKS`) |
| Where are carry-overs made? | `Services\Carryovers` |
| Where is the beacon fetched and checked? | `Services\Beacon::fetchVerified` → `Engine\Drand::verifyRound` |
| What can an operator do to a draw? | Spec §11; THREAT-MODEL §4.2 and §4.3 |
| What triggers protect the data? | `Support\IntegrityGuards` (SQLite and MySQL; `verity_*` triggers) |
| What does the public see? | `Support\Verification` (the verification record), `Support\PublicAudit` (the audit events, with secrets withheld until due) |
