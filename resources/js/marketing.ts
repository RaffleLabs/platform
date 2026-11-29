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
