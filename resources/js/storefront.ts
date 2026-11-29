/**
 * Storefront behaviour, no framework: countdowns, the ticket quantity picker, the number picker, the mobile
 * menu, the instant-win reveal and the live draw. Every outcome shown comes from the server (Verity) first;
 * animations only present it.
 */

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const pence = (p: number) =>
    p > 0 && p < 100 ? `${p}p` : `£${(p / 100).toLocaleString('en-GB', { minimumFractionDigits: p % 100 ? 2 : 0, maximumFractionDigits: 2 })}`;

function countdowns() {
    const els = document.querySelectorAll<HTMLElement>('[data-countdown]');
    if (!els.length) return;
    const tick = () => {
        const now = Date.now();
        els.forEach((el) => {
            const end = Date.parse(el.dataset.countdown ?? '');
            let s = Math.max(0, Math.floor((end - now) / 1000));
            const parts = { d: Math.floor(s / 86400), h: Math.floor((s %= 86400) / 3600), m: Math.floor((s %= 3600) / 60), s: s % 60 };
            if (el.dataset.format === 'short') {
                el.textContent = end <= now ? 'Closed' : parts.d > 0 ? `${parts.d}d ${parts.h}h` : `${parts.h}h ${parts.m}m ${parts.s}s`;
                return;
            }
            if (el.dataset.format === 'long') {
                el.textContent = end <= now ? 'Closed' : parts.d > 0 ? `${parts.d}d ${parts.h}h ${parts.m}m` : `${parts.h}h ${parts.m}m ${parts.s}s`;
                return;
            }
            if (el.dataset.format === 'clock') {
                const p2 = (n: number) => String(n).padStart(2, '0');
                el.textContent = end <= now ? 'now' : `${p2(parts.d * 24 + parts.h)}:${p2(parts.m)}:${p2(parts.s)}`;
                return;
            }
            (Object.keys(parts) as (keyof typeof parts)[]).forEach((k) => {
                const slot = el.querySelector(`[data-unit="${k}"]`);
                const next = String(parts[k]).padStart(2, '0');
                if (slot && slot.textContent !== next) {
                    slot.textContent = next;
                    // Restart the little nudge each time a digit changes.
                    slot.classList.remove('tick');
                    void (slot as HTMLElement).offsetWidth;
                    slot.classList.add('tick');
                }
            });
        });
    };
    tick();
    setInterval(tick, 1000);
}

function quantityPickers() {
    document.querySelectorAll<HTMLElement>('[data-qty]').forEach((root) => {
        const input = root.querySelector<HTMLInputElement>('input[name="quantity"]')!;
        const max = Number(input.max) || 1;
        const price = Number(root.dataset.price ?? 0);
        const bundles: { quantity: number; price_pence: number }[] = JSON.parse(root.dataset.bundles || '[]');
        // Cheapest mix of bundles and single tickets (the server prices the basket the same way).
        const cost = (n: number) => {
            const best = [0];
            for (let i = 1; i <= n; i++) {
                let c = best[i - 1] + price;
                for (const b of bundles) if (b.quantity <= i) c = Math.min(c, best[i - b.quantity] + b.price_pence);
                best[i] = c;
            }
            return best[n];
        };
        const total = root.querySelector('[data-total]');
        const quick = root.querySelectorAll<HTMLButtonElement>('[data-quick]');
        const set = (n: number) => {
            input.value = String(Math.min(max, Math.max(1, Math.round(n) || 1)));
            if (total) {
                const next = pence(cost(Number(input.value)));
                if (total.textContent !== next) {
                    total.textContent = next;
                    total.classList.remove('bump');
                    void (total as HTMLElement).offsetWidth;
                    total.classList.add('bump');
                }
            }
            quick.forEach((b) => b.classList.toggle('on', Number(b.dataset.quick) === Number(input.value)));
            root.dispatchEvent(new CustomEvent('qty', { detail: Number(input.value) }));
        };
        root.querySelector('[data-step="-1"]')?.addEventListener('click', () => set(Number(input.value) - 1));
        root.querySelector('[data-step="1"]')?.addEventListener('click', () => set(Number(input.value) + 1));
        quick.forEach((b) => b.addEventListener('click', () => set(Number(b.dataset.quick))));
        root.querySelectorAll<HTMLButtonElement>('[data-add]').forEach((b) =>
            b.addEventListener('click', () => set(Number(input.value) + Number(b.dataset.add))),
        );
        const form = root.closest('form');
        root.addEventListener('qty', (e) => {
            const n = (e as CustomEvent<number>).detail;
            const word = n === 1 ? 'ticket' : 'tickets';
            form?.querySelectorAll('[data-qty-short]').forEach((el) => (el.textContent = n.toLocaleString('en-GB')));
            form?.querySelectorAll('[data-qty-word]').forEach((el) => (el.textContent = word));
            form?.querySelectorAll('[data-qty-label]').forEach((el) => (el.textContent = `${n.toLocaleString('en-GB')} ${word}`));
        });
        input.addEventListener('change', () => set(Number(input.value)));
        set(Number(input.value));
    });
}

function numberPickers() {
    document.querySelectorAll<HTMLElement>('[data-number-picker]').forEach((root) => {
        const form = root.closest('form')!;
        const qtyRoot = form.querySelector<HTMLElement>('[data-qty]');
        const qtyInput = form.querySelector<HTMLInputElement>('input[name="quantity"]')!;
        const hidden = root.querySelector<HTMLElement>('[data-picked]')!;
        const status = root.querySelector('[data-picked-status]');
        const picked = new Set<number>();
        const sync = () => {
            hidden.innerHTML = '';
            [...picked].forEach((n) => {
                const i = document.createElement('input');
                i.type = 'hidden';
                i.name = 'numbers[]';
                i.value = String(n);
                hidden.appendChild(i);
            });
            const want = Number(qtyInput.value);
            if (status) status.textContent = picked.size === 0 ? 'Lucky dip: numbers chosen for you' : `${picked.size} of ${want} picked`;
        };
        root.querySelectorAll<HTMLButtonElement>('[data-n]').forEach((b) =>
            b.addEventListener('click', () => {
                const n = Number(b.dataset.n);
                if (picked.has(n)) picked.delete(n);
                else if (picked.size < Number(qtyInput.value)) picked.add(n);
                b.classList.toggle('on', picked.has(n));
                b.setAttribute('aria-pressed', String(picked.has(n)));
                sync();
            }),
        );
        root.querySelector('[data-lucky]')?.addEventListener('click', () => {
            picked.clear();
            root.querySelectorAll('[data-n].on').forEach((b) => b.classList.remove('on'));
            sync();
        });
        qtyRoot?.addEventListener('qty', () => {
            while (picked.size > Number(qtyInput.value)) {
                const last = [...picked].pop()!;
                picked.delete(last);
                root.querySelector(`[data-n="${last}"]`)?.classList.remove('on');
            }
            sync();
        });
        sync();
    });
}

function drawer() {
    const panel = document.getElementById('drawer');
    const opener = document.querySelector<HTMLButtonElement>('[data-drawer-open]');
    if (!panel || !opener) return;
    const set = (open: boolean) => {
        panel.hidden = !open;
        opener.setAttribute('aria-expanded', String(open));
        document.documentElement.style.overflow = open ? 'hidden' : '';
    };
    opener.addEventListener('click', () => set(true));
    panel.querySelectorAll('[data-drawer-close]').forEach((el) => el.addEventListener('click', () => set(false)));
    document.addEventListener('keydown', (e) => e.key === 'Escape' && !panel.hidden && set(false));
}

interface Revealed {
    ticket: number;
    won: boolean;
    prize: { name: string; value_pence: number } | null;
}

function reveal() {
    const root = document.querySelector<HTMLElement>('[data-reveal]');
    if (!root) return;
    const allBtn = root.querySelector<HTMLButtonElement>('[data-reveal-all]');
    const nextBtn = root.querySelector<HTMLButtonElement>('[data-reveal-next]');
    const summary = root.querySelector('[data-reveal-summary]');
    // The server reveals (and records) every outcome in one go; the page then shows them in batches.
    let queue: Revealed[] | null = null;
    const shown: Revealed[] = [];
    const prizeName = (r: Revealed) => r.prize?.name ?? 'Winner';
    const tally = () => {
        const wins = shown.filter((r) => r.won);
        const left = root.querySelectorAll('.scratch:not(.open)').length;
        const won = wins.length ? `So far: ${wins.map(prizeName).join(', ')}` : 'No instant wins yet';
        if (summary)
            summary.innerHTML =
                left > 0
                    ? `${won} · <b>${left}</b> left to reveal`
                    : wins.length
                      ? `You won ${wins.length} instant ${wins.length === 1 ? 'prize' : 'prizes'}: ${wins.map(prizeName).join(', ')}. Check your email for the details.`
                      : 'No instant wins this time, but every ticket is still in the main draw.';
    };
    const burst = (tile: HTMLElement) => {
        const box = document.createElement('span');
        box.className = 'burst';
        for (let i = 0; i < 14; i++) {
            const bit = document.createElement('i');
            bit.style.setProperty('--a', `${(360 / 14) * i}deg`);
            bit.style.setProperty('--r', `${50 + Math.random() * 40}px`);
            box.appendChild(bit);
        }
        tile.appendChild(box);
        setTimeout(() => box.remove(), 1100);
    };
    const open = (batch: Revealed[]) => {
        batch.forEach((r, i) => {
            const tile = root.querySelector<HTMLElement>(`[data-ticket="${r.ticket}"]`);
            if (!tile) return;
            tile.dataset.pending = '1';
            setTimeout(() => {
                tile.querySelector('.result')!.innerHTML = r.won
                    ? `<span class="mono">#${r.ticket}</span><b class="bc">${prizeName(r)}</b>`
                    : `<span class="mono">#${r.ticket}</span><b>No win</b>`;
                tile.classList.add('open', r.won ? 'win' : 'lose');
                delete tile.dataset.pending;
                if (r.won) burst(tile);
                shown.push(r);
                tally();
            }, i * 160);
        });
    };
    const load = async (): Promise<boolean> => {
        if (queue) return true;
        [allBtn, nextBtn].forEach((b) => b && (b.disabled = true));
        const res = await fetch(root.dataset.reveal!, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
        [allBtn, nextBtn].forEach((b) => b && (b.disabled = false));
        if (!res.ok) {
            if (summary) summary.textContent = 'Something went wrong. Please try again.';
            return false;
        }
        const data: { results: Revealed[] } = await res.json();
        // Keep the page's order so the reveal runs left to right.
        const order = [...root.querySelectorAll<HTMLElement>('[data-ticket]')].map((t) => Number(t.dataset.ticket));
        queue = data.results.filter((r) => order.includes(r.ticket)).sort((a, b) => order.indexOf(a.ticket) - order.indexOf(b.ticket));
        return true;
    };
    const finish = () => {
        if (queue && queue.length === 0) {
            allBtn?.setAttribute('hidden', '');
            nextBtn?.setAttribute('hidden', '');
        }
    };
    allBtn?.addEventListener('click', async () => {
        if (!(await load())) return;
        open(queue!.splice(0));
        finish();
    });
    nextBtn?.addEventListener('click', async () => {
        if (!(await load())) return;
        open(queue!.splice(0, Number(nextBtn.dataset.revealNext) || 5));
        if (queue!.length <= 0) finish();
    });
}

interface LiveStatus {
    status: string;
    seconds_to_round: number | null;
    drawn: boolean;
    winners: { position: number; ticket: number; prize: string }[];
}

function liveDraw() {
    const root = document.querySelector<HTMLElement>('[data-live-draw]');
    if (!root) return;
    const number = root.querySelector('[data-draw-number]')!;
    const caption = root.querySelector('[data-draw-caption]')!;
    const list = root.querySelector('[data-draw-winners]');
    const max = Number(root.dataset.max || 9999);
    let spin: number | undefined;
    const spinStart = () => {
        if (spin) return;
        root.classList.add('spinning');
        spin = window.setInterval(() => (number.textContent = String(1 + Math.floor(Math.random() * max))), 70);
    };
    const poll = async () => {
        const res = await fetch(root.dataset.liveDraw!, { headers: { Accept: 'application/json' } });
        if (!res.ok) return setTimeout(poll, 5000);
        const s: LiveStatus = await res.json();
        if (s.drawn && s.winners.length) {
            clearInterval(spin);
            root.classList.remove('spinning');
            number.textContent = `#${s.winners[0].ticket}`;
            caption.textContent = `Winning ticket for ${s.winners[0].prize}`;
            if (list && s.winners.length > 1) list.innerHTML = s.winners.map((w) => `<li class="ticket won">#${w.ticket} · ${w.prize}</li>`).join('');
            return;
        }
        if (s.status === 'closed') {
            spinStart();
            caption.textContent = s.seconds_to_round ? `Drawing in ${s.seconds_to_round}s from drand round…` : 'Drawing now…';
        }
        setTimeout(poll, 2500);
    };
    poll();
}

function copyButtons() {
    document.querySelectorAll<HTMLButtonElement>('[data-copy]').forEach((b) =>
        b.addEventListener('click', async () => {
            await navigator.clipboard?.writeText(b.dataset.copy ?? '');
            const t = b.textContent;
            b.textContent = 'Copied';
            setTimeout(() => (b.textContent = t), 1500);
        }),
    );
}

/** Fade sections in as they scroll into view. */
function entrances() {
    (window as unknown as { sfReady: boolean }).sfReady = true;
    const els = document.querySelectorAll<HTMLElement>('[data-in]');
    if (!('IntersectionObserver' in window)) {
        els.forEach((el) => el.classList.add('in'));
        return;
    }
    const io = new IntersectionObserver(
        (entries) =>
            entries.forEach((e) => {
                if (e.isIntersecting) {
                    e.target.classList.add('in');
                    io.unobserve(e.target);
                }
            }),
        { rootMargin: '0px 0px -8% 0px', threshold: 0.08 },
    );
    els.forEach((el) => io.observe(el));
}

/** Filter chips on the home page ("Instant wins", "Live draws"...). */
/** Filter tiles and the sticky filter bar over a competitions grid. */
function filters() {
    document.querySelectorAll<HTMLElement>('[data-filter-root]').forEach((root) => {
        const buttons = root.querySelectorAll<HTMLButtonElement>('[data-filter]');
        const items = root.querySelectorAll<HTMLElement>('[data-kinds]');
        const empty = root.querySelector<HTMLElement>('[data-filter-empty]');
        const shown = root.querySelector('[data-shown]');
        const grid = root.querySelector<HTMLElement>('[data-cards]');
        const bar = root.querySelector<HTMLElement>('[data-filterbar]');
        const tiles = root.querySelector<HTMLElement>('[data-tiles]');
        const apply = (kind: string, fromBar: boolean) => {
            buttons.forEach((b) => {
                const on = b.dataset.filter === kind;
                b.classList.toggle('on', on);
                if (b.hasAttribute('aria-selected')) b.setAttribute('aria-selected', String(on));
            });
            let n = 0;
            items.forEach((item) => {
                const show = (item.dataset.kinds ?? '').split(' ').includes(kind);
                item.classList.toggle('is-hidden', !show);
                if (show) {
                    n++;
                    item.classList.remove('in');
                    requestAnimationFrame(() => item.classList.add('in'));
                }
            });
            if (shown) shown.textContent = String(n);
            if (empty) empty.hidden = n > 0;
            if (fromBar && grid) window.scrollTo({ top: grid.getBoundingClientRect().top + window.scrollY - 140, behavior: 'smooth' });
        };
        buttons.forEach((b) => b.addEventListener('click', () => apply(b.dataset.filter ?? 'all', !!b.closest('[data-filterbar]'))));
        // The bar appears once the tiles have scrolled away and while the grid is still on screen.
        if (bar && tiles) {
            const update = () => {
                const t = tiles.getBoundingClientRect();
                const r = root.getBoundingClientRect();
                bar.hidden = !(t.bottom < 70 && r.bottom > 260);
            };
            window.addEventListener('scroll', update, { passive: true });
            update();
        }
    });
}

/** Search box on the competitions page filters the cards as you type. */
function search() {
    const input = document.querySelector<HTMLInputElement>('[data-search]');
    const list = document.querySelector('[data-search-list]');
    if (!input || !list) return;
    const empty = document.querySelector<HTMLElement>('[data-search-empty]');
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        let shown = 0;
        list.querySelectorAll<HTMLElement>('[data-search-text]').forEach((el) => {
            const hit = !q || (el.dataset.searchText ?? '').includes(q);
            el.classList.toggle('is-hidden', !hit);
            if (hit) {
                shown++;
                el.classList.add('in');
            }
        });
        if (empty) empty.hidden = shown > 0;
    });
}

/** A thin progress line under the header as the page scrolls. */
function scrollProgress() {
    const bar = document.querySelector<HTMLElement>('[data-scroll-progress]');
    if (!bar) return;
    const update = () => {
        const max = document.documentElement.scrollHeight - window.innerHeight;
        bar.style.transform = `scaleX(${max > 0 ? Math.min(1, window.scrollY / max) : 0})`;
    };
    window.addEventListener('scroll', update, { passive: true });
    update();
}

/** Hero slider: swipe (native scroll snap), arrows, dots and optional autoplay that stops once touched. */
function sliders() {
    document.querySelectorAll<HTMLElement>('[data-slider]').forEach((root) => {
        const track = root.querySelector<HTMLElement>('[data-slider-track]')!;
        const slides = [...track.children] as HTMLElement[];
        const dots = [...root.querySelectorAll<HTMLButtonElement>('[data-slider-dots] button')];
        if (slides.length < 2) return;
        const index = () => Math.round(track.scrollLeft / track.clientWidth);
        const go = (i: number) => track.scrollTo({ left: ((i + slides.length) % slides.length) * track.clientWidth, behavior: 'smooth' });
        let timer: number | undefined;
        const stop = () => window.clearInterval(timer);
        root.querySelector('[data-slider-prev]')?.addEventListener('click', () => (stop(), go(index() - 1)));
        root.querySelector('[data-slider-next]')?.addEventListener('click', () => (stop(), go(index() + 1)));
        dots.forEach((d, i) => d.addEventListener('click', () => (stop(), go(i))));
        track.addEventListener('scroll', () => dots.forEach((d, i) => d.classList.toggle('on', i === index())), { passive: true });
        track.addEventListener('pointerdown', stop, { once: true });
        const every = Number(root.dataset.autoplay);
        if (every && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            timer = window.setInterval(() => {
                if (document.visibilityState === 'visible') go(index() + 1);
            }, every);
        }
    });
}

/** Numbers that count up when they come into view (live wins, paid out). */
function countUps() {
    const els = document.querySelectorAll<HTMLElement>('[data-count]');
    if (!els.length || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const io = new IntersectionObserver((entries) =>
        entries.forEach((e) => {
            if (!e.isIntersecting) return;
            io.unobserve(e.target);
            const el = e.target as HTMLElement;
            const target = Number(el.dataset.count);
            const done = el.textContent;
            const start = performance.now();
            const step = (t: number) => {
                const p = Math.min(1, (t - start) / 1400);
                el.textContent =
                    p < 1
                        ? `${el.dataset.prefix ?? ''}${Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('en-GB')}${el.dataset.suffix ?? ''}`
                        : done;
                if (p < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        }),
    );
    els.forEach((el) => io.observe(el));
}

/** Competition page: online / postal tabs, gallery thumbnails, share, and the sticky "Enter now" bar. */
function competitionPage() {
    const tabs = document.querySelectorAll<HTMLButtonElement>('[data-tab]');
    tabs.forEach((t) =>
        t.addEventListener('click', () => {
            tabs.forEach((o) => {
                o.classList.toggle('on', o === t);
                o.setAttribute('aria-selected', String(o === t));
            });
            document.querySelectorAll<HTMLElement>('[data-tab-panel]').forEach((p) => (p.hidden = p.dataset.tabPanel !== t.dataset.tab));
        }),
    );
    const main = document.querySelector<HTMLElement>('[data-gallery-main]');
    document.querySelectorAll<HTMLButtonElement>('[data-gallery-thumb]').forEach((b) =>
        b.addEventListener('click', () => {
            const img = main?.querySelector('img');
            if (img) img.src = b.dataset.galleryThumb ?? img.src;
            document.querySelectorAll('[data-gallery-thumb]').forEach((o) => o.classList.toggle('on', o === b));
        }),
    );
    document.querySelectorAll<HTMLButtonElement>('[data-share]').forEach((b) =>
        b.addEventListener('click', async () => {
            const data = { title: b.dataset.title ?? document.title, url: location.href.split('?')[0] };
            try {
                if (navigator.share) await navigator.share(data);
                else {
                    await navigator.clipboard.writeText(data.url);
                    b.lastChild!.textContent = 'Link copied';
                }
            } catch {
                /* the visitor closed the share sheet */
            }
        }),
    );
    const bar = document.querySelector<HTMLElement>('[data-enterbar]');
    const panel = document.getElementById('enter');
    if (bar && panel && 'IntersectionObserver' in window) {
        new IntersectionObserver(([e]) => (bar.hidden = e.isIntersecting || e.boundingClientRect.top > 0)).observe(
            panel.querySelector('form') ?? panel,
        );
    }
}

/**
 * The website builder's preview: links keep the preview going, the scroll position survives the reloads the builder
 * makes as settings change, and the builder can scroll to the section being edited.
 */
function previewMode() {
    const root = document.querySelector<HTMLElement>('[data-preview-token]');
    if (!root) return;
    const token = root.dataset.previewToken!;
    document.querySelectorAll<HTMLAnchorElement>('a[href]').forEach((a) => {
        try {
            const u = new URL(a.href);
            if (u.origin === location.origin && !u.searchParams.has('sf_preview')) {
                u.searchParams.set('sf_preview', token);
                a.href = u.toString();
            }
        } catch {
            /* not a URL */
        }
    });
    const key = `sf-preview-y:${location.pathname}`;
    try {
        const y = Number(sessionStorage.getItem(key) ?? 0);
        if (y) window.scrollTo(0, y);
        window.addEventListener('scroll', () => sessionStorage.setItem(key, String(window.scrollY)), { passive: true });
    } catch {
        /* storage is blocked in this frame */
    }
    window.addEventListener('message', (e: MessageEvent) => {
        const data = e.data as { type?: string; section?: string };
        if (data?.type === 'rl-preview-section' && data.section) {
            document.getElementById(`sec-${data.section}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
}

/**
 * The website builder's preview: the dashboard sends a logo the operator has picked but not saved yet, and every
 * logo on the page shows it. Only messages from the dashboard are accepted, and only on a preview page.
 */
function previewLogo() {
    const root = document.querySelector<HTMLElement>('[data-preview-from]');
    if (!root) return;
    const allowed = root.dataset.previewFrom ?? '';
    window.addEventListener('message', (e: MessageEvent) => {
        let host = '';
        try {
            host = new URL(e.origin).hostname;
        } catch {
            return;
        }
        const data = e.data as { type?: string; src?: string | null };
        if (host !== allowed || data?.type !== 'rl-preview-logo') return;
        const src = typeof data.src === 'string' && /^(data:image\/|blob:|https?:)/.test(data.src) ? data.src : null;
        document.querySelectorAll<HTMLAnchorElement>('a.brand').forEach((brand) => {
            if (src) {
                brand.replaceChildren(Object.assign(document.createElement('img'), { src, alt: root.dataset.siteName ?? '' }));
            }
        });
    });
    // Tell the dashboard the page is ready to receive the logo.
    window.parent?.postMessage({ type: 'rl-preview-ready' }, '*');
}

document.addEventListener('DOMContentLoaded', () => {
    previewLogo();
    entrances();
    filters();
    search();
    scrollProgress();
    sliders();
    countUps();
    competitionPage();
    previewMode();
    countdowns();
    quantityPickers();
    numberPickers();
    drawer();
    reveal();
    liveDraw();
    copyButtons();
});
