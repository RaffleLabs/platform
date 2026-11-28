# Verity documentation pack

Documentation for the Verity draw engine (`rafflelabs/verity`), a Laravel 11/12/13 package that a host application installs to run verifiable prize draws. The engine owns competitions, entries, the draw, redraws, instant-win tables, the drand beacon, the audit chain, the database guards and the public verification payload. The host keeps its users, payments, basket and checkout, UI, emails, admin, and prize claims and eligibility checks.

| Document | For | What it is |
|---|---|---|
| [SPEC.md](SPEC.md) | Implementers, verifiers, test labs | The normative specification, byte for byte: VERITY-1 (§8), VERITY-2 (§5–§7), VERITY-3 (§13–§15), redraw protocols R1 and R2 (§5.6), ticket allocation (§9), the audit chain (appendix A). Other documents cite its §-numbers. |
| [THREAT-MODEL.md](THREAT-MODEL.md) | Security reviewers, test labs, integrators | Attackers, attacks, controls and their tests, residual risks (R-n) and review gaps (G-n). Controls that are the host's are marked **(host)**. |
| [WHITEPAPER.md](WHITEPAPER.md) | Everyone (part 1), auditors (part 2) | Plain-English explanation an operator can publish, and a technical overview. |
| [LAB-SUBMISSION-PACK.md](LAB-SUBMISSION-PACK.md) | RNG test labs | What a lab asks for, where it is, how to rebuild and re-run it, and what the operator must supply. |
| [evidence/SUMMARY.md](evidence/SUMMARY.md) | Test labs | Randomness evidence: NIST CAVP, SP 800-22, TestU01, Dieharder, PractRand (with failing controls), and applied tests of the selection code. Details in [evidence/applied/results.md](evidence/applied/results.md) (`results.json`); test seeds in [evidence/seeds.json](evidence/seeds.json). |

Related files elsewhere in the repository:

- Known-answer vectors: `docs/verity/test-vectors.json` (VERITY-1/2, frozen) and `docs/verity/test-vectors-v3.json` (VERITY-3); NIST CAVP fixture `tests/Fixtures/cavp-hmac-drbg-sha256.json`; generators in `tools/vectors/` (`composer vectors` regenerates both files and compares them byte for byte).
- Source manifest: `SOURCE-MANIFEST.txt` (`node tools/manifest/manifest.mjs --write`, `--check`), with the engine's provenance (code hashes pinned to the upstream release tag, checked by `tests/Unit/EngineProvenanceTest.php`).
- Verifiers, all three run on the same records written by the package on real drand rounds (`tests/Fixtures/records/`):
  - browser: `resources/js/verity.js`, `resources/js/drand.js`, `resources/js/verify-record.js` (framework-free ES modules; drop-in component `resources/js/verify-page/verity-verify.js` with `example.html`, published by `php artisan vendor:publish --tag=verity-assets`; tests with `npm test`; a record from Node with `node example/verify-js.mjs <record.json>`);
  - Python: `verifiers/python/` (clean-room, `python -m verity_ref verify|vectors|cavp|fetch`);
  - PHP: `php verifiers/php/verify.php <record.json | dir> [--no-bls]` (`src/Verifier/RecordVerifier.php`, engine classes only).
- Live end-to-end example: `php example/run-cycle.php` (publish, entries, close, a draw on a live drand round, an R2 redraw on another, verified in PHP, JS and Python).
- Commands: `verity:check`, `verity:invariants`, `verity:verify-chain`, `verity:anchor`, `verity:process-due`, `verity:seal-seeds`, `verity:extend`, `verity:randomness-report`, `verity:evidence`; `php artisan verity:…` in a host app, `vendor/bin/testbench verity:…` in the package checkout. The scheduler entries come from `Verity::schedule($schedule)`.
- Evidence scripts: `scripts/verity-evidence.sh` (and `.ps1`), `tools/verity-evidence/`, `tools/randomness/`.
