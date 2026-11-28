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
