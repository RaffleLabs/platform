# Working on RaffleLabs Platform

## Shape
- **Two kinds of database.** The central database (the default connection, `config('platform.central_connection')`) holds users, operators, plans, sessions and the queue. Every operator also has **its own database** (`App\Tenancy\OperatorDatabase`) holding its competitions, customers, orders and Verity's `verity_*` tables. Verity needs this: one audit chain and set of guards per operator (packages/verity/INTEGRATION.md §17).
- **Platform models** (`app/Models/*.php`) use `UsesCentralConnection`. **Operator models** live in `app/Models/Tenant` and use the default connection, which is the operator's database while one is active.
- **Switching:** storefront requests (`ResolveOperatorFromHost`), operator admin under `/sites/{operator}` (`EnterOperatorAdmin`) and Verity's scheduled commands (`App\Tenancy\VerityPlatform`) switch for you. In a job or command, wrap the work in `app(OperatorDatabase::class)->run($operator, fn () => …)`. Both middlewares run before route-model binding, so tenant models in URLs resolve in the right database.
- **Migrations:** central ones go in `database/migrations`; operator ones in `database/migrations/operator`, applied with `php artisan operators:migrate`. Never write to `verity_*` tables yourself.
- **Routing is by host** (see `config/platform.php`): app host → dashboard/admin/auth/operator admin, marketing host → marketing and `/api/pricing`, any other host → a storefront.

## Verity (the draw engine)
- It lives in `packages/verity`, a copy of RaffleLabs/Verity pinned to the commit in `packages/verity/.upstream-commit`. **Never edit it**: its files are fingerprinted (`SOURCE-MANIFEST.txt`) and CI checks them. To update, copy a new tagged release over it and run `scripts/check-verity.sh`.
- Publish through `App\Competitions\PublishCompetition`. Its terms (price, tickets, times, prizes) are then locked, and the host listing in `competitions` only carries presentation.
- Entries only ever go in via `Verity::addEntries` after a confirmed payment, inside the order's transaction (INTEGRATION.md §8). Show instant-win outcomes only after `Verity::play*` returns them.
- Winners reach the operator's `winners` table through `App\Listeners\RecordVerityWinner`.

## Storefront and payments
- Storefronts are server-rendered Blade (`resources/views/storefront`, components in `resources/views/components/sf`) with one stylesheet (`resources/css/storefront.css`) and a small script (`resources/js/storefront.ts`). The operator's look comes from CSS variables set by `App\Storefront\Theme`.
- Customers sign in with the `customer` guard (their accounts are in the operator's database). Owner reference for Verity: `customer:{id}` (`Customer::ownerRef()`).
- Orders: `StartCheckout` (checks Verity availability, reserves credit) → gateway `start()` → `ConfirmPayment` (server-side check) → `FulfilOrder` (Verity entries in the same transaction) or `ReleaseOrder`. Never fulfil from a browser redirect.
- Gateways implement `App\Payments\Gateway`: `test` (the built-in test checkout) and `cashflows`. Site credit only moves through `App\Customers\Wallet`.
- Customer emails go through `App\Storefront\Mailer` (from the operator's name, after commit, never breaking an order).

## Conventions
- **Money is integer pence.** `null` means "not decided yet" and must render as "Price coming soon", "Let’s talk" or "Quoted", never £0. Format with `App\Pricing\Money` (PHP) or `resources/js/lib/money.ts` (TS). Validate typed pounds with `App\Rules\Pounds`.
- **Times are stored in UTC** (`APP_TIMEZONE=UTC`) and entered and shown in UK time: `App\Support\LocalTime` (PHP), `resources/js/lib/format.ts` (TS).
- **Never hard-code a price.** Read through `App\Pricing\Catalog`. It is cached, and the `Audited` trait flushes it on any plan, package or add-on change.
- **Super-admin** is `users.platform_role` (owner/staff). It is not mass-assignable; use `forceFill`. Operator roles (owner/admin/staff) live on the `operator_user` pivot; `/sites/{operator}` routes take a minimum role (`operator.admin:admin`).
- **Seeders must not overwrite edited prices.** Use `firstOrCreate`.
- Tests that need an operator use `Tests\Concerns\WithOperators` (`makeOperator()`, `inOperator()`).
- UK English in all copy, GBP, Europe/London.
- Before pushing, run: `php artisan test`, `vendor/bin/pint`, `npx tsc --noEmit`, `npm run lint`, `npm run format`.
