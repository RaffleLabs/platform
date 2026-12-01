import { useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import { Celebration, intensityFor } from './Celebration';
import type { GameConfig } from './config';
import type { Outcome, PrizeTier } from './contract';
import type { RevealRecord, Skin } from './game';
import { tierSymbolMap } from './game';
import type { SoundManager } from './sound';
import { Icon, Sym } from './Sym';
import type { Theme } from './theme';

type Props = {
  reveals: readonly RevealRecord[];
  /** How many of them the player has already watched being revealed in the game. */
  seen: number;
  tiers: readonly PrizeTier[];
  config: GameConfig;
  skin: Skin;
  theme: Theme;
  /** Reduced motion and the looping preview: show everything at once. */
  instant: boolean;
  sound: SoundManager;
  headingRef: RefObject<HTMLHeadingElement | null>;
  total: (reveals: readonly RevealRecord[]) => { count: number; label: string };
  prizeText: (o: Outcome) => string;
};

/**
 * The end screen. Tickets the player has not watched yet (after "Reveal all") are uncovered one at
 * a time, with the total counting up. This is presentation only: every result on the list was
 * decided, checked and reported to the host app before this screen appeared, and nothing here can
 * change one. "Skip" just shows the rest at once.
 */
export function Summary(p: Props) {
  const { reveals, tiers, config } = p;
  const n = reveals.length;
  const start = p.instant ? n : Math.min(p.seen, n);
  const [count, setCount] = useState(start);
  const listRef = useRef<HTMLUListElement>(null);
  const hidden = n - start;
  // A handful of tickets get a beat each; a big batch speeds up so the whole list takes a few seconds.
  const gap = Math.max(90, Math.min(320, 2000 / Math.max(1, hidden)));
  const done = count >= n;
  const tierOf = (r: RevealRecord) =>
    r.displayed.kind === 'win'
      ? tiers.find((t) => t.id === (r.displayed as { prizeTierId: string }).prizeTierId)
      : undefined;

  useEffect(() => {
    if (count >= n) return;
    const before = reveals[count - 1];
    const wait = count === start ? 350 : before && tierOf(before) ? gap * 1.25 : gap;
    const t = setTimeout(() => {
      // Only a win makes a sound; a run of ticks for every loss was a lot of noise.
      if (tierOf(reveals[count]!)) p.sound.play('win-small');
      setCount((c) => c + 1);
    }, wait);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [count, n, gap, start]);

  // Keep the ticket being uncovered in view. The list scrolls itself; the page never moves.
  useEffect(() => {
    const list = listRef.current;
    const row = list?.children[count - 1] as HTMLElement | undefined;
    if (!list || !row || count <= start) return;
    const bottom = row.offsetTop + row.offsetHeight + 8;
    if (bottom > list.scrollTop + list.clientHeight)
      list.scrollTo?.({ top: bottom - list.clientHeight, behavior: 'smooth' });
  }, [count, start]);

  const shown = reveals.slice(0, count);
  const total = p.total(shown);
  const best = shown
    .map(tierOf)
    .reduce<PrizeTier | undefined>((a, t) => (t && (!a || t.rank < a.rank) ? t : a), undefined);
  // The finale: only when there was something left to uncover, so a win is never celebrated twice.
  const finale = done && hidden > 0 && !p.instant;
  useEffect(() => {
    if (finale) p.sound.play(best ? 'win-big' : 'lose');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [finale]);
  const symbols = tierSymbolMap(tiers, p.skin, config);

  return (
    <div className="iw-summary" data-iw-summary data-done={done ? 1 : 0}>
      <div className="iw-sum-head">
        <h2 ref={p.headingRef} tabIndex={-1}>
          {n === 0
            ? 'No tickets to play'
            : !done
              ? 'Revealing your tickets'
              : total.count > 0
                ? config.winHeading
                : config.loseHeading}
        </h2>
        {n > 0 && (
          <>
            <div className="iw-sum-total" data-win={total.count > 0 ? 1 : 0}>
              <small>{done ? 'Total won' : 'Won so far'}</small>
              <b key={total.count}>{total.count > 0 ? total.label : done ? 'No wins' : '–'}</b>
            </div>
            <p>
              {done
                ? `${n} ${n === 1 ? 'ticket' : 'tickets'} · ${total.count === 0 ? 'no wins' : `won ${total.label}`}`
                : `Ticket ${Math.min(count + 1, n)} of ${n}`}
            </p>
          </>
        )}
      </div>
      <ul ref={listRef} className="iw-list" tabIndex={0} aria-label="Your tickets">
        {reveals.map((r, i) => {
          const open = i < count;
          const tier = open ? tierOf(r) : undefined;
          return (
            <li
              key={r.ticket.ticketId}
              data-open={open ? 1 : 0}
              data-win={open ? (tier ? 1 : 0) : undefined}
              data-fresh={open && i >= start ? 1 : 0}
              style={i < start ? { animationDelay: `${Math.min(i, 12) * 40}ms` } : undefined}
            >
              <span className="iw-no">#{r.ticket.ticketNumber}</span>
              {open ? (
                <>
                  {tier && (
                    <span className="iw-row-sym">
                      <Sym
                        id={symbols.get(tier.id)!}
                        base={config.assetBase}
                        imageUrl={tier.imageUrl ?? config.tierSymbols[tier.id]?.imageUrl}
                        hidden
                      />
                    </span>
                  )}
                  <span className="iw-what">{tier ? p.prizeText(r.displayed) : 'No win'}</span>
                  {tier ? <span className="iw-chip">Win</span> : <Icon name="miss" />}
                  <span className="iw-sr">{tier ? 'Won' : 'Lost'}</span>
                </>
              ) : null}
            </li>
          );
        })}
      </ul>
      {!done && (
        <button
          type="button"
          className="iw-btn"
          data-kind="ghost"
          data-iw-summary-skip
          onClick={() => setCount(n)}
        >
          Skip
        </button>
      )}
      {finale && best && (
        <Celebration
          seed={`summary:${reveals[0]?.ticket.ticketId}`}
          intensity={intensityFor(best.rank, tiers.length)}
          palette={p.theme.palette}
        />
      )}
    </div>
  );
}
