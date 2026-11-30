import { buzz, confetti, motionOn } from './fx';

/**
 * The live draw page: a number roulette that spins while the draw is being made, then locks in the winning
 * ticket digit by digit (left to right) once the server reports it, with confetti and a share button. The number
 * shown always comes from the server's result; the spinning is only for show.
 */

interface LiveStatus {
    status: string;
    seconds_to_round: number | null;
    drawn: boolean;
    winners: { position: number; ticket: number; prize: string }[];
}

export function liveDraw() {
    const root = document.querySelector<HTMLElement>('[data-live-draw]');
    if (!root) return;
    const max = Number(root.dataset.max || 9999);
    const width = String(max).length;
    const reel = root.querySelector<HTMLElement>('[data-draw-reel]')!;
    const caption = root.querySelector('[data-draw-caption]')!;
    const list = root.querySelector('[data-draw-winners]');
    const share = document.querySelector<HTMLElement>('[data-draw-share]');
    reel.innerHTML = Array.from({ length: width }, () => '<span class="digit">?</span>').join('');
    const digits = [...reel.querySelectorAll<HTMLElement>('.digit')];
    let spin: number | undefined;
    const spinStart = () => {
        if (spin) return;
        root.classList.add('spinning');
        spin = window.setInterval(
            () => digits.forEach((d) => !d.classList.contains('locked') && (d.textContent = String(Math.floor(Math.random() * 10)))),
            motionOn() ? 60 : 400,
        );
    };
    const land = async (ticket: number) => {
        spinStart();
        const target = String(ticket).padStart(width, '0').split('');
        for (let i = 0; i < width; i++) {
            await new Promise((r) => setTimeout(r, motionOn() ? 700 : 0));
            digits[i].textContent = target[i];
            digits[i].classList.add('locked');
            buzz(15);
        }
        clearInterval(spin);
        root.classList.remove('spinning');
        root.classList.add('landed');
        confetti({ count: 220 });
        buzz([60, 80, 60]);
    };
    const poll = async () => {
        const res = await fetch(root.dataset.liveDraw!, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (!res?.ok) return setTimeout(poll, 5000);
        const s: LiveStatus = await res.json();
        if (s.drawn && s.winners.length) {
            const first = s.winners[0];
            const already = root.dataset.seen === '1';
            caption.textContent = 'And the winning ticket is…';
            if (already) {
                String(first.ticket)
                    .padStart(width, '0')
                    .split('')
                    .forEach((d, i) => ((digits[i].textContent = d), digits[i].classList.add('locked')));
                root.classList.add('landed');
            } else await land(first.ticket);
            caption.innerHTML = `Ticket <b>#${first.ticket}</b> wins <b class="bc">${first.prize.replace(/</g, '&lt;')}</b>`;
            if (list && s.winners.length > 1)
                list.innerHTML = s.winners.map((w) => `<li class="ticket won">#${w.ticket} · ${w.prize.replace(/</g, '&lt;')}</li>`).join('');
            share?.removeAttribute('hidden');
            return;
        }
        root.dataset.seen = '0';
        if (s.status === 'closed') {
            spinStart();
            caption.textContent = s.seconds_to_round ? `Drawing in ${s.seconds_to_round}s…` : 'Drawing now…';
        }
        setTimeout(poll, 2500);
    };
    // If the draw was made before the page opened, show the result straight away rather than replaying it.
    root.dataset.seen = root.dataset.drawn === '1' ? '1' : '0';
    poll();
    share?.addEventListener('click', async () => {
        const data = { title: document.title, url: location.href };
        if (navigator.share) await navigator.share(data).catch(() => null);
        else {
            await navigator.clipboard?.writeText(location.href);
            share.textContent = 'Link copied';
        }
    });
}
