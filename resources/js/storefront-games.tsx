/**
 * Instant-win games on the storefront order page. Each `[data-iw-game]` element (resources/views/storefront/order.blade.php)
 * gets a game from @rafflelabs/iw-games, played with that order line's tickets. The game never decides anything:
 * its engine adapter asks our server (OrderController::play), which plays the tickets through Verity and returns the
 * results fixed when the order was paid. When every ticket has been played, the page reloads to show the results.
 */
import type { EngineAdapter, GameId, PrizeTier, TicketResult } from '@rafflelabs/iw-games';
import { InstantWinGame } from '@rafflelabs/iw-games';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

type Mount = {
    game: GameId;
    skin: string | null;
    brandColor: string;
    colorMode: 'light' | 'dark';
    tiers: PrizeTier[];
    ticketIds: string[];
    playUrl: string;
};

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

function adapter(playUrl: string): EngineAdapter {
    return {
        async getResults(ticketIds) {
            const res = await fetch(playUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                credentials: 'same-origin',
                body: JSON.stringify({ ticketIds }),
            });
            if (!res.ok) throw new Error(`Couldn’t get your results (${res.status})`);
            return ((await res.json()) as { results: TicketResult[] }).results;
        },
        // Verity marked each ticket revealed when it was played, so there's nothing more to record.
        async markRevealed() {},
    };
}

/** After the last ticket, a button to refresh the page so the ticket list below shows every result. */
function showDone(el: HTMLElement) {
    if (el.parentElement?.querySelector('.iw-done')) return;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn iw-done';
    btn.textContent = 'See all my results';
    btn.addEventListener('click', () => window.location.reload());
    el.after(btn);
}

document.querySelectorAll<HTMLElement>('[data-iw-game]').forEach((el) => {
    const m = JSON.parse(el.dataset.iwGame!) as Mount;
    el.replaceChildren();
    createRoot(el).render(
        <StrictMode>
            <InstantWinGame
                adapter={adapter(m.playUrl)}
                ticketIds={m.ticketIds}
                tiers={m.tiers}
                config={{ game: m.game, skin: m.skin ?? undefined, brandColor: m.brandColor, colorMode: m.colorMode, assetBase: '/iw-games/' }}
                onAllComplete={() => showDone(el)}
            />
        </StrictMode>,
    );
});
