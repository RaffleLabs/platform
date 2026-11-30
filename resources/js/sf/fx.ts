/** Shared effects for the storefront: confetti, and whether the operator (and the visitor) want motion. */

const root = () => document.querySelector<HTMLElement>('.sf');

/** Visitors who ask their device for less motion get none, whatever the site's settings. */
export const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

export const motionOn = () => root()?.dataset.motion !== 'off' && !reducedMotion();

const confettiOn = () => root()?.dataset.confetti !== 'off' && !reducedMotion();

/** A burst of confetti across the screen, in the site's colours. */
export function confetti(opts: { count?: number; from?: { x: number; y: number } } = {}) {
    if (!confettiOn()) return;
    const canvas = document.createElement('canvas');
    canvas.className = 'confetti';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);
    const ctx = canvas.getContext('2d');
    if (!ctx) return canvas.remove();
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const W = (canvas.width = innerWidth * dpr);
    const H = (canvas.height = innerHeight * dpr);
    const css = getComputedStyle(root() ?? document.body);
    const colours = [css.getPropertyValue('--b'), css.getPropertyValue('--ac'), '#ffffff', css.getPropertyValue('--b')].map(
        (c) => c.trim() || '#ffd23d',
    );
    const ox = (opts.from?.x ?? innerWidth / 2) * dpr;
    const oy = (opts.from?.y ?? innerHeight * 0.35) * dpr;
    const bits = Array.from({ length: opts.count ?? 140 }, () => {
        const a = Math.random() * Math.PI * 2;
        const v = (6 + Math.random() * 10) * dpr;
        return {
            x: ox,
            y: oy,
            vx: Math.cos(a) * v,
            vy: Math.sin(a) * v - 6 * dpr,
            w: (5 + Math.random() * 6) * dpr,
            h: (8 + Math.random() * 8) * dpr,
            r: Math.random() * Math.PI,
            vr: (Math.random() - 0.5) * 0.4,
            c: colours[Math.floor(Math.random() * colours.length)],
        };
    });
    const start = performance.now();
    const frame = (t: number) => {
        const life = (t - start) / 2600;
        ctx.clearRect(0, 0, W, H);
        bits.forEach((b) => {
            b.vy += 0.35 * dpr;
            b.vx *= 0.985;
            b.x += b.vx;
            b.y += b.vy;
            b.r += b.vr;
            ctx.save();
            ctx.globalAlpha = Math.max(0, 1 - life);
            ctx.translate(b.x, b.y);
            ctx.rotate(b.r);
            ctx.fillStyle = b.c;
            ctx.fillRect(-b.w / 2, -b.h / 2, b.w, b.h * Math.abs(Math.cos(b.r * 2)));
            ctx.restore();
        });
        if (life < 1) requestAnimationFrame(frame);
        else canvas.remove();
    };
    requestAnimationFrame(frame);
}

/** A short vibration on phones that support it (a win, a spin landing). */
export const buzz = (pattern: number | number[] = 30) => {
    if (motionOn()) navigator.vibrate?.(pattern);
};

/** Escapes text before it goes into innerHTML. Prize names and labels are written by operators. */
export function escapeHtml(s: unknown): string {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
}
