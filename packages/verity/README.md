# RaffleLabs Verity

RaffleLabs' verifiable prize-draw engine for Laravel 11/12/13, as a private Composer package (`rafflelabs/verity`),
with independent verifiers in the browser, Python and PHP. Any Laravel site, or one platform running many
operators, installs it to run draws whose results anyone can re-check from public data. Version **verity-v4.1.0**
(see `VERSION`, `CHANGELOG.md`). Proprietary to RaffleLabs (`LICENSE`).

- **Draw options.** Autodraws at the closing time; live draws ("spin for the winner" on stream, drawn about a
  minute after the button from a drand round committed at that moment); instant wins with games, hunts and prizes
  added while on sale; external draws on a livestream; minimum entries with carry-over; growing prizes
  (a published formula valued at the close); Prize Choice (entrants rank a pool of prizes, winners get the best
  left); boosted instant wins. Entrants can pick their own numbers where there are no instant wins.
- **One installation, many operators.** Each operator in its own database; every scheduled job runs per operator;
  settings, alerts and anchors kept apart; drand rounds shared and re-verified.

- **Draw specs.** VERITY-1 and VERITY-2 (HMAC_DRBG, NIST SP 800-90A, checked against the NIST CAVP vectors)
  are frozen. VERITY-3 is the current one: several entries per ticket label, and minimum entries with
  carry-over. Each competition is verified under the spec it was published with, for good.
- **The draw.** A secret seed is committed at publish. The instant-win table is fixed from it. The entries
  are frozen and hashed at close, before a drand quicknet round that is still in the future. That round is
  BLS-verified with ext-gmp. The unbiased sampler (Simple Discard and forward Fisher–Yates) picks the winners.
  The seed is revealed afterwards.
- **Redraws.** Protocol R2 commits each forfeit to a future drand round, so nobody can know the replacement
  in advance. R1 is verified for old records only.
- **Integrity.** A hash-chained audit log, with anchors kept outside the database and rollback detection.
  RFC 3161 timestamps and emailed witnesses for every close and redraw schedule. Seeds are sealed with their
  own key. Database triggers refuse result-altering writes. Whole-table invariant checks run nightly.
- **Proof of the code.** `SOURCE-MANIFEST.txt` lists the files, and the site reports matching fingerprints
  on the audit chain. The engine is pinned code-for-code to the upstream reviewed release
  (`tests/Unit/EngineProvenanceTest.php`).

The host application keeps its own users, payments, basket, emails, admin and pages. **Start with
[INTEGRATION.md](INTEGRATION.md).**

## Layout

| Path | What |
|---|---|
| `src/Engine/` | the pure engine (no framework): `Verity`, `Specs`, `DrawEngine`/`Picker`/`EntrySnapshot`/`InstantWinAllocator` (VERITY-1), `HmacDrbg`/`Sampler`/`VerityTwo` (VERITY-2), `VerityThree`, `RedrawR2`, `Drand` (BLS12-381), `AuditChain` |
| `src/VerityEngine.php`, `src/Facades/Verity.php` | the host's integration API |
| `src/Services/`, `src/Support/`, `src/Models/`, `src/Casts/` | the Laravel layer: publish, allocate, close, draw, redraw, carry over, instant wins, beacon, witnesses, guards, invariants, fingerprint, verification record |
| `src/Console/` | `verity:check`, `verity:invariants`, `verity:verify-chain`, `verity:anchor`, `verity:process-due`, `verity:seal-seeds`, `verity:extend`, `verity:randomness-report`, `verity:evidence` |
| `config/verity.php`, `database/migrations/` | every `VERITY_*` setting; the engine's own tables (`verity_*`) |
| `resources/js/` | the browser verifier (framework-free ES modules) and `verify-page/` (the drop-in `<verity-verify>` component) |
| `verifiers/python/` | the clean-room Python verifier (`python -m verity_ref`) |
| `verifiers/php/` | the PHP record verifier (re-runs a published record with `src/Engine` only) |
| `docs/verity/` | specification, threat model, whitepaper, lab submission pack, test vectors, evidence summary |
| `tests/` | PHPUnit (Orchestra Testbench): engine, vectors, CAVP, lifecycle, guards, commands, fixtures |
| `tools/` | vector generators, manifest, provenance code hash, secret scan, randomness/NIST tooling, evidence scripts |
| `example/` | a minimal host app and the live-drand end-to-end cycle |

## Checks

```bash
composer install && npm test                     # (npm only runs node --test; no dependencies)
vendor/bin/phpunit                               # PHP suites (VERITY_VECTORS_LARGE=1 adds the 999,999-entry vectors)
vendor/bin/phpunit -c phpunit.production.xml     # the production-only refusals, with APP_ENV=production (also in the main run)
composer vectors                                 # regenerate every known-answer file in memory and compare, byte for byte
vendor/bin/phpstan analyse --memory-limit=1G     # level 8
vendor/bin/pint --test
node tools/manifest/manifest.mjs --check         # SOURCE-MANIFEST.txt is current
node tools/secret-scan/scan.mjs --history        # no secrets in any commit
(cd verifiers/python && python -m unittest discover -s tests -t .)
php example/run-cycle.php                        # publish → entries → close → draw on a LIVE drand round → R2 redraw → verify in PHP, JS, Python
```

Private and proprietary: see `LICENSE`.
