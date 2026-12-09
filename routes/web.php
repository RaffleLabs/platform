<?php

use App\Http\Controllers\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\DemoController;
use App\Http\Controllers\Admin\EnquiryController;
use App\Http\Controllers\Admin\OperatorController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\DemoBookingController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\Operator\AffiliateController;
use App\Http\Controllers\Operator\BillingController;
use App\Http\Controllers\Operator\CategoryController;
use App\Http\Controllers\Operator\CompetitionController;
use App\Http\Controllers\Operator\CustomerController;
use App\Http\Controllers\Operator\CustomerImportController;
use App\Http\Controllers\Operator\DesignController;
use App\Http\Controllers\Operator\DomainController;
use App\Http\Controllers\Operator\EmailSettingsController;
use App\Http\Controllers\Operator\IntegrationController;
use App\Http\Controllers\Operator\LiveController;
use App\Http\Controllers\Operator\LiveDrawStatusController;
use App\Http\Controllers\Operator\MembershipController;
use App\Http\Controllers\Operator\OfferController;
use App\Http\Controllers\Operator\OrderController as OperatorOrderController;
use App\Http\Controllers\Operator\PagesController;
use App\Http\Controllers\Operator\PaymentSettingsController;
use App\Http\Controllers\Operator\PostalEntryController;
use App\Http\Controllers\Operator\PushController;
use App\Http\Controllers\Operator\ReportController;
use App\Http\Controllers\Operator\SetupController;
use App\Http\Controllers\Operator\SiteController;
use App\Http\Controllers\Operator\SiteDetailsController;
use App\Http\Controllers\Operator\TeamController;
use App\Http\Controllers\Operator\TrackingSettingsController;
use App\Http\Controllers\Operator\WinnerController;
use App\Http\Controllers\Operator\WithdrawalController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\Storefront\AccountController;
use App\Http\Controllers\Storefront\AppController;
use App\Http\Controllers\Storefront\AuthController;
use App\Http\Controllers\Storefront\BasketController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\DrawController;
use App\Http\Controllers\Storefront\EngageController;
use App\Http\Controllers\Storefront\MembersController;
use App\Http\Controllers\Storefront\OrderController;
use App\Http\Controllers\Storefront\PageController;
use App\Http\Controllers\Storefront\SeoController;
use App\Http\Controllers\Storefront\UnsubscribeController;
use App\Http\Controllers\Storefront\WelcomeController;
use App\Http\Controllers\TlsController;
use App\Http\Middleware\CaptureReferral;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\MarketingTrailingSlash;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\ResolveOperatorFromHost;
use App\Storefront\InfoPages;
use App\Storefront\Presence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
| Three kinds of host share this app:
|  - the dashboard host (operators' admin + RaffleLabs super-admin)
|  - the marketing host (rafflelabs.co.uk) — public price list API for now
|  - every operator storefront ({slug}.root domain or a verified custom domain)
| Host-specific routes are registered first; storefront routes match any other host.
*/

Route::domain(config('platform.app_host'))->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

    // Self-serve sign-up (signed in users can add another site the same way).
    Route::get('get-started', [SignupController::class, 'show'])->name('signup');
    Route::get('get-started/address', [SignupController::class, 'address'])->middleware('throttle:60,1')->name('signup.address');
    Route::post('get-started', [SignupController::class, 'store'])->middleware('throttle:10,1')->name('signup.store');

    // The dashboard is private: keep it out of search engines.
    Route::get('robots.txt', fn () => response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']))->name('app.robots');

    // The web server asks this before issuing a certificate for a custom domain (on-demand TLS).
    Route::get('tls/allowed', TlsController::class)->name('tls.allowed');

    Route::middleware(['auth'])->group(function () {
        Route::get('dashboard', function () {
            $operators = request()->user()->operators()->get();
            // One site and not RaffleLabs staff: skip the picker and go straight to it.
            if ($operators->count() === 1 && ! request()->user()->platform_role) {
                return redirect('/sites/'.$operators->first()->slug);
            }

            return Inertia::render('dashboard', [
                'operators' => $operators->map(fn ($o) => [
                    'id' => $o->id,
                    'name' => $o->name,
                    'slug' => $o->slug,
                    'status' => $o->status,
                    'role' => $o->pivot->role,
                    'url' => $o->url(),
                    'colour' => $o->theme['brand'] ?? '#7c5cff',
                ])->values(),
            ]);
        })->name('dashboard');

        Route::middleware([EnsurePlatformAdmin::class, RequireTwoFactor::class])->prefix('admin')->name('admin.')->group(function () {
            Route::get('/', OverviewController::class)->name('overview');
            Route::get('catalog', [CatalogController::class, 'index'])->name('catalog');
            Route::put('catalog/plans/{plan}', [CatalogController::class, 'updatePlan'])->name('catalog.plans.update');
            Route::put('catalog/packages/{package}', [CatalogController::class, 'updatePackage'])->name('catalog.packages.update');
            Route::put('catalog/addons/{addon}', [CatalogController::class, 'updateAddon'])->name('catalog.addons.update');
            Route::post('catalog/addons', [CatalogController::class, 'storeAddon'])->name('catalog.addons.store');
            Route::put('catalog/settings', [CatalogController::class, 'updateSettings'])->name('catalog.settings.update');
            Route::get('reports', [AdminReportController::class, 'index'])->name('reports');
            Route::get('reports/fees.csv', [AdminReportController::class, 'export'])->name('reports.export');
            Route::get('billing', [AdminBillingController::class, 'index'])->name('billing');
            Route::put('billing/{invoice}', [AdminBillingController::class, 'update'])->name('billing.update');
            Route::get('demos', [DemoController::class, 'index'])->name('demos.index');
            Route::put('demos/settings', [DemoController::class, 'updateSettings'])->name('demos.settings');
            Route::put('demos/{booking}', [DemoController::class, 'update'])->name('demos.update');
            Route::get('enquiries', [EnquiryController::class, 'index'])->name('enquiries.index');
            Route::put('enquiries/{enquiry}', [EnquiryController::class, 'update'])->name('enquiries.update');
            Route::get('operators', [OperatorController::class, 'index'])->name('operators.index');
            Route::post('operators', [OperatorController::class, 'store'])->name('operators.store');
            Route::get('operators/{operator}', [OperatorController::class, 'show'])->name('operators.show');
            Route::put('operators/{operator}', [OperatorController::class, 'update'])->name('operators.update');
        });

        // An operator's own admin. EnterOperatorAdmin checks the team and switches to the operator's database.
        Route::prefix('sites/{operator}')->middleware(['operator.admin', RequireTwoFactor::class])->name('operator.')->group(function () {
            Route::get('/', [SiteController::class, 'show'])->name('overview');
            Route::get('competitions', [CompetitionController::class, 'index'])->name('competitions.index');
            Route::get('competitions/create', [CompetitionController::class, 'create'])->name('competitions.create');
            Route::post('competitions', [CompetitionController::class, 'store'])->name('competitions.store');
            Route::get('competitions/{competition}', [CompetitionController::class, 'show'])->name('competitions.show');
            Route::get('competitions/{competition}/edit', [CompetitionController::class, 'edit'])->name('competitions.edit');
            Route::post('competitions/{competition}', [CompetitionController::class, 'update'])->name('competitions.update'); // POST: the form can carry an image
            Route::delete('competitions/{competition}', [CompetitionController::class, 'destroy'])->name('competitions.destroy');
            Route::post('competitions/{competition}/duplicate', [CompetitionController::class, 'duplicate'])->name('competitions.duplicate');
            Route::get('competitions/{competition}/result.png', [CompetitionController::class, 'resultImage'])->name('competitions.result-image');
            Route::get('competitions/{competition}/live-status', LiveDrawStatusController::class)->name('competitions.live-status');

            Route::middleware('operator.admin:admin')->group(function () {
                Route::post('competitions/{competition}/publish', [CompetitionController::class, 'publish'])->name('competitions.publish');
                Route::post('competitions/{competition}/live-draw', [CompetitionController::class, 'liveDraw'])->name('competitions.live-draw');
                Route::post('competitions/{competition}/close', [CompetitionController::class, 'closeEarly'])->name('competitions.close');
                Route::post('competitions/{competition}/extend', [CompetitionController::class, 'extend'])->name('competitions.extend');
            });

            Route::get('live.json', LiveController::class)->name('live');
            Route::get('orders', [OperatorOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [OperatorOrderController::class, 'show'])->name('orders.show');
            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');

            Route::get('reports', [ReportController::class, 'index'])->name('reports');
            Route::get('setup', [SetupController::class, 'show'])->name('setup');
            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('settings/team', [TeamController::class, 'index'])->name('settings.team');

            Route::middleware('operator.admin:owner')->group(function () {
                Route::get('billing', [BillingController::class, 'show'])->name('billing');
                Route::post('billing/card', [BillingController::class, 'addCard'])->middleware('throttle:10,1')->name('billing.card');
                Route::get('billing/card', [BillingController::class, 'cardReturn'])->name('billing.card.return');
                Route::get('billing/invoices/{invoice}', [BillingController::class, 'invoice'])->whereNumber('invoice')->name('billing.invoice');
                Route::post('settings/team', [TeamController::class, 'store'])->name('settings.team.store');
                Route::put('settings/team/{user}', [TeamController::class, 'update'])->name('settings.team.update');
                Route::delete('settings/team/{user}', [TeamController::class, 'destroy'])->name('settings.team.destroy');
            });

            Route::middleware('operator.admin:admin')->group(function () {
                Route::post('setup/go-live', [SetupController::class, 'goLive'])->name('setup.go-live');
                Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
                Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
                Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
                Route::post('competitions/{competition}/archive', [CompetitionController::class, 'archive'])->name('competitions.archive');
                Route::put('winners/{winner}', [WinnerController::class, 'update'])->name('winners.update');
                Route::get('offers', [OfferController::class, 'index'])->name('offers');
                Route::post('offers/codes', [OfferController::class, 'store'])->name('offers.store');
                Route::post('offers/codes/{code}/toggle', [OfferController::class, 'toggle'])->name('offers.toggle');
                Route::delete('offers/codes/{code}', [OfferController::class, 'destroy'])->name('offers.destroy');
                Route::put('offers/referrals', [OfferController::class, 'referrals'])->name('offers.referrals');
                Route::put('offers/upsells', [OfferController::class, 'upsells'])->name('offers.upsells');
                Route::get('members', [MembershipController::class, 'index'])->name('members');
                Route::post('members/plans', [MembershipController::class, 'store'])->name('members.plans.store');
                Route::post('members/plans/{plan}/toggle', [MembershipController::class, 'toggle'])->name('members.plans.toggle');
                Route::get('notifications', [PushController::class, 'index'])->name('notifications');
                Route::post('notifications', [PushController::class, 'send'])->middleware('throttle:6,1')->name('notifications.send');
                Route::get('influencers', [AffiliateController::class, 'index'])->name('affiliates');
                Route::post('influencers', [AffiliateController::class, 'store'])->name('affiliates.store');
                Route::post('influencers/{affiliate}/toggle', [AffiliateController::class, 'toggle'])->name('affiliates.toggle');
                Route::post('influencers/{affiliate}/payouts', [AffiliateController::class, 'payout'])->name('affiliates.payout');
                Route::get('pages', [PagesController::class, 'index'])->name('pages');
                Route::post('pages/preview', [PagesController::class, 'preview'])->middleware('throttle:120,1')->name('pages.preview');
                Route::get('pages/{page}', [PagesController::class, 'edit'])->name('pages.edit');
                Route::put('pages/{page}', [PagesController::class, 'update'])->name('pages.update');
                Route::get('design', [DesignController::class, 'edit'])->name('design');
                Route::post('design', [DesignController::class, 'update']); // POST: may carry a logo
                Route::post('design/preview', [DesignController::class, 'preview'])->middleware('throttle:120,1')->name('design.preview');
                Route::post('design/media', [DesignController::class, 'media'])->middleware('throttle:30,1')->name('design.media');
                Route::get('settings/site', [SiteDetailsController::class, 'edit'])->name('settings.site');
                Route::put('settings/site', [SiteDetailsController::class, 'update']);
                Route::get('settings/domains', [DomainController::class, 'index'])->name('settings.domains');
                Route::post('settings/domains', [DomainController::class, 'store'])->name('settings.domains.store');
                Route::post('settings/domains/{domain}/verify', [DomainController::class, 'verify'])->name('settings.domains.verify');
                Route::post('settings/domains/{domain}/primary', [DomainController::class, 'primary'])->name('settings.domains.primary');
                Route::delete('settings/domains/{domain}', [DomainController::class, 'destroy'])->name('settings.domains.destroy');
                Route::post('competitions/{competition}/postal-entries', [PostalEntryController::class, 'store'])->name('competitions.postal');
                Route::post('competitions/{competition}/cancel', [CompetitionController::class, 'cancel'])->name('competitions.cancel');
                Route::get('competitions/{competition}/entries.csv', [CompetitionController::class, 'entries'])->name('competitions.entries');
                Route::post('orders/{order}/refund', [OperatorOrderController::class, 'refund'])->middleware('throttle:30,1')->name('orders.refund');
                Route::post('customers/{customer}/credit', [CustomerController::class, 'adjustCredit'])->name('customers.credit');
                Route::post('customers/{customer}/restrict', [CustomerController::class, 'restrict'])->name('customers.restrict');
                Route::post('customers/{customer}/lift', [CustomerController::class, 'lift'])->name('customers.lift');
                Route::post('customers/{customer}/notes', [CustomerController::class, 'note'])->name('customers.note');
                Route::get('withdrawals', [WithdrawalController::class, 'index'])->name('withdrawals');
                Route::put('withdrawals/settings', [WithdrawalController::class, 'settings'])->name('withdrawals.settings');
                Route::post('withdrawals/{withdrawal}/paid', [WithdrawalController::class, 'paid'])->name('withdrawals.paid');
                Route::post('withdrawals/{withdrawal}/reject', [WithdrawalController::class, 'reject'])->name('withdrawals.reject');
                Route::get('customers/import', [CustomerImportController::class, 'index'])->name('customers.import');
                Route::post('customers/import', [CustomerImportController::class, 'store'])->middleware('throttle:20,1')->name('customers.import.store');
                Route::get('customers/import/{import}', [CustomerImportController::class, 'show'])->name('customers.import.show');
                Route::post('customers/import/{import}/run', [CustomerImportController::class, 'run'])->name('customers.import.run');
                Route::get('customers-marketing.csv', [CustomerController::class, 'exportMarketing'])->name('customers.export');
                Route::get('settings/integrations', [IntegrationController::class, 'edit'])->name('settings.integrations');
                Route::post('settings/integrations', [IntegrationController::class, 'connect'])->middleware('throttle:10,1')->name('settings.integrations.connect');
                Route::delete('settings/integrations', [IntegrationController::class, 'disconnect'])->name('settings.integrations.disconnect');
                Route::post('settings/webhooks', [IntegrationController::class, 'storeWebhook'])->name('settings.webhooks.store');
                Route::delete('settings/webhooks/{webhook}', [IntegrationController::class, 'destroyWebhook'])->name('settings.webhooks.destroy');
                Route::get('settings/emails', [EmailSettingsController::class, 'edit'])->name('settings.emails');
                Route::put('settings/emails', [EmailSettingsController::class, 'update']);
                Route::get('settings/tracking', [TrackingSettingsController::class, 'edit'])->name('settings.tracking');
                Route::put('settings/tracking', [TrackingSettingsController::class, 'update']);
                Route::get('settings/payments', [PaymentSettingsController::class, 'edit'])->name('settings.payments');
                Route::put('settings/payments', [PaymentSettingsController::class, 'update']);
            });

            Route::get('winners', [WinnerController::class, 'index'])->name('winners.index');
        });
    });

    require __DIR__.'/settings.php';
    require __DIR__.'/auth.php';
});

// rafflelabs.co.uk (and www.): the marketing site. Every page keeps its existing URL, with its trailing slash.
foreach ([config('platform.marketing_host'), 'www.'.config('platform.marketing_host')] as $i => $marketingHost) {
    Route::domain($marketingHost)->middleware(MarketingTrailingSlash::class)->name($i ? 'www.' : '')->group(function () use ($i) {
        if ($i) {
            // One canonical host: www redirects to the bare domain.
            Route::get('{any?}', fn (?string $any = null) => redirect('https://'.config('platform.marketing_host').'/'.($any ? trim($any, '/').'/' : ''), 301))->where('any', '.*');

            return;
        }
        Route::get('api/pricing', PricingController::class)->name('pricing.api');
        Route::get('sitemap.xml', [MarketingController::class, 'sitemap'])->name('marketing.sitemap');
        Route::get('robots.txt', [MarketingController::class, 'robots'])->name('marketing.robots');
        Route::get('llms.txt', [MarketingController::class, 'llms'])->name('marketing.llms');
        Route::get('guides/feed.xml', [MarketingController::class, 'guidesFeed'])->name('marketing.guides.feed');
        Route::post('enquiries', [MarketingController::class, 'enquire'])->middleware('throttle:10,1')->name('marketing.enquire');
        // The games demo: an unlisted page for sending to prospective clients (not in the menu or sitemap).
        Route::get('games', [MarketingController::class, 'games'])->name('marketing.games');
        Route::get('portfolio/{slug}', [MarketingController::class, 'caseStudy'])->where('slug', '[a-z0-9-]+')->name('marketing.case-study');
        Route::post('book-a-demo', [DemoBookingController::class, 'store'])->middleware('throttle:10,1')->name('marketing.demo.book');
        Route::get('book-a-demo/booked/{token}', [DemoBookingController::class, 'booked'])->where('token', '[A-Za-z0-9]{48}')->name('marketing.demo.booked');
        Route::get('book-a-demo/booked/{token}/invite.ics', [DemoBookingController::class, 'invite'])->where('token', '[A-Za-z0-9]{48}')->name('marketing.demo.invite');
        Route::post('book-a-demo/booked/{token}/cancel', [DemoBookingController::class, 'cancel'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('marketing.demo.cancel');
        Route::get('migrate', [MarketingController::class, 'migrate'])->name('marketing.migrate');
        Route::get('migrate/{provider}', [MarketingController::class, 'migrate'])->where('provider', '[a-z0-9-]+')->name('marketing.migrate.provider');
        // Old addresses from the previous rafflelabs.co.uk: one hop straight to the right page (with its trailing slash).
        Route::get('migrate-from-rafflex', fn (Request $request) => redirect()->away($request->getSchemeAndHttpHost().'/migrate/rafflex/', 301));
        Route::get('videos/mini-games/{game}.mp4', fn (Request $request) => redirect()->away($request->getSchemeAndHttpHost().'/mini-games/', 301))
            ->where('game', 'scratch|slots|plinko|wheel');
        Route::get('docs', [DocsController::class, 'index'])->name('docs.index');
        Route::get('docs/search.json', [DocsController::class, 'search'])->name('docs.search');
        Route::get('docs/{slug}.md', [DocsController::class, 'markdown'])->where('slug', '[a-z0-9-]+')->name('docs.markdown');
        Route::get('docs/{slug}', [DocsController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('docs.show');
        Route::get('guides/{slug}', [MarketingController::class, 'guide'])->where('slug', '[a-z0-9-]+')->name('marketing.guide');
        foreach (array_keys(MarketingController::PAGES) as $page) {
            Route::get($page === '/' ? '/' : trim($page, '/'), [MarketingController::class, 'page'])->name('marketing.'.(trim($page, '/') ?: 'home'));
        }
    });
}

// Every operator's storefront: any other host ({slug}.root domain or a verified custom domain).
Route::middleware([ResolveOperatorFromHost::class, CaptureReferral::class])->name('store.')->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
    Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
    Route::get('competitions', [PageController::class, 'competitions'])->name('competitions');
    Route::get('competitions/{competition:slug}', [PageController::class, 'competition'])->name('competition');
    Route::get('winners', [PageController::class, 'winners'])->name('winners');
    Route::get('results', [PageController::class, 'results'])->name('results');
    Route::get('verify/{ref}', [DrawController::class, 'verify'])->where('ref', '[A-Za-z0-9-]+')->name('verify');
    Route::get('verify/{ref}/record.json', [DrawController::class, 'verification'])->where('ref', '[A-Za-z0-9-]+')->middleware('throttle:60,1')->name('verify.record');
    Route::get('draws/{ref}/live', [DrawController::class, 'live'])->where('ref', '[A-Za-z0-9-]+')->name('draw.live');
    Route::get('draws/{ref}/status', [DrawController::class, 'status'])->where('ref', '[A-Za-z0-9-]+')->middleware('throttle:120,1')->name('draw.status');
    Route::get('activity', [EngageController::class, 'activity'])->middleware('throttle:120,1')->name('activity');
    Route::get('presence', function (Request $request, Presence $presence) {
        $presence->seen($request->session()->getId(), '/'.ltrim((string) $request->query('p', '/'), '/'));

        return response()->noContent();
    })->middleware('throttle:30,1')->name('presence');
    Route::get('spin', [EngageController::class, 'spinPage'])->name('spin');
    Route::get('{page}', [PageController::class, 'info'])->whereIn('page', array_keys(InfoPages::PAGES))->name('info');

    Route::get('basket', [BasketController::class, 'show'])->name('basket');
    Route::post('basket', [BasketController::class, 'add'])->name('basket.add');
    Route::post('basket/discount', [BasketController::class, 'applyDiscount'])->middleware('throttle:20,1')->name('basket.discount');
    Route::delete('basket/discount', [BasketController::class, 'removeDiscount'])->name('basket.discount.remove');
    Route::post('basket/{competition}', [BasketController::class, 'update'])->whereNumber('competition')->name('basket.update');
    Route::delete('basket/{competition}', [BasketController::class, 'remove'])->whereNumber('competition')->name('basket.remove');

    // Cashflows' status notifications (no CSRF: see bootstrap/app.php). Only a prompt to check the payment.
    Route::post('payments/cashflows', [CheckoutController::class, 'cashflowsWebhook'])->middleware('throttle:120,1')->name('payments.cashflows');
    Route::post('payments/dna', [CheckoutController::class, 'dnaCallback'])->middleware('throttle:120,1')->name('payments.dna');

    Route::get('manifest.webmanifest', [AppController::class, 'manifest'])->name('app.manifest');
    Route::get('app-icon.png', [AppController::class, 'icon'])->name('app.icon');
    Route::get('sw.js', [AppController::class, 'worker'])->name('app.worker');
    Route::post('push/subscribe', [AppController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::post('push/unsubscribe', [AppController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('push.unsubscribe');
    Route::get('unsubscribe/{customer}', UnsubscribeController::class)->whereNumber('customer')->middleware('throttle:30,1')->name('unsubscribe');
    Route::post('unsubscribe/{customer}', UnsubscribeController::class)->whereNumber('customer')->middleware('throttle:30,1')->name('unsubscribe.one-click');

    Route::middleware('guest:customer')->group(function () {
        Route::get('login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('login', [AuthController::class, 'login']);
        Route::get('register', [AuthController::class, 'showRegister'])->name('register');
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::get('forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
        Route::post('forgot-password', [AuthController::class, 'sendReset'])->middleware('throttle:5,1')->name('password.email');
        Route::get('reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
        Route::post('reset-password', [AuthController::class, 'reset'])->middleware('throttle:6,1')->name('password.store');
        Route::get('welcome/{customer}', [WelcomeController::class, 'show'])->whereNumber('customer')->middleware('throttle:30,1')->name('welcome');
        Route::post('welcome/{customer}', [WelcomeController::class, 'store'])->whereNumber('customer')->middleware('throttle:10,1');
    });

    Route::get('members', [MembersController::class, 'index'])->name('members');

    Route::middleware('auth:customer')->group(function () {
        Route::post('members/{plan}/join', [MembersController::class, 'join'])->whereNumber('plan')->middleware('throttle:10,1')->name('members.join');
        Route::get('members/return', [MembersController::class, 'return'])->name('members.return');
        Route::get('members/test-pay/{membership}', [MembersController::class, 'testPay'])->whereNumber('membership')->name('members.test');
        Route::post('members/test-pay/{membership}', [MembersController::class, 'completeTestPay'])->whereNumber('membership');
        Route::get('account/membership', [MembersController::class, 'account'])->name('account.membership');
        Route::post('account/membership/cancel', [MembersController::class, 'cancel'])->name('account.membership.cancel');
        Route::post('account/membership/resume', [MembersController::class, 'resume'])->name('account.membership.resume');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout');
        Route::post('checkout', [CheckoutController::class, 'start'])->middleware('throttle:20,1')->name('checkout.start');
        Route::get('checkout/pay/{order}', [CheckoutController::class, 'pay'])->name('checkout.pay');
        Route::get('checkout/return/{order}', [CheckoutController::class, 'return'])->name('checkout.return');
        Route::get('checkout/test-payment/{order}', [CheckoutController::class, 'testPayment'])->name('checkout.test');
        Route::post('checkout/test-payment/{order}', [CheckoutController::class, 'completeTestPayment']);
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/reveal', [OrderController::class, 'reveal'])->middleware('throttle:30,1')->name('orders.reveal');
        Route::post('orders/{order}/play/{line}', [OrderController::class, 'play'])->whereNumber('line')->middleware('throttle:60,1')->name('orders.play');
        Route::get('account', [AccountController::class, 'tickets'])->name('account');
        Route::get('account/orders', [AccountController::class, 'orders'])->name('account.orders');
        Route::get('account/wallet', [AccountController::class, 'wallet'])->name('account.wallet');
        Route::get('account/details', [AccountController::class, 'details'])->name('account.details');
        Route::put('account/details', [AccountController::class, 'updateDetails'])->middleware('throttle:10,1');
        Route::get('account/limits', [AccountController::class, 'limits'])->name('account.limits');
        Route::put('account/limits', [AccountController::class, 'updateLimit']);
        Route::post('account/cash/withdraw', [AccountController::class, 'withdraw'])->middleware('throttle:6,1')->name('account.withdraw');
        Route::post('account/cash/to-credit', [AccountController::class, 'cashToCredit'])->middleware('throttle:10,1')->name('account.cash-to-credit');
        Route::post('account/break', [AccountController::class, 'takeABreak'])->name('account.break');
        Route::post('account/close', [AccountController::class, 'close'])->middleware('throttle:5,1')->name('account.close');
        Route::post('spin', [EngageController::class, 'spin'])->middleware('throttle:10,1')->name('spin.go');
    });

    // Unknown addresses on an operator's site get the site's own "page not found".
    Route::fallback(fn () => abort(404))->name('fallback');
});
