import { buzz, confetti, motionOn } from './fx';

/**
 * The instant-win reveal on the order page, in the style the operator chose: tiles (flip), scratch cards, a prize
 * wheel or a slot machine. Every result comes from the server first (Verity decided it when the order was paid);
 * the games only present it, so nothing here can change an outcome.
 */

interface Revealed {
    ticket: number;
    won: boolean;
    prize: { name: string; value_pence: number } | null;
}

type Style = 'tiles' | 'scratch' | 'wheel' | 'slots';

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const prizeName = (r: Revealed) => r.prize?.name ?? 'Winner';
const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));

export function reveal() {
    const root = document.querySelector<HTMLElement>('[data-reveal]');
    if (!root) return;
    const style = (document.querySelector<HTMLElement>('.sf')?.dataset.revealStyle ?? 'tiles') as Style;
    const allBtn = root.querySelector<HTMLButtonElement>('[data-reveal-all]');
    const nextBtn = root.querySelector<HTMLButtonElement>('[data-reveal-next]');
    const summary = root.querySelector('[data-reveal-summary]');
    let results: Map<number, Revealed> | null = null;
    let order: number[] = [];
    const shown = new Set<number>();
    let busy = false;

    const tally = () => {
        const done = order.filter((t) => shown.has(t)).map((t) => results!.get(t)!);
        const wins = done.filter((r) => r.won);
        const left = order.length - done.length;
        const won = wins.length ? `So far: ${wins.map(prizeName).join(', ')}` : 'No instant wins yet';
        if (!summary) return;
        summary.innerHTML =
            left > 0
                ? `${won} · <b>${left}</b> left to reveal`
                : wins.length
                  ? `You won ${wins.length} instant ${wins.length === 1 ? 'prize' : 'prizes'}: ${wins.map(prizeName).join(', ')}. Check your email for the details.`
                  : 'No instant wins this time, but every ticket is still in the main draw.';
        if (left === 0) {
            allBtn?.setAttribute('hidden', '');
            nextBtn?.setAttribute('hidden', '');
            root.querySelector('[data-game-go]')?.setAttribute('hidden', '');
        }
    };

    const load = async (): Promise<boolean> => {
        if (results) return true;
        [allBtn, nextBtn].forEach((b) => b && (b.disabled = true));
        const res = await fetch(root.dataset.reveal!, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } }).catch(
            () => null,
        );
        [allBtn, nextBtn].forEach((b) => b && (b.disabled = false));
        if (!res?.ok) {
            if (summary) summary.textContent = 'Something went wrong. Please try again.';
            return false;
        }
        const data: { results: Revealed[] } = await res.json();
        results = new Map(data.results.map((r) => [r.ticket, r]));
        order = [...root.querySelectorAll<HTMLElement>('[data-ticket]')].map((t) => Number(t.dataset.ticket)).filter((t) => results!.has(t));
        return true;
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

    /** Shows one ticket's result on its tile. */
    const openTile = (ticket: number, celebrate = true) => {
        const r = results?.get(ticket);
        const tile = root.querySelector<HTMLElement>(`[data-ticket="${ticket}"]`);
        if (!r || !tile || shown.has(ticket)) return;
        shown.add(ticket);
        tile.querySelector('.result')!.innerHTML = r.won
            ? `<span class="mono">#${r.ticket}</span><b class="bc">${escapeHtml(prizeName(r))}</b>`
            : `<span class="mono">#${r.ticket}</span><b>No win</b>`;
        tile.classList.add('open', r.won ? 'win' : 'lose');
        tile.querySelector('canvas')?.remove();
        if (r.won && celebrate) {
            burst(tile);
            const box = tile.getBoundingClientRect();
            confetti({ count: 120, from: { x: box.left + box.width / 2, y: box.top + box.height / 2 } });
            buzz([40, 60, 40]);
        }
        tally();
    };

    const openMany = (tickets: number[]) => tickets.forEach((t, i) => setTimeout(() => openTile(t, tickets.length < 12 || i === 0), i * 140));
    const pending = () => order.filter((t) => !shown.has(t));

    allBtn?.addEventListener('click', async () => {
        if (busy || !(await load())) return;
        openMany(pending());
    });
    nextBtn?.addEventListener('click', async () => {
        if (busy || !(await load())) return;
        openMany(pending().slice(0, Number(nextBtn.dataset.revealNext) || 5));
    });

    if (style === 'scratch') scratchCards(root, load, openTile);
    if (style === 'wheel' || style === 'slots') {
        const stage = style === 'wheel' ? wheelStage() : slotStage();
        root.querySelector('.reveal-grid')?.before(stage.el);
        const go = stage.el.querySelector<HTMLButtonElement>('[data-game-go]')!;
        go.addEventListener('click', async () => {
            if (busy || !(await load())) return;
            const next = pending()[0];
            if (next === undefined) return;
            busy = true;
            go.disabled = true;
            await stage.play(results!.get(next)!);
            openTile(next);
            busy = false;
            go.disabled = false;
            go.textContent = pending().length ? `${style === 'wheel' ? 'Spin' : 'Pull'} for ticket #${pending()[0]}` : 'All revealed';
        });
        go.textContent = `${style === 'wheel' ? 'Spin' : 'Pull'} for ticket #${root.querySelector<HTMLElement>('[data-ticket]')?.dataset.ticket ?? ''}`;
    }
}

/** Scratch cards: a foil layer on each tile that wipes away under a finger or the mouse. */
function scratchCards(root: HTMLElement, load: () => Promise<boolean>, open: (t: number) => void) {
    const foil =
        getComputedStyle(document.querySelector('.sf') ?? document.body)
            .getPropertyValue('--b')
            .trim() || '#7c5cff';
    root.querySelectorAll<HTMLElement>('.scratch[data-ticket]').forEach((tile) => {
        tile.classList.add('is-scratch');
        const canvas = document.createElement('canvas');
        canvas.className = 'scratch-foil';
        canvas.setAttribute('aria-label', `Scratch ticket #${tile.dataset.ticket}`);
        tile.appendChild(canvas);
        const ctx = canvas.getContext('2d')!;
        const size = () => {
            const r = tile.getBoundingClientRect();
            const dpr = Math.min(2, devicePixelRatio || 1);
            canvas.width = r.width * dpr;
            canvas.height = r.height * dpr;
            const g = ctx.createLinearGradient(0, 0, canvas.width, canvas.height);
            g.addColorStop(0, '#d9dbe0');
            g.addColorStop(0.45, '#f6f7f9');
            g.addColorStop(0.55, '#c3c6cd');
            g.addColorStop(1, '#e8e9ec');
            ctx.globalCompositeOperation = 'source-over';
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.fillStyle = foil;
            ctx.globalAlpha = 0.9;
            ctx.font = `800 ${13 * dpr}px system-ui, sans-serif`;
            ctx.textAlign = 'center';
            ctx.fillText(`#${tile.dataset.ticket}`, canvas.width / 2, canvas.height / 2 - 6 * dpr);
            ctx.font = `700 ${10 * dpr}px system-ui, sans-serif`;
            ctx.fillText('SCRATCH', canvas.width / 2, canvas.height / 2 + 12 * dpr);
            ctx.globalAlpha = 1;
        };
        size();
        let down = false;
        let ready = false;
        let checks = 0;
        const scratch = (e: PointerEvent) => {
            const r = canvas.getBoundingClientRect();
            const k = canvas.width / r.width;
            ctx.globalCompositeOperation = 'destination-out';
            ctx.beginPath();
            ctx.arc((e.clientX - r.left) * k, (e.clientY - r.top) * k, 16 * k, 0, Math.PI * 2);
            ctx.fill();
            if (++checks % 6 === 0 && cleared() > 0.45) open(Number(tile.dataset.ticket));
        };
        const cleared = () => {
            const d = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
            let clear = 0;
            for (let i = 3; i < d.length; i += 64) if (d[i] === 0) clear++;
            return clear / (d.length / 64);
        };
        canvas.addEventListener('pointerdown', async (e) => {
            e.preventDefault();
            if (!ready) ready = await load(); // the result is fetched before any foil comes off
            if (!ready) return;
            down = true;
            canvas.setPointerCapture(e.pointerId);
            scratch(e);
        });
        canvas.addEventListener('pointermove', (e) => down && scratch(e));
        canvas.addEventListener('pointerup', () => (down = false));
        canvas.addEventListener('keydown', async (e) => {
            if ((e.key === 'Enter' || e.key === ' ') && (await load())) open(Number(tile.dataset.ticket));
        });
        canvas.tabIndex = 0;
    });
}

interface Stage {
    el: HTMLElement;
    play: (r: Revealed) => Promise<void>;
}

/** A prize wheel: alternating WIN and TRY AGAIN segments; it lands on the one that matches the result. */
function wheelStage(): Stage {
    const el = document.createElement('div');
    el.className = 'game-stage';
    const segs = 8;
    const step = 360 / segs;
    const pt = (deg: number, r: number) =>
        [100 + r * Math.sin((deg * Math.PI) / 180), 100 - r * Math.cos((deg * Math.PI) / 180)].map((n) => n.toFixed(2));
    const paths = Array.from({ length: segs }, (_, i) => {
        const [x1, y1] = pt(i * step - step / 2, 96);
        const [x2, y2] = pt(i * step + step / 2, 96);
        const [tx, ty] = pt(i * step, 62);
        const win = i % 2 === 0;
        return `<path d="M100 100 L${x1} ${y1} A96 96 0 0 1 ${x2} ${y2} Z" class="wheel-seg ${win ? 'is-a is-big' : 'is-b'}"/><text x="${tx}" y="${ty}" class="wheel-label" transform="rotate(${i * step} ${tx} ${ty})" text-anchor="middle" dominant-baseline="middle">${win ? 'WIN' : 'TRY AGAIN'}</text>`;
    }).join('');
    el.innerHTML = `<div class="spin-wheel-wrap is-game"><span class="spin-glow"></span><svg viewBox="0 0 200 200" class="wheel"><g class="wheel-spin" data-wheel-rotor>${paths}</g><circle cx="100" cy="100" r="96" class="wheel-rim"/><circle cx="100" cy="100" r="15" class="wheel-hub"/><path d="M90 0 L110 0 L100 20 Z" class="wheel-pointer"/></svg></div><p class="game-caption" aria-live="polite"></p><button type="button" class="btn btn-lg btn-pulse" data-game-go>Spin</button>`;
    const rotor = el.querySelector<SVGGElement>('[data-wheel-rotor]')!;
    const caption = el.querySelector('.game-caption')!;
    let turns = 0;
    return {
        el,
        play: async (r) => {
            const options = Array.from({ length: segs }, (_, i) => i).filter((i) => (i % 2 === 0) === r.won);
            const target = options[Math.floor(Math.random() * options.length)];
            turns += 5;
            const angle = turns * 360 - target * step + (Math.random() - 0.5) * step * 0.6;
            caption.textContent = `Ticket #${r.ticket}…`;
            rotor.style.transition = motionOn() ? 'transform 3.6s cubic-bezier(.12,.75,.12,1)' : 'none';
            rotor.style.transform = `rotate(${angle}deg)`;
            await wait(motionOn() ? 3700 : 50);
            caption.innerHTML = r.won ? `<b class="bc">#${r.ticket} won ${escapeHtml(prizeName(r))}!</b>` : `#${r.ticket}: no win this time`;
        },
    };
}

/** A slot machine: three reels; three trophies is a win, anything else isn't. */
function slotStage(): Stage {
    const el = document.createElement('div');
    el.className = 'game-stage';
    const symbols = ['🍒', '💎', '7️⃣', '⭐', '🎁', '⚡', '🍋'];
    const WIN = '🏆';
    const reel = () =>
        `<div class="reel"><div class="reel-strip">${Array.from({ length: 24 }, () => `<span>${symbols[Math.floor(Math.random() * symbols.length)]}</span>`).join('')}</div></div>`;
    el.innerHTML = `<div class="slots"><div class="slots-window">${reel()}${reel()}${reel()}</div><span class="slots-line"></span></div><p class="game-caption" aria-live="polite"></p><button type="button" class="btn btn-lg btn-pulse" data-game-go>Pull</button>`;
    const strips = [...el.querySelectorAll<HTMLElement>('.reel-strip')];
    const caption = el.querySelector('.game-caption')!;
    return {
        el,
        play: async (r) => {
            // The final three symbols: all trophies for a win, never three of a kind otherwise.
            let finals = [0, 1, 2].map(() => symbols[Math.floor(Math.random() * symbols.length)]);
            if (r.won) finals = [WIN, WIN, WIN];
            else if (finals[0] === finals[1] && finals[1] === finals[2]) finals[2] = symbols[(symbols.indexOf(finals[2]) + 1) % symbols.length];
            caption.textContent = `Ticket #${r.ticket}…`;
            await Promise.all(
                strips.map(async (strip, i) => {
                    const items = strip.querySelectorAll('span');
                    items[items.length - 2].textContent = finals[i];
                    strip.style.transition = 'none';
                    strip.style.transform = 'translateY(0)';
                    void strip.offsetWidth;
                    const h = (items[0] as HTMLElement).offsetHeight;
                    strip.style.transition = motionOn() ? `transform ${1.6 + i * 0.5}s cubic-bezier(.15,.8,.2,1)` : 'none';
                    strip.style.transform = `translateY(-${(items.length - 3) * h}px)`;
                    await wait(motionOn() ? 1700 + i * 500 : 30);
                    // Reset the strip so the final symbol sits at the top for the next pull.
                    items.forEach((it, k) => k < items.length - 3 && (it.textContent = symbols[Math.floor(Math.random() * symbols.length)]));
                }),
            );
            caption.innerHTML = r.won ? `<b class="bc">#${r.ticket} won ${escapeHtml(prizeName(r))}!</b>` : `#${r.ticket}: no win this time`;
        },
    };
}

function escapeHtml(s: string) {
    return s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
}
