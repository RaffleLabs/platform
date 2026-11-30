import { motionOn } from './fx';

/** Hover tilt on competition cards (mouse only) and progress bars that fill as they come into view. */
export function motion() {
    if (!motionOn()) {
        document.querySelectorAll<HTMLElement>('[data-fill]').forEach((b) => b.classList.add('filled'));
        return;
    }
    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        document.querySelectorAll<HTMLElement>('[data-tilt]').forEach((card) => {
            card.addEventListener('pointermove', (e) => {
                const r = card.getBoundingClientRect();
                const x = (e.clientX - r.left) / r.width - 0.5;
                const y = (e.clientY - r.top) / r.height - 0.5;
                card.style.setProperty('--rx', `${(-y * 6).toFixed(2)}deg`);
                card.style.setProperty('--ry', `${(x * 8).toFixed(2)}deg`);
                card.style.setProperty('--mx', `${((x + 0.5) * 100).toFixed(1)}%`);
                card.style.setProperty('--my', `${((y + 0.5) * 100).toFixed(1)}%`);
                card.classList.add('tilting');
            });
            card.addEventListener('pointerleave', () => {
                card.classList.remove('tilting');
                card.style.removeProperty('--rx');
                card.style.removeProperty('--ry');
            });
        });
    }
    const bars = document.querySelectorAll<HTMLElement>('[data-fill]');
    document.querySelector('.sf')?.classList.add('js-motion');
    if (!('IntersectionObserver' in window)) return bars.forEach((b) => b.classList.add('filled'));
    const io = new IntersectionObserver(
        (entries) =>
            entries.forEach((e) => {
                if (e.isIntersecting) {
                    (e.target as HTMLElement).classList.add('filled');
                    io.unobserve(e.target);
                }
            }),
        { threshold: 0.2 },
    );
    bars.forEach((b) => io.observe(b));
}
