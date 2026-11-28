# Working on RaffleLabs Platform

- **Money is integer pence.** `null` means "not decided yet" and must render as "Price coming soon", "Let’s talk" or "Quoted", never £0. Format with `App\Pricing\Money` (PHP) or `resources/js/lib/money.ts` (TS).
- **Never hard-code a price.** Read through `App\Pricing\Catalog`. It is cached, and the `Audited` trait flushes it on any plan, package or add-on change.
- **Tenant data** must use the `BelongsToOperator` trait, which adds the operator scope and stamps `operator_id`. The current operator comes from `App\Tenancy\CurrentOperator`, which is resolved from the host by `ResolveOperatorFromHost`.
- **Routing is by host** (see `config/platform.php`): app host → dashboard/admin/auth, marketing host → marketing and `/api/pricing`, any other host → a storefront.
- **Super-admin** is `users.platform_role` (owner/staff). It is not mass-assignable; use `forceFill`. Operator roles (owner/admin/staff) live on the `operator_user` pivot.
- **Seeders must not overwrite edited prices.** Use `firstOrCreate`.
- UK English in all copy, GBP, Europe/London.
- Before pushing, run: `php artisan test`, `vendor/bin/pint`, `npx tsc --noEmit`, `npm run lint`, `npm run format`.
