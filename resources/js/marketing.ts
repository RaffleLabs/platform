import './calculators';

/**
 * Mega menus. CSS opens them on hover and keyboard focus without any script; this adds click/tap to toggle,
 * Escape to close, closing when you click elsewhere, and keeps aria-expanded truthful.
 */
document.addEventListener('DOMContentLoaded', () => {
    const items = [...document.querySelectorAll<HTMLElement>('[data-mega]')];
    const trigger = (li: HTMLElement) => li.querySelector<HTMLButtonElement>('.mega-trigger')!;
    const set = (li: HTMLElement, open: boolean) => {
        li.classList.toggle('open', open);
        trigger(li).setAttribute('aria-expanded', String(open));
    };
    const closeAll = (except?: HTMLElement) => items.forEach((li) => li !== except && set(li, false));

    items.forEach((li) => {
        trigger(li).addEventListener('click', () => {
            const open = !li.classList.contains('open');
            closeAll(li);
            li.classList.remove('closed');
            set(li, open);
            if (!open) li.classList.add('closed');
        });
        li.addEventListener('mouseenter', () => trigger(li).setAttribute('aria-expanded', 'true'));
        li.addEventListener('mouseleave', () => {
            li.classList.remove('closed');
            set(li, false);
        });
        li.addEventListener('focusout', (e) => {
            if (li.contains(e.relatedTarget as Node)) return;
            set(li, false);
            li.classList.remove('closed');
        });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const li = items.find((i) => i.classList.contains('open') || i.matches(':hover') || i.contains(document.activeElement));
        if (!li) return;
        set(li, false);
        trigger(li).focus();
        li.classList.add('closed');
    });
    document.addEventListener('click', (e) => {
        if (!items.some((li) => li.contains(e.target as Node))) closeAll();
    });
});

/** rafflelabs.co.uk: the mobile menu and the pricing tabs. Both tabs' content is in the HTML already. */
document.addEventListener('DOMContentLoaded', () => {
    const burger = document.querySelector<HTMLButtonElement>('[data-burger]');
    const mobile = document.getElementById('mobile-menu');
    burger?.addEventListener('click', () => {
        const open = mobile!.hidden;
        mobile!.hidden = !open;
        burger.setAttribute('aria-expanded', String(open));
    });

    const tabs = document.querySelectorAll<HTMLButtonElement>('[role="tab"]');
    const show = (id: string) => {
        tabs.forEach((t) => {
            const on = t.getAttribute('aria-controls') === id;
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')!)!.hidden = !on;
        });
    };
    tabs.forEach((t) => t.addEventListener('click', () => show(t.getAttribute('aria-controls')!)));
    // Without JavaScript both tabs show one after the other; with it, "Done for you" opens first.
    if (tabs.length) show('tab-done');
    // Links to #monthly (or anything inside it) open the pay-monthly tab.
    const hash = location.hash.slice(1);
    if (hash && document.getElementById('tab-monthly')?.querySelector(`#${CSS.escape(hash)}`)) show('tab-monthly');
    if (hash === 'monthly') show('tab-monthly');
});

/**
 * Motion: sections, cards and bands ease in as they scroll into view (staggered inside grids), the hero
 * dashboard counts up, and the header firms up once the page scrolls. Nothing moves with reduced motion on.
 */
document.addEventListener('DOMContentLoaded', () => {
    (window as unknown as { mkReady: boolean }).mkReady = true;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document
        .querySelectorAll<HTMLElement>('main .sh, main .cd, main .band, main .cta-block, main .pkg, main .page-hero .w > *, main .prose > *')
        .forEach((el) => {
            if (el.closest('[data-in]') || el.hasAttribute('data-in')) return;
            el.setAttribute('data-in', '');
            const parent = el.parentElement;
            if (parent && /\b(g2|g3|g4)\b/.test(parent.className)) {
                el.style.setProperty('--d', `${Math.min([...parent.children].indexOf(el), 7) * 0.07}s`);
            }
        });

    const countUp = (el: HTMLElement) => {
        const target = Number(el.dataset.count);
        const money = el.dataset.money === '1';
        const fmt = (n: number) => (money ? `£${Math.round(n / 100).toLocaleString('en-GB')}` : Math.round(n).toLocaleString('en-GB'));
        if (reduced) return void (el.textContent = fmt(target));
        const start = performance.now();
        const step = (t: number) => {
            const p = Math.min(1, (t - start) / 1600);
            el.textContent = fmt(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
    };

    const els = document.querySelectorAll<HTMLElement>('[data-in]');
    const show = (el: Element) => {
        el.classList.add('in');
        el.querySelectorAll<HTMLElement>('[data-count]').forEach(countUp);
    };
    if (!('IntersectionObserver' in window)) {
        els.forEach(show);
    } else {
        const io = new IntersectionObserver(
            (entries) =>
                entries.forEach((e) => {
                    if (e.isIntersecting) {
                        show(e.target);
                        io.unobserve(e.target);
                    }
                }),
            { rootMargin: '0px 0px -6% 0px', threshold: 0.06 },
        );
        els.forEach((el) => io.observe(el));
    }

    const top = document.querySelector('.top');
    const onScroll = () => top?.classList.toggle('scrolled', window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
});

/**
 * Measurement. Every event goes through window.rlTrack, which keeps a list (window.rlEvents, handy for checking)
 * and passes it to the analytics provider when one is set up and allowed (config: platform.analytics). With no
 * provider, nothing is loaded and nothing leaves the browser.
 *  - Clicks: "Book a live demo click", "Start your site click", "Email click" (any link to those places).
 *  - Enquiries: "Enquiry sent: {type}" once the form has gone through (demo, contact, payments, licensing, funding).
 * Consent: 'optin' waits for "Allow statistics"; 'optout' runs until "Turn off statistics". The choice is kept
 * in the rl_stats cookie for a year, and the footer's Cookie Settings link reopens the panel.
 */
type AnalyticsConfig = { provider: 'plausible'; consent: 'optin' | 'optout'; domain?: string; script?: string };
type TrackWindow = Window & {
    rlAnalytics?: AnalyticsConfig;
    rlEvents?: { name: string; props: Record<string, string> }[];
    rlTrack?: (name: string, props?: Record<string, string>) => void;
    plausible?: ((name: string, options?: { props?: Record<string, string> }) => void) & { q?: unknown[] };
};
const tw = window as TrackWindow;
const statsChoice = (): 'on' | 'off' | null => (document.cookie.match(/(?:^|; )rl_stats=(on|off)/)?.[1] as 'on' | 'off') ?? null;
const statsAllowed = (): boolean => {
    const c = tw.rlAnalytics;
    if (!c) return false;
    return c.consent === 'optin' ? statsChoice() === 'on' : statsChoice() !== 'off';
};
let statsLoaded = false;
const loadStats = () => {
    const c = tw.rlAnalytics;
    if (!c || statsLoaded || !statsAllowed()) return;
    statsLoaded = true;
    if (c.provider === 'plausible' && c.domain && c.script) {
        tw.plausible =
            tw.plausible ||
            Object.assign(
                function (...args: unknown[]) {
                    (tw.plausible!.q = tw.plausible!.q || []).push(args);
                },
                { q: [] as unknown[] },
            );
        const s = document.createElement('script');
        s.defer = true;
        s.src = c.script;
        s.dataset.domain = c.domain;
        document.head.appendChild(s);
    }
};
tw.rlEvents = tw.rlEvents || [];
tw.rlTrack = (name, props = {}) => {
    tw.rlEvents!.push({ name, props });
    if (statsAllowed() && tw.plausible) tw.plausible(name, { props });
};

document.addEventListener('DOMContentLoaded', () => {
    loadStats();

    const panel = document.querySelector<HTMLElement>('[data-cookie-panel]');
    if (panel) {
        if (tw.rlAnalytics?.consent === 'optin' && statsChoice() === null) panel.hidden = false;
        document.querySelectorAll<HTMLElement>('[data-cookie-settings]').forEach((link) =>
            link.addEventListener('click', (e) => {
                e.preventDefault();
                panel.hidden = false;
                panel.querySelector<HTMLButtonElement>('[data-cookie-choice="on"]')?.focus();
            }),
        );
        panel.querySelectorAll<HTMLButtonElement>('[data-cookie-choice]').forEach((b) =>
            b.addEventListener('click', () => {
                const secure = location.protocol === 'https:' ? '; Secure' : '';
                document.cookie = `rl_stats=${b.dataset.cookieChoice}; Max-Age=31536000; Path=/; SameSite=Lax${secure}`;
                panel.hidden = true;
                loadStats();
            }),
        );
    }

    const sent = document.body.dataset.enquirySent;
    if (sent) tw.rlTrack!(`Enquiry sent: ${sent}`, { type: sent, page: location.pathname });

    document.addEventListener('click', (e) => {
        const a = (e.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null;
        if (!a) return;
        const page = location.pathname;
        if (a.protocol === 'mailto:') return tw.rlTrack!('Email click', { page });
        if (a.pathname === '/book-a-demo/' && a.host === location.host)
            return tw.rlTrack!('Book a live demo click', { page, text: a.innerText.trim() });
        if (a.pathname.endsWith('/get-started')) return tw.rlTrack!('Start your site click', { page, text: a.innerText.trim() });
    });
});

/**
 * Demo booking (/book-a-demo/): each step is a normal page, so it all works without JavaScript. Here, clicking a
 * day, time or month swaps the booking panel in place instead of reloading, and Back/Forward follow along.
 */
document.addEventListener('DOMContentLoaded', () => {
    if (!document.querySelector('[data-booking]')) return;
    const swap = async (url: string, push: boolean) => {
        const current = document.querySelector<HTMLElement>('[data-booking]');
        if (!current) return (location.href = url);
        current.classList.add('loading');
        try {
            const res = await fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error(String(res.status));
            const next = new DOMParser().parseFromString(await res.text(), 'text/html').querySelector('[data-booking]');
            if (!next) throw new Error('missing');
            current.replaceWith(next);
            if (push) history.pushState({ booking: true }, '', url);
            next.querySelector<HTMLElement>('[data-bk-focus]')?.focus({ preventScroll: true });
            const top = document.getElementById('book')!.getBoundingClientRect().top;
            if (top < 0) document.getElementById('book')!.scrollIntoView({ behavior: 'smooth' });
        } catch {
            location.href = url;
        }
    };
    document.addEventListener('click', (e) => {
        const a = (e.target as Element | null)?.closest?.('a[data-bk]') as HTMLAnchorElement | null;
        if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        swap(a.href, true);
    });
    window.addEventListener('popstate', () => swap(location.href, false));
});

/** "Cancel this booking": a quick confirmation without a browser dialog. */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector<HTMLFormElement>('[data-confirm-cancel]');
    const button = form?.querySelector<HTMLButtonElement>('button');
    if (!form || !button) return;
    let armed = false;
    form.addEventListener('submit', (e) => {
        if (armed) return;
        e.preventDefault();
        armed = true;
        button.textContent = 'Yes, cancel it';
        button.classList.add('btn-lime');
        button.focus();
    });
});

/** Footer link groups open and close on phones (CSS shows them all from 900px up). */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll<HTMLElement>('[data-fcol]').forEach((col) => {
        const button = col.querySelector<HTMLButtonElement>('h2 button');
        button?.addEventListener('click', () => {
            const open = col.classList.toggle('open');
            button.setAttribute('aria-expanded', String(open));
        });
    });
});

/** Long testimonials show their first few lines with a "Read more" button, so a page of reviews stays a sensible length. */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll<HTMLElement>('.tq blockquote').forEach((quote) => {
        const text = quote.querySelector('p');
        if (!text || text.scrollHeight <= text.clientHeight + 4) return;
        const more = document.createElement('button');
        more.type = 'button';
        more.className = 'tq-more';
        more.textContent = 'Read more';
        more.setAttribute('aria-expanded', 'false');
        more.addEventListener('click', () => {
            const open = quote.classList.toggle('open');
            more.textContent = open ? 'Show less' : 'Read more';
            more.setAttribute('aria-expanded', String(open));
        });
        quote.after(more);
    });
});

/*
 * Game clips (components/mk/game.blade.php) play like GIFs: only while on screen, so a page of them stays light.
 * Anyone who prefers reduced motion keeps the still.
 */
const clips = document.querySelectorAll<HTMLVideoElement>('video[data-clip]');
if (clips.length && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const seen = new IntersectionObserver(
        (entries) => {
            for (const e of entries) {
                const v = e.target as HTMLVideoElement;
                if (e.isIntersecting) {
                    if (v.preload === 'none') v.preload = 'auto';
                    void v.play().catch(() => undefined);
                } else {
                    v.pause();
                }
            }
        },
        { rootMargin: '200px 0px' },
    );
    clips.forEach((v) => seen.observe(v));
}

/*
 * Help docs (/docs/): fold the page list away on phones, search every page from the box (press / to jump to it),
 * and "Copy page" puts the page's Markdown on the clipboard.
 */
const docsNav = document.querySelector<HTMLDetailsElement>('[data-docs-nav][data-fold]');
if (docsNav && window.matchMedia('(max-width: 999px)').matches) docsNav.open = false;

type DocHit = { s: string; t: string; c: string; h: string[]; x: string };
const docsBox = document.querySelector<HTMLElement>('[data-docs-search]');
if (docsBox) {
    const input = docsBox.querySelector<HTMLInputElement>('[data-docs-q]')!;
    const list = docsBox.querySelector<HTMLUListElement>('[data-docs-results]')!;
    let index: DocHit[] | null = null;
    let active = -1;
    const load = async () => (index ??= (await (await fetch('/docs/search.json')).json()) as DocHit[]);
    const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);
    const score = (d: DocHit, words: string[]) => {
        let total = 0;
        for (const w of words) {
            const t = d.t.toLowerCase().includes(w) ? 10 : 0;
            const h = d.h.some((x) => x.toLowerCase().includes(w)) ? 5 : 0;
            const c = d.c.toLowerCase().includes(w) ? 3 : 0;
            const x = d.x.toLowerCase().includes(w) ? 1 : 0;
            if (!(t || h || c || x)) return 0;
            total += t + h + c + x;
        }
        return total;
    };
    const show = async () => {
        const q = input.value.trim().toLowerCase();
        if (q.length < 2) {
            list.hidden = true;
            return;
        }
        const words = q.split(/\s+/).filter(Boolean);
        const hits = (await load())
            .map((d) => ({ d, n: score(d, words) }))
            .filter((r) => r.n > 0)
            .sort((a, b) => b.n - a.n)
            .slice(0, 8);
        active = -1;
        list.innerHTML = hits.length
            ? hits.map(({ d }) => `<li><a href="/docs/${d.s}/">${esc(d.t)}<small>${esc(d.c)}</small></a></li>`).join('')
            : '<li class="none">No pages match. Try another word.</li>';
        list.hidden = false;
    };
    input.addEventListener('input', () => void show());
    input.addEventListener('focus', () => void load());
    input.addEventListener('keydown', (e) => {
        const links = [...list.querySelectorAll<HTMLAnchorElement>('a')];
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            active = Math.max(0, Math.min(links.length - 1, active + (e.key === 'ArrowDown' ? 1 : -1)));
            links.forEach((a, i) => a.setAttribute('aria-selected', String(i === active)));
        } else if (e.key === 'Enter' && links.length) {
            e.preventDefault();
            window.location.href = (links[active] ?? links[0]!).href;
        } else if (e.key === 'Escape') {
            list.hidden = true;
        }
    });
    document.addEventListener('click', (e) => {
        if (!docsBox.contains(e.target as Node)) list.hidden = true;
    });
    document.addEventListener('keydown', (e) => {
        const t = e.target as HTMLElement;
        if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(t.tagName) && !t.isContentEditable) {
            e.preventDefault();
            input.focus();
        }
    });
}

document.querySelectorAll<HTMLButtonElement>('[data-docs-copy]').forEach((btn) =>
    btn.addEventListener('click', async () => {
        try {
            const md = await (await fetch(btn.dataset.docsCopy!)).text();
            await navigator.clipboard.writeText(md);
            btn.textContent = 'Copied';
        } catch {
            btn.textContent = 'Couldn’t copy';
        }
        setTimeout(() => (btn.textContent = 'Copy page'), 2000);
    }),
);
