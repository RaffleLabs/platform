import { buzz, confetti, escapeHtml, motionOn } from './fx';

/** The daily free spin page. The server picks the prize; the wheel turns to land on it. */
export function dailySpin() {
    const root = document.querySelector<HTMLElement>('[data-spin]');
    if (!root) return;
    const rotor = root.querySelector<SVGGElement>('[data-wheel-rotor]');
    const go = root.querySelector<HTMLButtonElement>('[data-spin-go]');
    const out = root.querySelector<HTMLElement>('[data-spin-result]');
    const step = 360 / Math.max(2, Number(root.dataset.segments) || 2);
    const pence = (p: number) => (p < 100 ? `${p}p` : `£${(p / 100).toFixed(p % 100 ? 2 : 0)}`);
    if (rotor && root.dataset.done) rotor.style.transform = `rotate(${-Number(root.dataset.done) * step}deg)`;
    if (!rotor || !go) return;
    go.addEventListener('click', async () => {
        go.disabled = true;
        const res = await fetch(root.dataset.spin!, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
            },
        }).catch(() => null);
        const data = res ? await res.json().catch(() => ({})) : {};
        if (!res?.ok) {
            if (out) out.textContent = data.message ?? 'Something went wrong. Please try again.';
            if (res?.status === 401) location.href = '/login';
            return;
        }
        const angle = 6 * 360 - data.index * step + (Math.random() - 0.5) * step * 0.5;
        rotor.style.transition = motionOn() ? 'transform 5s cubic-bezier(.1,.7,.1,1)' : 'none';
        rotor.style.transform = `rotate(${angle}deg)`;
        root.classList.add('is-spinning');
        await new Promise((r) => setTimeout(r, motionOn() ? 5100 : 50));
        root.classList.remove('is-spinning');
        go.hidden = true;
        if (out)
            out.innerHTML =
                data.credit_pence > 0
                    ? `You won <b class="bc">${pence(data.credit_pence)} site credit</b>! It’s in your account now.`
                    : `<b>${escapeHtml(data.label)}</b> this time. Come back tomorrow for another spin.`;
        if (data.credit_pence > 0) {
            confetti();
            buzz([40, 60, 40]);
        }
    });
}
