# Example host application

A minimal host showing everything [INTEGRATION.md](../INTEGRATION.md) describes, running for real:

| File | What it stands for in a real site |
|---|---|
| `host/database/migrations/…_create_host_orders_table.php` | the host's own orders table (the engine never reads it) |
| `host/Checkout.php` | the checkout: an order placed, then fulfilled after payment, calling `Verity::addEntries()` in the same transaction with `host_ref` |
| `host/HostServiceProvider.php` | listeners for the engine's events (where a site emails winners and opens claims), and its own `/verify/{ref}` JSON endpoint and page |
| `run-cycle.php` | the whole lifecycle on the **live** drand network |
| `verify-js.mjs` | the browser verifier run in Node on a record file |

## The cycle

```bash
composer install
php example/run-cycle.php              # about three minutes: it waits for real drand rounds
php example/run-cycle.php --no-redraw  # skip the R2 redraw (about two minutes)
```

It boots a Laravel 12 application (made by orchestra/testbench, the package's dev dependency) with the package
and `example/host` registered, on a fresh SQLite file, with the settings a live site has (drand, the clock check
at close, its own seed key and pepper). Then:

1. **Publish** a VERITY-3 competition with three end prizes and an instant-win table; its seed commitment and planned drand round go on the audit chain.
2. **Entries**: forty host orders paid and fulfilled (each fulfilled twice, as a retried webhook would: nothing is allocated twice), one postal and one free entry; one customer plays their instant-win entries.
3. **Close** at the closing time (`verity:process-due`): drand's latest round is read from the network, the entries are frozen and hashed, a future round is committed.
4. **Draw** once that round is published: fetched from the relays, BLS-verified, the winners drawn, the seed revealed.
5. **Redraw**: the first winner is forfeited by the host; the redraw commits to another future round and is drawn from it once it's out (protocol R2).
6. **Verify**: the server re-runs everything (`DrawReverify` with BLS, `verity:invariants`), then the public record (`example/out/<ref>.json`) is verified independently by the PHP record verifier, the browser verifier (in Node) and the clean-room Python verifier.

It needs network access, PHP with ext-gmp, Node 20+ and Python 3.12+. Install `py_ecc==8.0.0` for the Python BLS
check (`pip install py_ecc==8.0.0`); without it Python reports that one check as SKIP. A successful run ends with:

```
CYCLE OK: VTY-XXXXXX drawn on live drand round 338…… and verified in PHP, JavaScript and Python.
```

`sample-output/` has the record and transcripts of one such run.
