# RaffleLabs Platform

Pay-monthly competition websites for UK prize-competition operators, plus the done-for-you builds RaffleLabs sells upfront. One Laravel app serves:

| Host | What it is |
| --- | --- |
| `app.rafflelabs.co.uk` | Operator dashboard, sign-up, and the RaffleLabs super-admin (`/admin`) |
| `rafflelabs.co.uk` | Marketing site (phase 6) and the public pricing feed at `/api/pricing` |
| `{slug}.rafflelabs.co.uk` or the operator's own domain | That operator's storefront |

## Stack

Laravel 12 · Inertia 2 + React 19 + TypeScript · Tailwind 4 · shadcn/ui. Storefronts and the marketing site render on the server for SEO. Draws run on [Verity](https://github.com/RaffleLabs/Verity), pinned in `packages/verity`.

Each operator has its own database (competitions, customers, orders and Verity's draw records); the platform's own data (users, operators, plans) is in the central database. See `CLAUDE.md` for how the two fit together.

## Changing prices

Every price lives in the database, not in code. Sign in as a platform admin and open **Plans & add-ons** (`/admin/catalog`) to:

- set monthly plan prices and per-order fees
- edit done-for-you package prices, "was" prices, hosting and what's included
- edit or add add-ons (one-off or monthly, optional "From")
- switch whether prices include VAT

Leave a price blank if it isn't decided yet: the site shows "Price coming soon", "Let's talk" or "Quoted" instead. Every change is logged with who made it and the old and new values. The pricing page, sign-up and billing all read from the same catalogue.

## Local setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed   # also creates the demo operator's database
composer dev
php artisan schedule:work    # in another terminal: closes and draws competitions
```

Point `app.rafflelabs.test`, `rafflelabs.test` and `*.rafflelabs.test` at 127.0.0.1 (Herd/Valet do this for you). The local seed creates:

- `admin@rafflelabs.test` / `password`: RaffleLabs super-admin
- Storefront: `http://northstar.rafflelabs.test` (sign up as a customer; the site uses the test checkout)
- Marketing site: `http://rafflelabs.test` (every page lives at a URL ending in `/`, as on the old site)
- `owner@northstar.test` / `password`: owner of the demo operator at `northstar.rafflelabs.test`, with four live demo competitions (admin at `/sites/northstar`)

After pulling new operator migrations run `php artisan operators:migrate`.

## Production checklist

- MySQL or MariaDB, with `OPERATOR_DB_DRIVER=mysql`. The database user needs `CREATE` (a database per operator) and `TRIGGER` (Verity's guards); see `packages/verity/INTEGRATION.md` §1.
- `ext-gmp` on every server that runs the scheduler.
- `VERITY_BEACON=drand`, plus `VERITY_SEED_KEY`, `VERITY_OWNER_PEPPER` (back both up offline), `VERITY_ALERT_EMAILS`, `VERITY_ANCHOR_EMAILS`, `VERITY_TSA_URL`.
- `php artisan schedule:run` every minute and a queue worker (live draws).
- Deploys run `php artisan migrate --force && php artisan operators:migrate`.
- Marketing: point `rafflelabs.co.uk` and `www.rafflelabs.co.uk` at the app (set `PLATFORM_MARKETING_HOST=rafflelabs.co.uk`) and set `PLATFORM_ENQUIRIES_TO`. Remove the old site's `.htaccess` trailing-slash rules; Laravel handles them.
- Images on Bunny: create a Storage Zone (primary region UK) and a Pull Zone linked to it, then set `BUNNY_STORAGE_ZONE`, `BUNNY_STORAGE_API_KEY` (the zone's password, not the account API key), `BUNNY_STORAGE_REGION=uk` and `BUNNY_PULL_ZONE_URL` (e.g. `https://rafflelabs-media.b-cdn.net`). Run `php artisan media:copy public bunny` (add `--dry-run` first to check), then set `PLATFORM_MEDIA_DISK=bunny`. Rerun `media:copy` once afterwards to pick up anything uploaded in between.
- Operators' sites: point `*.rafflelabs.co.uk` and `sites.rafflelabs.co.uk` at the web server, and set `PLATFORM_SITE_IPS` to its public IPv4 address(es). Certificates for custom domains are issued on demand (e.g. Caddy `on_demand_tls` with `ask https://app.rafflelabs.co.uk/tls/allowed`), which only says yes to connected domains.

## Tests

```bash
php artisan test
npx tsc --noEmit && npm run lint
```

## Build plan

1. **Foundations**: multi-tenant operators, roles, super-admin, editable plans/packages/add-ons, audit log
2. **Competitions and Verity draws**: operator databases, competition admin, publishing, live and scheduled draws, winners
3. **Storefront and checkout**: themed operator sites, customer accounts, basket, test checkout and Cashflows, instant-win reveals, site credit, emails, verification and live draw pages
4. **Sign-up and site builder**: self-serve sign-up with plan choice, go-live checklist, design editor with live preview, site details and legal pages, categories, team, custom domains, per-order fee ledger
5. **Growth and reporting**: discount codes, sale prices and multi-buy bundles, refer a friend, customer spending limits and breaks, operator sales reports, platform fee reports
6. **Marketing site**: rafflelabs.co.uk rebuilt on the same URLs, title phrases and H1s (trailing `/` kept, `www` and bare URLs 301), both pricing tabs in the HTML, FAQ and Organization/Offer schema, sitemap, robots (AI crawlers welcome), `llms.txt`, enquiry forms into Admin → Enquiries, new pages for the platform, Verity and moving from RaffleX; operators' sites get their own robots and sitemap

## Marketing site content

Copy lives in `resources/content/marketing.php` (company details, FAQs, features, games, portfolio). Prices are never typed there: pages read the catalogue, so changing a package in Admin → Plans & add-ons updates the site, its schema and `llms.txt`. Portfolio screenshots go in `public/images/portfolio/{slug}.jpg`.
