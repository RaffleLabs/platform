# Going live: production runbook

Steps for the production servers, in order. Each one is done once. Settings named `LIKE_THIS` go in the app
server's environment (Forge → site → Environment). Run `php artisan config:cache` after changing them (the
deploy script does).

## 1. App server (Forge)

1. Create the server (Ubuntu, PHP 8.3+, MySQL 8). Install `php8.3-gmp` (Verity needs `ext-gmp`).
2. Create the site for `app.rafflelabs.co.uk` and add `rafflelabs.co.uk`, `www.rafflelabs.co.uk` and `sites.rafflelabs.co.uk` as aliases. Deploy from `main`.
3. Database user: give it `CREATE`, `TRIGGER` and the usual rights on `rl_op_%` as well as the central database:

   ```sql
   GRANT ALL PRIVILEGES ON `rafflelabs`.* TO 'forge'@'%';
   GRANT ALL PRIVILEGES ON `rl\_op\_%`.* TO 'forge'@'%';
   GRANT CREATE ON *.* TO 'forge'@'%';
   ```

4. Deploy script (after `composer install` and `npm ci && npm run build`):

   ```bash
   $FORGE_PHP artisan migrate --force
   $FORGE_PHP artisan operators:migrate
   $FORGE_PHP artisan config:cache && $FORGE_PHP artisan route:cache && $FORGE_PHP artisan view:cache
   $FORGE_PHP artisan queue:restart
   ```

5. Queue workers (Forge → Queue), two of them:
   - connection `database`, queue `default`, 3 processes, timeout 60. Live draws, webhooks, emails and Klaviyo/Mailchimp
     syncing run on it.
   - connection `database-long`, queue `long`, 1 process, timeout 3600. Cancelled-competition refunds and customer imports
     run on it: they can take many minutes, and this connection waits long enough before handing a job to another worker.
6. Scheduler (Forge → Scheduler): `php artisan schedule:run` every minute. It closes and draws competitions, expires
   unpaid orders, bills operators, runs the backups, sends customer emails, renews members' club memberships and
   re-syncs marketing lists.
7. **robots.txt:** Forge's nginx config has a `location = /robots.txt` block that answers before Laravel. Delete it
   (Forge → site → Edit Nginx Configuration), or the marketing site's real robots.txt never reaches Google:

   ```nginx
   # remove this block
   location = /robots.txt  { access_log off; log_not_found off; }
   ```

   Check with `curl -i https://rafflelabs.co.uk/robots.txt`: it must be `200` and list the sitemap.

8. Make this nginx site the default server (`listen 80 default_server;`) so requests passed on by the edge for any
   operator host reach Laravel.

## 2. Environment

| Setting | Value |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `PLATFORM_ROOT_DOMAIN` | `rafflelabs.co.uk` |
| `PLATFORM_APP_HOST` | `app.rafflelabs.co.uk` |
| `PLATFORM_MARKETING_HOST` | `rafflelabs.co.uk` |
| `PLATFORM_SITE_SCHEME` | `https` |
| `PLATFORM_CNAME_TARGET` | `sites.rafflelabs.co.uk` |
| `PLATFORM_SITE_IPS` | the edge server's public IPv4 |
| `TRUSTED_PROXIES` | the edge server's IP |
| `PLATFORM_NOINDEX` | `false` (staging: `true`) |
| `PLATFORM_ENQUIRIES_TO` | where website enquiries go |
| `PLATFORM_ERROR_ALERT_EMAILS` | who gets emailed when something breaks |
| `OPERATOR_DB_DRIVER` | `mysql` |
| `VERITY_BEACON` | `drand` |
| `VERITY_SEED_KEY`, `VERITY_OWNER_PEPPER` | generate once, **keep copies offline** |
| `VERITY_ALERT_EMAILS`, `VERITY_ANCHOR_EMAILS`, `VERITY_TSA_URL` | see `packages/verity/INTEGRATION.md` |
| `MAIL_MAILER`, `MAIL_FROM_ADDRESS` | e.g. Postmark, `hello@rafflelabs.co.uk` |
| `BUNNY_*`, `PLATFORM_MEDIA_DISK=bunny` | step 4 |
| `BACKUP_*` | step 5 |
| `RAFFLELABS_CASHFLOWS_*` | RaffleLabs' own Cashflows account, used to bill operators |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | push notifications: `php artisan push:keys` once, **never change them** |

## 3. Operators' websites: the edge server

Operators' sites (`{slug}.rafflelabs.co.uk` and their own domains) need an HTTPS certificate for every host, and
new domains arrive whenever an operator connects one. Forge's nginx can't issue those on demand, so a small
second server runs [Caddy](https://caddyserver.com), which does:

1. Create a small server (1 GB is plenty) and install Caddy.
2. Copy `deploy/Caddyfile` to `/etc/caddy/Caddyfile`, set `APP_SERVER` to the app server's private IP, and run
   `systemctl reload caddy`.
3. On the app server's firewall, allow port 80 from the edge only (or use the private network).
4. DNS for `rafflelabs.co.uk`:
   - `*.rafflelabs.co.uk` → A record to the edge IP
   - `sites.rafflelabs.co.uk` → A record to the edge IP
   - `app.rafflelabs.co.uk`, `rafflelabs.co.uk`, `www` → the app server (Forge issues their certificates)
5. Operators connect their own domain with a CNAME to `sites.rafflelabs.co.uk` (or an A record to
   `PLATFORM_SITE_IPS` for a bare domain). Once the dashboard says it's verified, the first visit gets its certificate.

Caddy asks `https://app.rafflelabs.co.uk/tls/allowed?domain=…` before each new certificate; the platform only says
yes for real operators' addresses and verified domains.

## 4. Images (Bunny)

1. Create a Storage Zone (primary region UK) and a Pull Zone linked to it.
2. Set `BUNNY_STORAGE_ZONE`, `BUNNY_STORAGE_API_KEY` (the zone's password), `BUNNY_STORAGE_REGION=uk`, `BUNNY_PULL_ZONE_URL`.
3. `php artisan media:copy public bunny --dry-run`, then without `--dry-run`, then set `PLATFORM_MEDIA_DISK=bunny`.

## 5. Backups

1. `php artisan backups:key` → put `BACKUP_KEY` in the environment **and in the password manager**. Without it no
   backup can be restored.
2. Create a **second** Bunny Storage Zone just for backups, with **no** pull zone (so the files can't be fetched
   from the web). Set `BACKUP_DISK=bunny_backups`, `BACKUP_BUNNY_STORAGE_ZONE`, `BACKUP_BUNNY_STORAGE_API_KEY`.
3. Run `php artisan backups:run` once by hand and check the files appear. After that it runs every night at 02:40
   and keeps 14 days (`BACKUP_KEEP_DAYS`). A failure emails `PLATFORM_ERROR_ALERT_EMAILS`.
4. Also turn on Forge's own database backups for the central database as a second copy.

**Restoring:** download `{date}/{name}.sql.gz.enc`, run `php artisan backups:decrypt file.sql.gz.enc`, then
`gunzip < file.sql.gz | mysql <database>`. Practise this once before launch.

## 6. Email

Use a transactional provider (Postmark, Amazon SES or Mailgun). Add its SPF and DKIM records for
`rafflelabs.co.uk`, and a DMARC record. Operators' customer emails are sent from the platform's address with the
operator's name, so no setup is needed per operator.

## 7. Before the first real operator

- [ ] Sign in as super-admin: you'll be asked to set up two-factor sign-in.
- [ ] Put a real sandbox payment, a refund and a declined card through Cashflows **and** DNA.
- [ ] Run a test competition end to end: publish, buy, instant win, close, draw, winner email, verify page.
- [ ] Restore last night's backup of one operator into a scratch database.
- [ ] Load test: 200 people buying in the last minute before a draw closes, on the production server.
- [ ] Error alerts: `php artisan tinker` → `report(new Exception('test'))` and check the email arrives.

## 8. Switching rafflelabs.co.uk over

1. Export the top pages and queries from Google Search Console (last 3 months).
2. Point `rafflelabs.co.uk` and `www` at the app server; remove the old host's `.htaccess` rules.
3. `php artisan platform:launch-check` must pass.
4. Submit `https://rafflelabs.co.uk/sitemap.xml` in Google Search Console and Bing Webmaster Tools.
5. Watch Search Console's Pages report daily for two weeks; fix any 404s with redirects.
