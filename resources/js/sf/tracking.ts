/**
 * Analytics and ad pixels (Meta, Google Analytics 4, Google Tag Manager, TikTok), loaded only after the visitor
 * accepts cookies. The operator only gives IDs (checked on the server); the loader code is ours. Events sent:
 * page views, competitions viewed, tickets added to the basket and purchases (once per order, with value).
 */

type Config = { meta_pixel?: string; ga4?: string; gtm?: string; tiktok?: string };
type Item = { id: string; name: string; price: number; quantity?: number };

const KEY = 'sf_consent';
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const w = window as any;

const choice = (): 'yes' | 'no' | null => {
    const m = document.cookie.match(/(?:^|; )sf_consent=(yes|no)/);
    return (m?.[1] as 'yes' | 'no') ?? null;
};

const script = (src: string) => {
    const s = document.createElement('script');
    s.async = true;
    s.src = src;
    document.head.appendChild(s);
};

function load(c: Config) {
    if (c.gtm) {
        w.dataLayer = w.dataLayer || [];
        w.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
        script(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(c.gtm)}`);
    }
    if (c.ga4) {
        w.dataLayer = w.dataLayer || [];
        w.gtag = function () {
            // eslint-disable-next-line prefer-rest-params
            w.dataLayer.push(arguments);
        };
        w.gtag('js', new Date());
        w.gtag('config', c.ga4);
        script(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(c.ga4)}`);
    }
    if (c.meta_pixel) {
        const f = (w.fbq = function (...args: unknown[]) {
            // eslint-disable-next-line @typescript-eslint/no-unused-expressions
            f.callMethod ? f.callMethod(...args) : f.queue.push(args);
        } as unknown as {
            (...a: unknown[]): void;
            callMethod?: (...a: unknown[]) => void;
            queue: unknown[];
            loaded: boolean;
            version: string;
            push: unknown;
        });
        if (!w._fbq) w._fbq = f;
        f.push = f;
        f.loaded = true;
        f.version = '2.0';
        f.queue = [];
        script('https://connect.facebook.net/en_US/fbevents.js');
        w.fbq('init', c.meta_pixel);
        w.fbq('track', 'PageView');
    }
    if (c.tiktok) {
        const ttq: unknown[] & { load?: unknown; page?: unknown; track?: unknown } = (w.ttq = w.ttq || []);
        const methods = ['page', 'track', 'identify'];
        methods.forEach((m) => ((ttq as unknown as Record<string, unknown>)[m] = (...a: unknown[]) => ttq.push([m, ...a])));
        script(`https://analytics.tiktok.com/i18n/pixel/events.js?sdkid=${encodeURIComponent(c.tiktok)}&lib=ttq`);
        w.ttq.page();
    }
    events(c);
}

function send(c: Config, kind: 'view' | 'add' | 'purchase', items: Item[], extra: { value?: number; id?: string } = {}) {
    const value = extra.value ?? items.reduce((t, i) => t + i.price * (i.quantity ?? 1), 0);
    const ga = { currency: 'GBP', value, items: items.map((i) => ({ item_id: i.id, item_name: i.name, price: i.price, quantity: i.quantity ?? 1 })) };
    if (c.ga4 && w.gtag)
        w.gtag(
            'event',
            { view: 'view_item', add: 'add_to_cart', purchase: 'purchase' }[kind],
            kind === 'purchase' ? { ...ga, transaction_id: extra.id } : ga,
        );
    if (c.gtm && w.dataLayer)
        w.dataLayer.push({
            event: { view: 'view_item', add: 'add_to_cart', purchase: 'purchase' }[kind],
            ecommerce: kind === 'purchase' ? { ...ga, transaction_id: extra.id } : ga,
        });
    if (c.meta_pixel && w.fbq)
        w.fbq(
            'track',
            { view: 'ViewContent', add: 'AddToCart', purchase: 'Purchase' }[kind],
            {
                currency: 'GBP',
                value,
                content_type: 'product',
                content_ids: items.map((i) => i.id),
            },
            kind === 'purchase' && extra.id ? { eventID: extra.id } : undefined,
        );
    if (c.tiktok && w.ttq)
        w.ttq.track({ view: 'ViewContent', add: 'AddToCart', purchase: 'CompletePayment' }[kind], {
            currency: 'GBP',
            value,
            contents: items.map((i) => ({ content_id: i.id, content_name: i.name, quantity: i.quantity ?? 1, price: i.price })),
        });
}

function events(c: Config) {
    const view = document.querySelector<HTMLElement>('[data-track-view]');
    if (view) send(c, 'view', [JSON.parse(view.dataset.trackView!)]);
    document.querySelectorAll<HTMLFormElement>('form[data-track-add]').forEach((form) =>
        form.addEventListener('submit', () => {
            const item: Item = JSON.parse(form.dataset.trackAdd!);
            item.quantity = Number(new FormData(form).get('quantity')) || 1;
            send(c, 'add', [item]);
        }),
    );
    const bought = document.querySelector<HTMLElement>('[data-track-purchase]');
    if (bought) {
        const p: { id: string; value: number; items: Item[] } = JSON.parse(bought.dataset.trackPurchase!);
        const sentKey = `sf-purchase-${p.id}`;
        let sent = false;
        try {
            sent = localStorage.getItem(sentKey) === '1';
            localStorage.setItem(sentKey, '1');
        } catch {
            /* private mode: may send twice on reload, ad platforms de-duplicate by order ID */
        }
        if (!sent) send(c, 'purchase', p.items, { value: p.value, id: p.id });
    }
}

export function tracking() {
    const el = document.getElementById('sf-tracking');
    const banner = document.querySelector<HTMLElement>('[data-consent]');
    if (!el || !banner) return;
    const config: Config = JSON.parse(el.textContent || '{}');
    const decide = (c: 'yes' | 'no') => {
        document.cookie = `${KEY}=${c}; path=/; max-age=${60 * 60 * 24 * 180}; SameSite=Lax`;
        banner.hidden = true;
        if (c === 'yes') load(config);
        else if (w.fbq || w.gtag || w.ttq) location.reload(); // withdrawing consent: reload without the trackers
    };
    banner
        .querySelectorAll<HTMLButtonElement>('[data-consent-choice]')
        .forEach((b) => b.addEventListener('click', () => decide(b.dataset.consentChoice as 'yes' | 'no')));
    document.querySelectorAll('[data-consent-open]').forEach((b) => b.addEventListener('click', () => (banner.hidden = false)));
    const c = choice();
    if (c === 'yes') load(config);
    else if (c === null) banner.hidden = false;
}
