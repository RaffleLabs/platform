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

function mobileMenu() {
    const toggle = document.querySelector<HTMLButtonElement>('[data-menu-toggle]');
    const menu = document.getElementById('mobile-nav');
    toggle?.addEventListener('click', () => {
        const open = menu!.hidden;
        menu!.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    });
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
function filters() {
    document.querySelectorAll<HTMLElement>('[data-filter-root]').forEach((root) => {
        const chips = root.querySelectorAll<HTMLButtonElement>('[data-filter]');
        chips.forEach((chip) =>
            chip.addEventListener('click', () => {
                const kind = chip.dataset.filter ?? 'all';
                chips.forEach((c) => {
                    c.classList.toggle('on', c === chip);
                    c.setAttribute('aria-selected', String(c === chip));
                });
                root.querySelectorAll<HTMLElement>('[data-kinds]').forEach((item) => {
                    const show = (item.dataset.kinds ?? '').split(' ').includes(kind);
                    item.classList.toggle('is-hidden', !show);
                    if (show) {
                        item.classList.remove('in');
                        requestAnimationFrame(() => item.classList.add('in'));
                    }
                });
            }),
        );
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

/** The header turns glassy once the page scrolls. */
function stickyHeader() {
    const header = document.querySelector('.sf-header');
    if (!header) return;
    const update = () => header.classList.toggle('scrolled', window.scrollY > 8);
    update();
    window.addEventListener('scroll', update, { passive: true });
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
    stickyHeader();
    countdowns();
    quantityPickers();
    numberPickers();
    mobileMenu();
    reveal();
    liveDraw();
    copyButtons();
});
