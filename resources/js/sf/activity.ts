/**
 * Live activity: "Jo B. just entered …" pop-ups and the scrolling feed section. Everything shown comes from the
 * server's list of real paid entries and instant wins; nothing is made up or repeated as if new.
 */

interface Item {
    kind: 'entry' | 'win';
    name: string;
    title: string;
    url: string;
    quantity: number;
    prize: string | null;
    at: string;
    ago: number;
}

const esc = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);

export const ago = (iso: string) => {
    const s = Math.max(0, (Date.now() - Date.parse(iso)) / 1000);
    if (s < 60) return 'just now';
    if (s < 3600) return `${Math.floor(s / 60)}m ago`;
    if (s < 86400) return `${Math.floor(s / 3600)}h ago`;
    return `${Math.floor(s / 86400)}d ago`;
};

export function activityToasts() {
    const box = document.querySelector<HTMLElement>('.toasts[data-activity]');
    if (!box) return;
    const seenKey = 'sf-activity-seen';
    let seen: string[] = [];
    try {
        seen = JSON.parse(sessionStorage.getItem(seenKey) ?? '[]');
    } catch {
        /* private mode */
    }
    const remember = (k: string) => {
        seen = [...seen.slice(-80), k];
        try {
            sessionStorage.setItem(seenKey, JSON.stringify(seen));
        } catch {
            /* ignore */
        }
    };
    let queue: Item[] = [];
    const show = (a: Item) => {
        const t = document.createElement('a');
        t.href = a.url;
        t.className = `toast${a.kind === 'win' ? ' is-win' : ''}`;
        t.innerHTML = `<span class="toast-ic">${a.kind === 'win' ? '🏆' : '🎟️'}</span><span><b>${esc(a.name)}</b> ${
            a.kind === 'win'
                ? `won <b class="bc">${esc(a.prize ?? 'a prize')}</b>`
                : `entered with ${a.quantity} ${a.quantity === 1 ? 'ticket' : 'tickets'}`
        }<small>${esc(a.title)} · ${ago(a.at)}</small></span><button type="button" aria-label="Dismiss">×</button>`;
        t.querySelector('button')!.addEventListener('click', (e) => {
            e.preventDefault();
            box.hidden = true; // dismissing one hides them for the rest of the page view
        });
        box.appendChild(t);
        requestAnimationFrame(() => t.classList.add('in'));
        setTimeout(() => {
            t.classList.remove('in');
            setTimeout(() => t.remove(), 400);
        }, 5200);
    };
    const poll = async () => {
        if (document.hidden) return;
        const res = await fetch(box.dataset.activity!, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (!res?.ok) return;
        const { items } = (await res.json()) as { items: Item[] };
        // Only things from the last two hours, each shown once per visit.
        queue = items.filter((a) => a.ago < 7200 && !seen.includes(a.kind + a.at + a.name)).reverse();
    };
    const next = () => {
        const a = queue.shift();
        if (a && !box.hidden) {
            remember(a.kind + a.at + a.name);
            show(a);
        }
    };
    setTimeout(async () => {
        await poll();
        next();
        setInterval(next, 14000);
        setInterval(poll, 45000);
    }, 6000);
}

/** Keeps the "x minutes ago" labels in the feed section fresh. */
export function feedTimes() {
    const els = document.querySelectorAll<HTMLElement>('[data-ago]');
    if (!els.length) return;
    const tick = () => els.forEach((el) => (el.textContent = ago(el.dataset.ago!)));
    tick();
    setInterval(tick, 30000);
}
