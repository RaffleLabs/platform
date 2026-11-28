# Integrating Verity into a Laravel application

This is the step-by-step for adding the engine to an existing Laravel 11, 12 or 13 site. The site keeps its own
users, payments, basket, emails, admin and pages; the engine owns competitions, entries, the draw, redraws,
instant-win tables, the drand beacon, the audit chain and the public verification record. They meet at a
small API (the `Verity` facade) and a handful of events.

Contents: [1 Requirements](#1-requirements) · [2 Install](#2-install-from-the-private-repository) ·
[3 Publish and migrate](#3-publish-config-and-migrations) · [4 Keys](#4-keys-to-generate) ·
[5 Scheduler](#5-scheduler) · [6 Owners](#6-owner-references) · [7 Publish a competition](#7-publish-a-competition) ·
[8 Checkout hooks](#8-the-hooks-in-the-checkout-and-order-flow) · [9 Instant wins](#9-instant-wins) ·
[10 Close, draw, redraw](#10-close-draw-and-redraw) · [11 Events](#11-events-to-listen-to) ·
[12 Verify page](#12-the-public-verify-page) · [13 Go-live checks](#13-go-live-checks) ·
[14 Proving which engine runs](#14-proving-the-site-runs-the-reviewed-engine) · [15 Configuration reference](#15-configuration-reference) ·
[16 What the host must never do](#16-what-the-host-must-never-do)

---

## 1. Requirements

- **Supported versions.** Laravel 11, 12 or 13 on PHP 8.2+ (Laravel 13 itself needs PHP 8.3+). CI runs
  Laravel 12 and 13 on PHP 8.3 and 8.5, each against MySQL 8.4 and SQLite.
- **ext-gmp is required**, with ext-openssl and ext-json (Composer refuses to install without them). ext-gmp
  verifies drand's BLS signatures; production refuses to draw without it.
- Database: **MySQL/MariaDB or SQLite** (the integrity guards are database triggers; on
  other drivers `verity:check` FAILs).
- **On MySQL/MariaDB, the user that runs `php artisan migrate` must be able to create triggers.** It needs the
  `TRIGGER` privilege on the database (plus the usual CREATE/ALTER/DROP/INDEX). With binary logging on (MySQL
  8.4's default: `@@log_bin = 1`) and `log_bin_trust_function_creators = 0` (also the default), MySQL lets only a
  user with `SUPER` create triggers; anyone else gets error 1419. Either:
  1. as a database administrator, `SET PERSIST log_bin_trust_function_creators = 1;` (MariaDB: `SET GLOBAL …`
     and add it to the server config; RDS/Aurora and other managed databases: set it in the parameter group), or
  2. run `php artisan migrate` as a user with `SUPER` (the site itself can then run as a less privileged user).

  Since verity-v3.0.3 the migration checks this before creating any table and stops with both fixes if the
  user can't create triggers, so nothing is left half-installed. `verity:check` has a row for it
  (`trigger_privilege`): FAIL while guards are missing, a warning when the guards are in place but this user
  couldn't reinstall them. Check the server first:
  `SELECT @@log_bin, @@log_bin_trust_function_creators, CURRENT_USER();` and `SHOW GRANTS;`.
  - If you published the migration (`vendor:publish --tag=verity-migrations`) before v3.0.3, your copy lacks the
    check: add `IntegrityGuards::assertInstallable();` as the first line of its `up()`, or publish it again.
  - If an earlier attempt (before v3.0.3) stopped at the first trigger, it left `verity_*` tables with no guards
    and no row in `migrations`, so `migrate` now fails on "table already exists". Those tables hold only the
    `verity_locks` and `verity_markers` rows the migration writes (check that `verity_competitions` and
    `verity_audit_events` are empty), so drop the twelve `verity_*` tables, apply one of the fixes above, and migrate.
- **PostgreSQL is not supported.** The package has no PostgreSQL triggers, so a PostgreSQL site runs with no
  integrity guards and `verity:check` FAILs in production. Use MySQL/MariaDB or SQLite.
- On SQLite, set the connection's `'transaction_mode' => 'IMMEDIATE'`
  (Laravel 12+, **PHP 8.4+**: on older PHP, Laravel ignores the setting and every transaction is deferred) and a `busy_timeout`: with SQLite's default deferred transactions, two fulfilments at the same
  moment can fail with "database is locked" instead of one waiting for the other (safe, nothing half-written,
  but the host must retry). `tests/Feature/ConcurrencyTest.php` runs both.
- Outbound HTTPS to the drand relays (`api.drand.sh`, `drand.cloudflare.com`, …) and, if used, the RFC 3161
  timestamp authority.
- A scheduler running `php artisan schedule:run` every minute.

## 2. Install from the private repository

The package is private on GitHub. Add the repository and require the tag the site is certified on:

```json
// composer.json of the host application
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/RaffleLabs/Verity" }
    ],
    "require": {
        "rafflelabs/verity": "^4.0"
    }
}
```

```bash
# a GitHub token with read access to the repository (a fine-grained token, Contents: read)
composer config --global github-oauth.github.com <token>     # or: composer config --auth … per project (auth.json, never committed)
composer require rafflelabs/verity:^4.0
```

Pin an exact tag in production (`"rafflelabs/verity": "4.0.0"` once tagged, or `dev-main#<commit>`):
the tag is what [section 14](#14-proving-the-site-runs-the-reviewed-engine) proves. The service provider and the
`Verity` facade are auto-discovered.

On a deploy server use `composer install --no-dev` with the same `auth.json` mechanism your CI uses for
private packages (an `COMPOSER_AUTH` environment variable works well).

## 3. Publish config and migrations

```bash
php artisan vendor:publish --tag=verity-config       # config/verity.php (optional: every setting is an env var)
php artisan vendor:publish --tag=verity-assets       # public/vendor/verity/ — the browser verifier and verify page
php artisan migrate                                  # the engine's tables (verity_*) and its database guards
```

The migrations run from the package automatically; publish them (`--tag=verity-migrations`) only if your
deploy process requires migrations in `database/migrations`. They create **only** the engine's tables
(`verity_competitions`, `verity_entry_groups`, `verity_entries`, `verity_instant_prizes`,
`verity_instant_tickets`, `verity_end_prizes`, `verity_winners`, `verity_redraws`, `verity_audit_events`,
`verity_close_witnesses`, `verity_locks`, `verity_markers`) and install the triggers
(`RaffleLabs\Verity\Support\IntegrityGuards`). Nothing references the host's tables: an entrant is an opaque
owner reference ([section 6](#6-owner-references)).

If one of your own later migrations ever rebuilds a `verity_*` table (SQLite does that for some column
changes), call `\RaffleLabs\Verity\Support\IntegrityGuards::install()` at its end.

## 4. Keys to generate

Set these **before the first competition is published**, in the environment (never the database), and keep
an offline copy of each:

```bash
php artisan verity:seal-seeds --new-key       # prints VERITY_SEED_KEY=base64:…   seals every server seed at rest
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"   # → VERITY_OWNER_PEPPER         peppers owner_hash / label_hash
```

```dotenv
VERITY_BEACON=drand
VERITY_SEED_KEY=base64:…        # without it no sealed seed can be revealed, so no draw can run: back it up
VERITY_OWNER_PEPPER=…           # never change it: every owner_hash on the public chain uses it
VERITY_TSA_URL=https://freetsa.org/tsr
VERITY_ANCHOR_EMAILS=auditor@example.org,trustee@example.net   # independent people, not the operator
VERITY_ALERT_EMAILS=ops@example.com
```

If seeds were created before `VERITY_SEED_KEY` was set, run `php artisan verity:seal-seeds` once to move
them to the new key. `.env.example` in the package lists every setting.

## 5. Scheduler

In `routes/console.php` (Laravel 11+):

```php
use Illuminate\Console\Scheduling\Schedule;
use RaffleLabs\Verity\Facades\Verity;

Verity::schedule(app(Schedule::class));
```

which registers:

| Command | When | What |
|---|---|---|
| `verity:process-due` | every minute | publish scheduled drafts, close due competitions, draw once the committed drand round is out, finish carry-overs, run scheduled redraws, alert on a stuck draw |
| `verity:verify-chain` | hourly | re-hash the audit chain, owner/label hashes, anchor rollback check |
| `verity:anchor --local` | hourly | write the chain head to the anchor log |
| `verity:anchor` | daily 03:15 | the same, emailed to `VERITY_ANCHOR_EMAILS` |
| `verity:check` | hourly | settings and code check, recorded on the chain with the engine fingerprint |
| `verity:invariants` | daily 03:30 | whole-table consistency checks, every drawn competition re-run |

Prefer your own times? Register the same commands yourself; `verity:process-due` must run every minute.

## 6. Owner references

Every entry belongs to an **owner reference**: a string the host chooses, e.g. `"user:42"`, `"guest:9f2c…"`,
`"postal:1187"`. Rules:

- It is opaque to the engine and never published. The public chain carries only
  `owner_hash = SHA-256(VERITY_OWNER_PEPPER + "|" + owner_ref)`, and the public entry list carries only the
  owner tag of the entry group (`SHA-256("owner|ORD-…")`, first 12 hex), which the host shows the customer
  on their receipt so they can find their entries in the published list.
- Use a stable, non-personal id (not an email address): it is fixed once a competition closes (guarded), and
  winners are recorded against it (`Winner::$owner_ref`).
- `max_per_person` (optional, per competition) is enforced by the engine per owner reference.

## 7. Publish a competition

```php
use RaffleLabs\Verity\Facades\Verity;

$c = Verity::publish(
    [
        'title' => 'Summer draw',
        'max_tickets' => 10_000,
        'ticket_price_pence' => 250,           // the published price (terms); payment is yours
        'closes_at' => '2026-12-31 20:00:00',   // the drand round is fixed now: the first round 60 s after this
        'max_per_person' => 100,                // optional
        'min_entries' => 2_000,                 // optional: below it at close, every entry carries into the next round (VERITY-3)
        'carry_days' => 7,                      // optional: how long that next round runs
        'ticket_allocation' => 'random',        // or 'sequential', only without instant prizes (refused with them)
        'meta' => ['image' => '…'],             // anything you want stored with it (never hashed)
    ],
    endPrizes: [                                // drawn prizes, first prize first (winner_count = how many)
        ['name' => 'First prize', 'value_pence' => 100_000],
        ['name' => 'Second prize', 'value_pence' => 25_000],
    ],
    instantPrizes: [                            // optional instant wins: the table is fixed now, from the seed
        ['name' => 'GBP 5 credit', 'quantity' => 200, 'value_pence' => 500],
    ],
);
$c->ref;          // VTY-7Q2K9C — in every hash; show it on the competition page
$c->commitment;   // SHA-256 of the secret seed, public from now on
```

Pass `live: false` (or a future `publish_at`) for a draft; it goes live with `Verity::goLive($c)` or at
`publish_at`. A published competition's terms never change (guarded). The single exception is a later closing
time with a public reason: `Verity::extend($c, $until, 'why…')` or `php artisan verity:extend`.

New competitions are always VERITY-3 in production. Instant prizes and a minimum can't be combined (a played
instant win can't be carried over).

### Ticket numbers: random, sequential or chosen (spec §9, §9.1)

`ticket_allocation` at publish: `random` (default), `sequential`, or `chosen` (entrants pick; not with instant wins).
In a `chosen` competition pass the picked numbers, one per entry, or none for a lucky dip:

```php
Verity::addEntries($c, $ownerRef, 3, ['numbers' => [7, 13, 42], 'host_ref' => $orderLineId]);
Verity::takenNumbers($c);   // the sold numbers, to grey out in your number picker
```

A number sold a moment earlier is refused ("Number 42 has just been taken: choose another."): show the message and
let the entrant pick again. Hold the picks in the basket for a few minutes if you like, but the engine only checks at
`addEntries`.

### Prize Choice (spec §21)

Publish with `'prize_choice' => true`. End prizes with the same name are one option (give two "£500 credit" for a
quantity of two). Show the options from `Verity::prizeOptions($c)` and pass the customer's ranking with the order:

```php
Verity::addEntries($c, $ownerRef, 5, ['ranking' => [2, 1, 3], 'host_ref' => $orderLineId]);   // option numbers, best first
```

Each winner, in draw order, gets the best option left in their ranking. The winner's `prize_name` and
`prize_value_pence` are set at the draw. "What people are choosing" stats come from your own orders.

### Growing prizes (spec §20)

An end prize can grow with sales: pass a `formula` instead of a fixed value.

```php
Verity::publish([...,'ticket_price_pence' => 200], [
    ['name' => 'Cash jackpot', 'formula' => ['base_pence' => 50000, 'per_entry_bp' => 1000, 'cap_pence' => 500000]], // £500 + 10% of sales, up to £5,000
]);
```

The value is fixed at the close: `min(cap, base + floor(entries × ticket price × bp / 10000))`, every entry counted at
the ticket price. Until then the record shows the base. Winners get the fixed value (`Winner::prize_value_pence`).
Showing a live running total on the site reveals your sales; that's your choice.

## 8. The hooks in the checkout and order flow

The engine has one entry point for entries. Call it **after your payment provider confirms the payment**
(webhook or server-side status call; never the browser redirect), **in the same database transaction** that
marks your order fulfilled, with your order id as `host_ref`:

```php
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Facades\Verity;

public function fulfil(Order $order): void   // your code, called from the payment webhook
{
    DB::transaction(function () use ($order) {
        $order = Order::lockForUpdate()->find($order->id);
        if ($order->fulfilled_at) {
            return;
        }
        $group = Verity::addEntries($order->competition_ref, 'user:'.$order->user_id, $order->quantity, [
            'host_ref' => 'order:'.$order->id,       // a retried webhook allocates nothing twice
            'total_pence' => $order->total_pence,     // for the record
            'ordered_at' => $order->created_at,       // committed before the close: still entered if the webhook is late
            'label' => $order->ticket_label,          // optional ticket label (≤ 64 chars), see below
        ]);
        $order->update(['fulfilled_at' => now(), 'entry_reference' => $group->reference, 'owner_tag' => $group->owner_tag]);
    });
}
```

- The engine refuses (throws `RaffleLabs\Verity\Engine\VerityException`) when the competition has closed, sold
  out, or the owner would pass `max_per_person`, and for any option other than `source`, `host_ref`, `label`,
  `ordered_at` and `total_pence` (`VerityEngine::ENTRY_OPTIONS`): there is no way to ask for a ticket number. **Check availability before you take money** and refund if
  `addEntries` refuses: entries after the close are never accepted, whatever the payment says.
- Free and postal entries are equal chances: `Verity::addEntries($c, $owner, 1, ['source' => 'free'])`,
  `Verity::addPostalEntry($c, $owner)`. Bonus entries from offers: `['source' => 'bonus']`.
- **Ticket labels** are generic strings the host attaches (a name, a code, anything shown next to a ticket).
  Under VERITY-3 one label may have several entries (`label #1`, `#2` …, `label_seq`); under VERITY-1/2, one.
  Labels are never in the draw's hash; a peppered `label_hash` is on the chain so they can't be swapped later.
- Refund **while the competition is open**: `Verity::withdrawEntries('order:'.$order->id, 'Refunded')`
  (refused once it has closed, or if any of those entries has been played). After the close a refund is
  money only: the entries stay in the frozen list and in the draw.
- Show the customer their entries: `Verity::entriesFor($c, 'user:42')` (ticket numbers, labels, owner tags,
  and the outcome of played instant-win entries only).

Ticket numbers are random unsold numbers from the CSPRNG (or in order, with `ticket_allocation = sequential`,
which `Verity::publish` refuses for a competition with instant prizes: numbered in order, the next number is
predictable, and so is who gets each instant win).

## 9. Instant wins

The outcome of every ticket number is fixed at publish (the instant-win table, committed to by the seed
commitment). Playing only reveals it, so **call the engine first, then animate**; never show an outcome the
engine didn't return:

```php
$result = Verity::play($entryId);                  // one entry: ['ticket' => 1234, 'won' => true, 'prize' => ['name' => …], 'fresh' => true, 'winner_id' => 9]
$result = Verity::playNext($c, 'user:42');         // the owner's next unplayed entry, or null
$batch  = Verity::playGroup('order:123', 100);     // "reveal all" for one order, safe to retry
```

A win records a `Winner` (type `instant`) and dispatches `InstantWinRevealed`; paying it (credit, goods,
cash, a claim with ID checks) is the host's job. Unplayed outcomes are never loaded or returned, admins
included.

### Adding instant prizes to a competition on sale (spec §17)

```php
$addition = Verity::addInstantPrizes($competition, [
    ['name' => '£50 Boost', 'quantity' => 5, 'value_pence' => 5000],
    ['name' => '£1 Boost', 'quantity' => 800, 'value_pence' => 100],
], 'Prize boost – 23 Nov 2026', 'admin:12');
// $addition->status: 'sealed' (added), or 'committed' if its drand round wasn't out within 30s (process-due seals it)
```

Only adds, never on a sold ticket, and nothing about the existing table changes. Make it idempotent on the host side
(one addition per reason/batch): Verity numbers additions 1, 2, … and refuses a second while one is open. A ticket
sold on an added number wins through `play` like any instant win, so pay it the same way.

### Boosted instant wins (spec §22)

```php
Verity::boostInstantPrizes($c, ['p1', 'p3'], multiplierBp: 20000, addPence: null,
    startsAt: null, endsAt: now()->addHours(2), reason: 'Double cash prizes this evening', by: 'admin:7');
```

Tickets bought while it runs pay the boosted value (`play` returns it, `Winner::prize_value_pence` stores it). A
boost starts no earlier than now, can't be changed or cancelled, and is listed on the verify page.

### Hunts (spec §18)

```php
// Straight after publish, before any ticket: one prize per "Mystery Bauble" in the instant table.
$hunt = Verity::createHunt($competition, 'Mystery Bauble', [
    ['name' => '£50 Cash', 'value_pence' => 5000],
    ['name' => '£10 Credit', 'value_pence' => 1000, 'meta' => ['type' => 'credit']],
    // … exactly as many as the symbol's quantity
], 'admin:12');

// A player who won a symbol picks a number on the board: only that prize is revealed.
$won = Verity::pickHuntNumber($competition, 7, $symbolTicketNumber, 'claim:381', 'admin:12');
// $won: number, ticket, prize (1 … N), name, value_pence, meta, owner_ref: pay it the host's way, once per pick

// After the close and the last claim window: publish the seed and the whole map.
Verity::revealHunt($competition);
```

The hunt seed never leaves the engine before `revealHunt` (not even to the admin): pick in the host's own transaction
and pay from the returned prize. A symbol nobody claims is not won. The record's `hunt` carries the board.

## 10. Close, draw and redraw

All automatic through `verity:process-due`: at the closing time the entries are frozen and hashed and a drand
round still in the future is committed; once it's out the round is fetched, BLS-verified and the winners drawn;
the seed is revealed. A competition with no entries is made void; one below its minimum is carried into its next
round `{ref}-C2`. Manual calls exist for operators and tests:

```php
Verity::close($c, 'A public reason of at least 15 characters');  // early: recorded as competition.closed_early first
Verity::draw($c);                                                  // throws BeaconNotReady until the round is out
```

**Live draws ("spin for the winner", spec §16.3).** For a draw on a stream with method `verity`:

```php
Verity::liveDraw($c, 'Closed live on the Friday draw stream');   // closes now, commits the next safe drand round, queues the draw
Verity::liveDrawStatus($c);   // poll from the live page: countdown (seconds_to_round), then winners [{position, ticket, owner_ref, prize}]
```

Run a queue worker so `DrawWhenReady` draws the moment the round is out (about a minute after the button). Without
one, the first `liveDrawStatus` poll after the round time draws it. Show the wheel spinning during the countdown and
stop it on the winning ticket: the animation is only presentation, the winner comes from the committed round.

**Forfeits and redraws** are decided by the host (its claim checks, ID checks, two-person approval); the engine
records and draws them. Redraws use protocol R2: the forfeit commits to a future drand round, and the
replacement is drawn from it once it's out, so nobody can know it in advance:

```php
$winner = \RaffleLabs\Verity\Models\Winner::find($id);
$redraw = Verity::redraw($winner, 'Claim not completed within 14 days', by: 'admin:7', approvedBy: 'admin:9');
// null → no redraw possible (VERITY_MAX_REDRAWS reached, or every entry has won): the prize is unawarded (draw.forfeited)
Verity::forfeit($winner, 'Terms: unclaimed prizes are not redrawn');   // forfeit with no redraw
```

`by` / `approvedBy` are your references for who decided, recorded publicly: no names or emails.

## 11. Events to listen to

The engine sends no customer email. Listen and do it yourself (all dispatched after the transaction commits):

| Event | When | Typical host action |
|---|---|---|
| `CompetitionPublished` | live (published or `goLive`) | show it |
| `CompetitionClosed` | entries frozen, round committed | "entries closed, draw at …" |
| `CompetitionCarried` / `EntriesCarried` | below its minimum / all entries moved | tell entrants their entries moved |
| `CompetitionDrawn` | drawn (or finished, instant-only) | publish results, link the verify page |
| `WinnerDrawn` (`$redraw`) | an end-draw winner recorded | notify, open the prize claim |
| `InstantWinRevealed` | an instant win played | credit/claim |
| `RedrawScheduled` | a forfeit committed to a round | "redraw at round …" |
| `PrizeForfeited` | no redraw possible | your terms (roll over, donate …) |
| `ProcessedDue` | after each `verity:process-due` | metrics |
| `AlertRaised` | an operator alert started, reminded or cleared (`kind` new, reminder, cleared, all_clear), or a one-off alert (`kind` event: a late close) | page someone |

All in `RaffleLabs\Verity\Events`.

**Operator alerts.** The engine emails `VERITY_ALERT_EMAILS` (and dispatches `AlertRaised`, `$alert` naming it)
when: the audit chain fails to re-hash (`chain`), an anchor fails or the chain was rolled back (`anchor`), a
close or redraw can't be witnessed (`close-witness`, `redraw-witness`), a closed competition is still not drawn
`VERITY_STUCK_DRAW_MINUTES` after its round (`stuck-draw`), a redraw can't run (`redraw-run`), an invariant fails (`invariants`), and **every
late close** (`late-close`, threat model G-11): closed more than 120 seconds after its closing time (the
scheduler or database was down), or with its planned drand round already public so a later one was committed.
A late close is still a fair draw on a round nobody knew, and it is public in the record; the alert is there so
someone finds out why before the result is announced. Route `AlertRaised` to your pager or chat.

## 12. The public verify page

Expose the verification record as JSON, and put the drop-in component on a page.

**Option A — the package's routes** (`VERITY_ROUTES=true`, read-only, rate limited):
`GET /verity/competitions/{ref}/verification` and `GET /verity/audit?competition={ref}`.

**Option B — your own route:**

```php
Route::get('/verify/{ref}.json', fn (string $ref) => response()->json(['data' => Verity::verification($ref)]));
```

The page (a Blade view, or `public/vendor/verity/verify-page/example.html` as a starting point):

```html
<script type="module" src="/vendor/verity/verify-page/verity-verify.js"></script>
<verity-verify src="/verify/{{ $competition->ref }}.json"></verity-verify>
```

The component downloads the record and re-runs every check **in the visitor's browser** (seed against the
commitment, instant-win table, entries hash, drand BLS signature, the draw, redraws, the audit events),
trusting nothing from the server but the data. Style it with `--verity-ok`, `--verity-bad`, `--verity-muted`,
`--verity-font`. Link it from every drawn competition. The same record can be checked offline with the Python
verifier (`verifiers/python`) or the PHP one (`php vendor/rafflelabs/verity/verifiers/php/verify.php record.json`).

What the record never shows before its time: the seed and the instant-win table hash (until drawn), the entry
list (until drawn, or carried), the entry counts (until closed).

## 13. Go-live checks

```bash
php artisan verity:check --strict        # every row ok (FAIL rows block a production deploy)
php artisan verity:invariants
php artisan verity:verify-chain
php artisan schedule:list | grep verity  # the six entries
```

- [ ] `APP_ENV=production`, `APP_DEBUG=false`.
- [ ] `VERITY_BEACON=drand`, `VERITY_BEACON_FALLBACK` off, `VERITY_DRAND_CLOCK_CHECK` on, close delay ≥ 60.
- [ ] ext-gmp loaded on every server that runs the scheduler.
- [ ] `VERITY_SEED_KEY` set, different from `APP_KEY`, offline copy kept; `verity:seal-seeds` run.
- [ ] `VERITY_OWNER_PEPPER` set and backed up.
- [ ] `VERITY_TSA_URL`, `VERITY_ANCHOR_EMAILS` (independent recipients), `VERITY_ALERT_EMAILS` set.
- [ ] Database is MySQL/MariaDB or SQLite and `verity:check` shows the guards installed.
- [ ] `verity:process-due` runs every minute (`verity:check` warns otherwise).
- [ ] Fulfilment calls `addEntries` only after a server-side payment confirmation, inside the order's transaction, with `host_ref`.
- [ ] The verify page works for a test competition drawn on staging (drawn on drand, verdict "Verified").
- [ ] **The production database starts empty of engine data**: no competition from staging, demos or tests.
  `verity:check` FAILs (row `local_draws`, threat model G-5) on any close, draw or redraw made on local
  randomness, and can't tell a real draw made on drand in a test from a live one, so promote code, never data.
- [ ] Alerts reach a person: trigger one on staging (close a test competition three minutes late) and see the
  `late-close` email arrive.
- [ ] `verity:check` says the engine matches `SOURCE-MANIFEST.txt` and its fingerprints are the reviewed tag's.
- [ ] Backups include the `verity_*` tables; a restore is followed by `verity:anchor --after-restore="…"`.

## 14. Proving the site runs the reviewed engine

`SOURCE-MANIFEST.txt` (in the package) lists the SHA-256 of every engine and draw-path file, with one
fingerprint per group, and the engine's code hashes against the upstream release. At runtime:

```bash
php artisan verity:check            # first line: Verity verity-v3.1.0 (production)  engine <sha256>  draw path <sha256>; "manifest" row
php artisan tinker --execute="dump(RaffleLabs\Verity\Facades\Verity::fingerprint());"
```

The same two fingerprints are written into every `draw.completed` and `draw.redrawn` event and every hourly
`check.run`, and into every verification record (`engine`). Anyone can compare them with the manifest at the
tag the site claims, e.g. `(cd vendor/rafflelabs/verity && sha256sum src/Engine/*.php | sha256sum)`
on Linux gives the engine fingerprint. A site whose files differ fails `verity:check` (row "manifest").

## 15. Configuration reference

Every setting is an environment variable read by `config/verity.php`:

| Variable | Default | Meaning |
|---|---|---|
| `VERITY_REF_PREFIX` | `VTY-` | prefix of competition references (part of every hash; written once) |
| `VERITY_VERIFY_URL` | `APP_URL/verify` | the verify page, quoted in anchor emails |
| `VERITY_BEACON` | `drand` | `drand` or `local` (tests/demos only; refused in production) |
| `VERITY_DRAND_URL` | `https://api.drand.sh` | shown in records as where to look a round up |
| `VERITY_DRAND_RELAYS` | four public relays | tried in turn; every round is BLS-checked |
| `VERITY_DRAND_CLOSE_DELAY` | `60` | the draw's round is the first ≥ this many seconds after the closing time (≥ 60) |
| `VERITY_DRAND_AHEAD` | `9` | a late close commits at least this far ahead |
| `VERITY_DRAND_CLOCK_CHECK` | `true` | read drand's latest round at close (REV-1); keep on |
| `VERITY_DRAND_RELAYS_AGREE` | `2` | without ext-gmp (non-production only), relays that must agree |
| `VERITY_BEACON_FALLBACK` | `false` | local fallback when drand is down (ignored in production) |
| `VERITY_SEED_KEY` | — | key sealing server seeds at rest |
| `VERITY_OWNER_PEPPER` | from `APP_KEY` | pepper for `owner_hash` / `label_hash` |
| `VERITY_ALERT_EMAILS` | — | operator alerts (also the `AlertRaised` event) |
| `VERITY_ANCHOR_EMAILS` | — | independent recipients of anchors and close/redraw witnesses |
| `VERITY_TSA_URL` | — | RFC 3161 timestamp authority for closes and redraw schedules (`verity:check` warns when empty; strongly recommended) |
| `VERITY_ANCHOR_LOG_CHECK` | on in production | compare the anchor log with the chain (rollback detection) |
| `VERITY_ANCHOR_LOG` | `storage/logs/verity-anchors.log` | where anchors are written (on a platform, `verity-anchors-{operator}.log` each) |
| `VERITY_RECORD_CACHE_SECONDS` | `86400` | cache a finished competition's verification record (the key changes with every new event, so never stale); `0` off |
| `VERITY_MAX_REDRAWS` | `3` | redraws per competition before a forfeit leaves the prize unawarded |
| `VERITY_CARRY_DAYS` | `7` | default length of a carried-over round |
| `VERITY_STUCK_DRAW_MINUTES` | `15` | alert when a closed competition isn't drawn this long after its round |
| `VERITY_ROUTES` | `false` | the package's public JSON routes |
| `VERITY_ROUTE_PREFIX` | `verity` | their prefix |

## 16. What the host must never do

- Write to `verity_*` tables directly (the guards refuse most of it; the audit chain and verifiers catch the rest).
- Enter anyone other than through `Verity::addEntries` / `addPostalEntry`, or before payment is confirmed.
- Show an instant-win outcome before `play()` returns it, or work out a redraw's winner in advance.
- Change `VERITY_SEED_KEY` or `VERITY_OWNER_PEPPER` without the documented re-seal, or lose them.
- Run production on `VERITY_BEACON=local` or without ext-gmp.
- Edit anything in `vendor/rafflelabs/verity`: the fingerprints would no longer match the reviewed tag.

A complete working host, including all of the above, is in [`example/`](example/README.md).

## 17. Running many operators on one installation (spec §19)

A platform (the RaffleLabs SaaS) runs every operator's draws from one installation, each operator in its own
database. Tell Verity how to list operators and switch between them, once, in a service provider:

```php
use RaffleLabs\Verity\Facades\Verity;
use RaffleLabs\Verity\Tenancy\ClosureTenantRunner;

Verity::useTenants(new ClosureTenantRunner(
    keys: fn () => Tenant::pluck('id')->all(),                     // every operator
    run: fn (string $key, callable $fn) => Tenant::find($key)->run($fn),   // stancl/tenancy: switch, run, switch back
    current: fn () => tenant()?->getTenantKey(),
), fn (string $key) => [                                           // that operator's verity.* settings
    'ref_prefix' => Tenant::find($key)->ref_prefix,
    'alert_recipients' => [Tenant::find($key)->ops_email],
    'verify_url' => 'https://'.Tenant::find($key)->domain.'/verify',
    'seed_key' => Tenant::find($key)->verity_seed_key,             // optional: each operator's own seed key and pepper
    'owner_pepper' => Tenant::find($key)->verity_pepper,
]);
```

Then the scheduler (section 5) is unchanged: each command runs for every operator in turn (`== operator {key}` in
the output), or for one with `--tenant=KEY`. Run migrations in every operator's database (your tenancy package's
`tenants:migrate`). In a web request, once your tenancy middleware has switched to the operator, call
`\RaffleLabs\Verity\Tenancy\Tenancy::enter($key)` to apply its settings (and `Tenancy::leave()` when switching back,
e.g. from stancl/tenancy's `TenancyInitialized` / `TenancyEnded` events). Queue a live draw from inside the operator:
`DrawWhenReady` carries its key.

Never change an operator's seed key or pepper once it has competitions: sealed seeds and owner hashes depend on
them. The drand cache is shared safely (every cached round is verified again on read).
