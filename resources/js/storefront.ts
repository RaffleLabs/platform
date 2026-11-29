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
                if (slot) slot.textContent = String(parts[k]).padStart(2, '0');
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
            if (total) total.textContent = pence(cost(Number(input.value)));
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
    const button = root.querySelector<HTMLButtonElement>('[data-reveal-all]');
    const summary = root.querySelector('[data-reveal-summary]');
    const open = (results: Revealed[]) => {
        let wins = 0;
        results.forEach((r, i) => {
            const tile = root.querySelector<HTMLElement>(`[data-ticket="${r.ticket}"]`);
            if (!tile) return;
            setTimeout(() => {
                tile.querySelector('.result')!.innerHTML = r.won
                    ? `<span class="mu" style="font-size:11px">#${r.ticket}</span><b class="bc">${r.prize?.name ?? 'Winner'}</b>`
                    : `<span class="mu" style="font-size:11px">#${r.ticket}</span><b>No win</b>`;
                tile.classList.add('open');
                if (r.won) tile.classList.add('win');
            }, i * 140);
            if (r.won) wins++;
        });
        setTimeout(
            () => {
                if (summary)
                    summary.textContent = wins
                        ? `You won ${wins} instant ${wins === 1 ? 'prize' : 'prizes'}! Check your email for the details.`
                        : 'No instant wins this time, but every ticket is still in the main draw.';
            },
            results.length * 140 + 400,
        );
    };
    button?.addEventListener('click', async () => {
        button.disabled = true;
        button.textContent = 'Revealing…';
        const res = await fetch(root.dataset.reveal!, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
        if (!res.ok) {
            button.disabled = false;
            button.textContent = 'Try again';
            return;
        }
        const data: { results: Revealed[] } = await res.json();
        open(data.results);
        button.hidden = true;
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

document.addEventListener('DOMContentLoaded', () => {
    countdowns();
    quantityPickers();
    numberPickers();
    mobileMenu();
    reveal();
    liveDraw();
    copyButtons();
});
