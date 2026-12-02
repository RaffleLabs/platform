import {
  useCallback,
  useEffect,
  useMemo,
  useReducer,
  useRef,
  useState,
  useSyncExternalStore,
  useLayoutEffect,
} from 'react';
import type { CSSProperties } from 'react';
import { Celebration, intensityFor } from './Celebration';
import { parseConfig, tryParseConfig } from './config';
import type { Outcome, PrizeTier, TicketResult } from './contract';
import { formatPence, normaliseTiers, outcomeKey, sameOutcome, validateResults } from './contract';
import type { GameDefinition, GameProps, Mode, Pace, RevealRecord } from './game';
import { pickSkin, tierSymbolMap } from './game';
import { SoundManager } from './sound';
import type { SoundName } from './sound';
import { kitCss } from './styles';
import { Summary } from './Summary';
import { Icon, Sym } from './Sym';
import { buildTheme } from './theme';

type Phase = 'title' | 'play' | 'result' | 'summary';
type State = {
  phase: Phase;
  index: number;
  reveals: RevealRecord[];
  started: boolean;
  all: boolean;
  loop: number;
  /** How many tickets were revealed in the game itself before "Reveal all" resolved the rest. */
  seen: number | null;
};
type Action =
  | { type: 'skipTitle' }
  | { type: 'start' }
  | { type: 'done'; record: RevealRecord; rest: RevealRecord[] | null }
  | { type: 'next'; total: number }
  | { type: 'all'; rest: RevealRecord[] | null }
  | { type: 'empty' }
  | { type: 'restart'; phase: Phase };

/** Every transition is guarded by the current phase, so a double tap can never skip or double-count. */
function reducer(s: State, a: Action): State {
  switch (a.type) {
    case 'skipTitle':
      return s.phase === 'title' ? { ...s, phase: 'play' } : s;
    case 'start':
      return s.phase === 'play' && !s.started ? { ...s, started: true } : s;
    case 'done': {
      if (s.phase !== 'play' || s.reveals.some((r) => r.ticket.ticketId === a.record.ticket.ticketId))
        return s;
      const reveals = [...s.reveals, a.record];
      return a.rest
        ? { ...s, reveals: [...reveals, ...a.rest], seen: reveals.length, phase: 'summary' }
        : { ...s, reveals, phase: 'result' };
    }
    case 'next':
      if (s.phase !== 'result') return s;
      return s.index + 1 >= a.total
        ? { ...s, phase: 'summary' }
        : { ...s, phase: 'play', index: s.index + 1, started: false };
    case 'all':
      if (s.phase === 'result' && a.rest)
        return {
          ...s,
          all: true,
          reveals: [...s.reveals, ...a.rest],
          seen: s.reveals.length,
          phase: 'summary',
        };
      return s.phase === 'play' ? { ...s, all: true } : s;
    case 'empty':
      return s.phase === 'summary' ? s : { ...s, phase: 'summary' };
    case 'restart':
      return {
        phase: a.phase,
        index: 0,
        reveals: [],
        started: false,
        all: false,
        loop: s.loop + 1,
        seen: null,
      };
  }
}

const subscribeMotion = (cb: () => void) => {
  const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
  mq.addEventListener('change', cb);
  return () => mq.removeEventListener('change', cb);
};
export function useReducedMotion(): boolean {
  return useSyncExternalStore(
    subscribeMotion,
    () => window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    () => false,
  );
}

/** A host app's callback throwing must never freeze a reveal. */
function safely(fn: () => void) {
  try {
    fn();
  } catch (e) {
    console.error(e);
  }
}

const NO_TIERS: PrizeTier[] = [];

type Load =
  { status: 'loading' } | { status: 'error'; message: string } | { status: 'ready'; results: TicketResult[] };

function prizeText(o: Outcome, tiers: readonly PrizeTier[]): string {
  if (o.kind === 'lose') return '';
  const t = tiers.find((x) => x.id === o.prizeTierId);
  return t ? (t.valueLabel && !t.name.includes(t.valueLabel) ? `${t.name} (${t.valueLabel})` : t.name) : '';
}

/** The running total: cash prizes are summed, anything else is counted ("£55 + 1 prize"). */
/** "Spin the Wheel" -> ["Spin the", "Wheel"]: the last word gets the accent colour. */
function titleLines(title: string): string[] {
  const words = title.trim().split(/\s+/);
  return words.length > 1 ? [words.slice(0, -1).join(' '), words[words.length - 1]!] : words;
}

/** The running total: cash prizes are summed, anything else is counted ("£55 + 1 prize"). */
export function winTotal(
  reveals: readonly RevealRecord[],
  tiers: readonly PrizeTier[],
): { count: number; label: string } {
  let count = 0;
  let pence = 0;
  let other = 0;
  for (const r of reveals) {
    if (r.displayed.kind !== 'win') continue;
    const id = r.displayed.prizeTierId;
    const value = tiers.find((t) => t.id === id)?.valuePence ?? 0;
    count++;
    if (value > 0) pence += value;
    else other++;
  }
  const prizes = `${other} ${other === 1 ? 'prize' : 'prizes'}`;
  return {
    count,
    label: pence > 0 ? (other > 0 ? `${formatPence(pence)} + ${prizes}` : formatPence(pence)) : prizes,
  };
}

const BUZZ: Partial<Record<SoundName, number>> = { tap: 8, pop: 12, whack: 18, smash: 40, drop: 10 };

/** The prize amount counting up from nothing, for the moment of a win. Words stay as they are. */
function CountUp({ label }: { label: string }) {
  const m = /^(\D*)([\d,]+)(.*)$/.exec(label);
  const to = m ? Number(m[2]!.replace(/,/g, '')) : 0;
  const ref = useRef<HTMLElement>(null);
  // Written straight to the element: a state update per frame would redraw the whole game with it.
  useLayoutEffect(() => {
    const el = ref.current;
    if (!to || !m || !el) return;
    const t0 = performance.now();
    el.textContent = `${m[1]}0${m[3]}`;
    let raf = requestAnimationFrame(function tick(now) {
      const t = Math.min(1, (now - t0) / 800);
      el.textContent = `${m[1]}${Math.round(to * (1 - (1 - t) ** 3)).toLocaleString('en-GB')}${m[3]}`;
      if (t < 1) raf = requestAnimationFrame(tick);
    });
    return () => cancelAnimationFrame(raf);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [label]);
  return <b ref={ref}>{label}</b>;
}

export function GameHost<P>(props: GameProps & { def: GameDefinition<P> }) {
  const { def, adapter } = props;
  const mode: Mode = props.mode ?? 'play';
  const configKey = JSON.stringify(props.config);
  const tiersKey = JSON.stringify(props.tiers);
  // eslint-disable-next-line react-hooks/exhaustive-deps
  const parsedConfig = useMemo(() => tryParseConfig(props.config), [configKey]);
  const parsedTiers = useMemo(() => {
    try {
      return normaliseTiers(props.tiers);
    } catch {
      return null;
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tiersKey]);
  // A competition that is set up wrongly (bad config, no tiers, duplicate tier ids) must show the
  // error state, not throw and take the storefront page down with it.
  const setupOk = parsedConfig !== null && parsedTiers !== null;
  const fallbackConfig = useMemo(() => parseConfig({ game: def.id }), [def.id]);
  const config = parsedConfig ?? fallbackConfig;
  const tiers = parsedTiers ?? NO_TIERS;
  // Keyed by value, so a host app that builds its theme inline does not rebuild every scene.
  const themeKey = props.theme ? props.theme.mode + JSON.stringify(props.theme.palette) : '';
  const theme = useMemo(
    () => props.theme ?? buildTheme(config.brandColor, config.colorMode),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [themeKey, config],
  );
  const skin = pickSkin(def.skins, config.skin);
  const reduced = useReducedMotion();

  /* ---- results: given, or fetched before the game can start ---- */
  const [attempt, setAttempt] = useState(0);
  const [fetched, setFetched] = useState<Load>({ status: 'loading' });
  const idsKey = (props.ticketIds ?? []).join('\u0000');
  // The adapter is read through a ref: an adapter object created inline must not refetch every render.
  const adapterRef = useRef(adapter);
  adapterRef.current = adapter;
  const hasAdapter = !!adapter;
  const hasResults = !!props.results;
  useEffect(() => {
    if (hasResults || !adapterRef.current) return;
    let live = true;
    setFetched({ status: 'loading' });
    adapterRef.current
      .getResults(idsKey ? idsKey.split('\u0000') : [])
      .then((r) => {
        if (!live) return;
        const results = validateResults(r, tiers);
        const ids = idsKey ? idsKey.split('\u0000') : [];
        // Exactly the tickets asked for, in order: nothing skipped, nothing extra.
        if (results.length !== ids.length || results.some((x, i) => x.ticketId !== ids[i])) {
          throw new Error('The results did not match the tickets requested');
        }
        setFetched({ status: 'ready', results });
      })
      .catch(
        (e: unknown) =>
          live &&
          setFetched({ status: 'error', message: e instanceof Error ? e.message : 'Could not load results' }),
      );
    return () => {
      live = false;
    };
  }, [hasAdapter, hasResults, idsKey, attempt, tiers]);

  const resultsKey = props.results ? JSON.stringify(props.results) : '';
  const loaded: Load = useMemo(() => {
    if (!props.results) return adapter ? fetched : { status: 'error', message: 'No results were provided' };
    try {
      return { status: 'ready', results: validateResults(props.results, tiers) };
    } catch (e) {
      return { status: 'error', message: e instanceof Error ? e.message : 'Invalid results' };
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [resultsKey, fetched, adapter, tiers]);
  const results = useMemo(() => (loaded.status === 'ready' ? loaded.results : []), [loaded]);
  const skinForPlans = pickSkin(def.skins, config.skin);
  /**
   * Every ticket is planned before anything is shown, and each plan is checked: what it will
   * display must equal the result it was given. If any ticket fails (or a plan cannot be made),
   * no game starts at all. Rule 2 is enforced here at run time, not only in tests.
   */
  const prepared = useMemo(() => {
    try {
      return results.map((ticket) => {
        const plan = def.plan({ result: ticket, tiers, config, skin: skinForPlans });
        const displayed = def.read(plan, tiers);
        if (!sameOutcome(displayed, ticket.outcome))
          throw new Error(`Ticket ${ticket.ticketId} would not show its result`);
        return { plan, displayed };
      });
    } catch {
      return null;
    }
  }, [results, def, tiers, config, skinForPlans]);
  const load: Load = !setupOk
    ? { status: 'error', message: 'This game is not set up correctly' }
    : loaded.status === 'ready' && !prepared
      ? { status: 'error', message: 'The game could not be prepared' }
      : loaded;

  const firstPhase: Phase = config.titleScreen && (mode === 'play' || mode === 'preview') ? 'title' : 'play';
  const [s, dispatch] = useReducer(reducer, {
    phase: firstPhase,
    index: 0,
    reveals: [],
    started: false,
    all: false,
    loop: 0,
    seen: null,
  });
  const ticket = results[Math.min(s.index, results.length - 1)];

  const planFor = useCallback(
    (result: TicketResult) => prepared![results.indexOf(result)]!.plan as P,
    [prepared, results],
  );
  const plan = ticket && prepared ? planFor(ticket) : null;
  // No tickets: nothing to play, so go straight to an (empty) summary and tell the host app.
  useEffect(() => {
    if (load.status === 'ready' && results.length === 0) dispatch({ type: 'empty' });
  }, [load.status, results.length]);

  /* ---- sound ---- */
  const soundRef = useRef<SoundManager | null>(null);
  if (!soundRef.current) soundRef.current = new SoundManager();
  const sound = soundRef.current;
  sound.enabled = config.sound;
  const [muted, setMuted] = useState(false);
  useEffect(() => setMuted(sound.muted), [sound]);
  useEffect(() => () => sound.dispose(), [sound]);
  const sfx = useCallback(
    (name: SoundName) => {
      sound.play(name);
      // A short buzz on phones that support it, for the moments something is struck or opened.
      const buzz = BUZZ[name];
      if (buzz && mode === 'play' && !reduced && typeof navigator !== 'undefined') {
        try {
          navigator.vibrate?.(buzz);
        } catch {
          /* never let this break a reveal */
        }
      }
    },
    [sound, mode, reduced],
  );
  const unlock = useCallback(() => {
    sound.unlock();
    if (config.music && mode !== 'preview') sound.startMusic();
  }, [sound, config.music, mode]);
  useEffect(() => {
    const onVis = () => document.hidden && sound.stopMusic();
    document.addEventListener('visibilitychange', onVis);
    return () => document.removeEventListener('visibilitychange', onVis);
  }, [sound]);

  /* ---- reveal bookkeeping: each ticket is reported exactly once ---- */
  const cb = useRef(props);
  cb.current = props;
  const reported = useRef({ started: new Set<string>(), completed: new Set<string>(), all: false });
  const reportStart = useCallback((id: string) => {
    if (reported.current.started.has(id)) return;
    reported.current.started.add(id);
    safely(() => cb.current.onRevealStart?.(id));
  }, []);
  const reportComplete = useCallback(
    (record: RevealRecord) => {
      const id = record.ticket.ticketId;
      if (reported.current.completed.has(id)) return;
      reported.current.completed.add(id);
      if (mode === 'play' || mode === 'revealAll')
        safely(() => void cb.current.adapter?.markRevealed(id).catch(() => undefined));
      safely(() => cb.current.onRevealComplete?.(id, record.displayed));
    },
    [mode],
  );
  /** Resolves every ticket after `from` straight from its plan (the "Reveal all" fast path). */
  const resolveRest = useCallback(
    (from: number): RevealRecord[] =>
      results.slice(from).map((t) => {
        const record = { ticket: t, displayed: def.read(planFor(t), tiers) };
        reportStart(t.ticketId);
        reportComplete(record);
        return record;
      }),
    [results, def, planFor, tiers, reportStart, reportComplete],
  );

  const all = s.all || mode === 'revealAll';
  const onStart = useCallback(() => {
    if (!ticket) return;
    reportStart(ticket.ticketId);
    dispatch({ type: 'start' });
  }, [ticket, reportStart]);
  const onDone = useCallback(() => {
    if (!ticket || !plan) return;
    const record = { ticket, displayed: def.read(plan, tiers) };
    reportStart(ticket.ticketId);
    reportComplete(record);
    const tier =
      record.displayed.kind === 'win'
        ? tiers.find((t) => t.id === (record.displayed as { prizeTierId: string }).prizeTierId)
        : undefined;
    if (tier) {
      const big = intensityFor(tier.rank, tiers.length) === 'big';
      sound.play(big ? 'win-big' : 'win-small');
      if (mode !== 'preview') sound.vibrate(big ? [60, 40, 60, 40, 140] : [50, 40, 80]);
    } else sound.play('lose');
    dispatch({ type: 'done', record, rest: all ? resolveRest(s.index + 1) : null });
  }, [ticket, plan, def, tiers, reportStart, reportComplete, sound, all, resolveRest, s.index, mode]);

  /**
   * Auto-play: the tickets play themselves one after another until the player stops it. It is the
   * same hands-off reveal an idle player gets, started on purpose; it changes no result.
   */
  const [auto, setAuto] = useState(false);
  const next = useCallback(() => dispatch({ type: 'next', total: results.length }), [results.length]);
  const revealAll = useCallback(() => {
    sound.play('tap');
    dispatch({ type: 'all', rest: s.phase === 'result' ? resolveRest(s.index + 1) : null });
  }, [s.phase, s.index, resolveRest, sound]);

  // Title: skips itself.
  useEffect(() => {
    if (s.phase !== 'title' || load.status !== 'ready') return;
    const t = setTimeout(() => dispatch({ type: 'skipTitle' }), mode === 'preview' ? 1400 : 2600);
    return () => clearTimeout(t);
  }, [s.phase, load.status, mode, s.loop]);
  // Result: moves on by itself (quickly when nobody is playing, slowly when someone is).
  useEffect(() => {
    if (s.phase !== 'result') return;
    const t = setTimeout(next, mode !== 'play' ? 1700 : auto ? 1500 : 6000);
    return () => clearTimeout(t);
  }, [s.phase, s.index, mode, next, auto]);
  // Summary: tell the host app once; the preview loops.
  useEffect(() => {
    if (s.phase !== 'summary') return;
    if (!reported.current.all) {
      reported.current.all = true;
      safely(() => cb.current.onAllComplete?.(s.reveals));
    }
    if (mode !== 'preview') return;
    const t = setTimeout(() => {
      reported.current = { started: new Set(), completed: new Set(), all: false };
      dispatch({ type: 'restart', phase: firstPhase });
    }, 2600);
    return () => clearTimeout(t);
  }, [s.phase, s.reveals, mode, firstPhase]);

  const nextRef = useRef<HTMLButtonElement>(null);
  const stageRef = useRef<HTMLDivElement>(null);
  const summaryRef = useRef<HTMLHeadingElement>(null);
  // Keyboard and screen-reader users keep their place: focus follows the result card, then the
  // next ticket's stage, then the summary.
  /** The ticket whose win or no-win stamp has finished showing. */
  const [stamped, setStamped] = useState(-1);
  const resultAt = useRef(0);
  /**
   * The result card takes keyboard focus the moment it appears. A key the player was still pressing
   * to play the game (the last tile, the last tap) must not also dismiss the card before they see it.
   */
  const guardKey = (e: { key: string; preventDefault(): void }) => {
    if ((e.key === 'Enter' || e.key === ' ') && performance.now() - resultAt.current < 500)
      e.preventDefault();
  };
  useEffect(() => {
    if (mode !== 'play') return;
    if (s.phase === 'result') {
      resultAt.current = performance.now();
      nextRef.current?.focus({ preventScroll: true });
    } else if (s.phase === 'play' && s.index > 0) stageRef.current?.focus({ preventScroll: true });
    else if (s.phase === 'summary') summaryRef.current?.focus({ preventScroll: true });
  }, [s.phase, s.index, mode]);

  /* ---- render ---- */
  const pace: Pace = all ? 'quick' : reduced ? 'calm' : 'normal';
  const last = s.reveals[s.reveals.length - 1];
  const shown = s.phase === 'result' ? last : undefined;
  const shownTier =
    shown?.displayed.kind === 'win'
      ? tiers.find((t) => t.id === (shown.displayed as { prizeTierId: string }).prizeTierId)
      : undefined;
  const total = winTotal(s.reveals, tiers);
  const state =
    load.status !== 'ready'
      ? load.status
      : s.phase === 'play'
        ? s.started
          ? 'revealing'
          : 'ready'
        : s.phase === 'result'
          ? 'revealed'
          : s.phase;
  const outcomeAttr =
    s.phase === 'result' || s.phase === 'summary'
      ? last
        ? outcomeKey(last.displayed)
        : undefined
      : undefined;
  const announce = shown
    ? `Ticket ${shown.ticket.ticketNumber}: ${shown.displayed.kind === 'win' ? `${config.winHeading} ${prizeText(shown.displayed, tiers)}` : config.loseHeading}`
    : s.phase === 'summary'
      ? `All tickets revealed. ${total.count === 0 ? 'No wins.' : `You won ${total.label}.`}`
      : '';
  const Stage = def.Stage;
  const autoVisible =
    config.autoPlay && mode === 'play' && !s.all && load.status === 'ready' && results.length > 1;
  const autoButton = (
    <button
      type="button"
      className="iw-btn"
      data-kind="ghost"
      aria-pressed={auto}
      onClick={() => setAuto((on) => !on)}
      data-iw-auto={auto ? 'on' : 'off'}
    >
      {auto ? 'Stop' : 'Auto-play'}
    </button>
  );
  const revealAllVisible =
    config.revealAll &&
    mode === 'play' &&
    !s.all &&
    load.status === 'ready' &&
    s.reveals.length < results.length;

  return (
    <div
      className={`iw-root${props.className ? ' ' + props.className : ''}`}
      style={theme.cssVars as CSSProperties}
      data-iw-game={def.id}
      data-iw-skin={skin.id}
      data-iw-mode={mode}
      data-iw-pace={pace}
      data-iw-theme={theme.mode}
      data-iw-reduced={reduced ? 1 : 0}
      data-iw-state={state}
      data-iw-outcome={outcomeAttr}
      data-iw-ticket={ticket?.ticketId}
      data-iw-outcomes={s.reveals.map((r) => outcomeKey(r.displayed)).join(',')}
      onPointerDownCapture={unlock}
      onKeyDownCapture={unlock}
    >
      <style href="iw-kit" precedence="iw">
        {kitCss}
      </style>
      <div className="iw-layout">
        <div className="iw-bar">
          <span className="iw-pill" data-iw-progress>
            Ticket <b>{results.length ? Math.min(s.index + 1, results.length) : 0}</b> / {results.length}
          </span>
          <span className="iw-pill" data-iw-total key={total.count} data-bump={total.count > 0 ? 1 : 0}>
            <Icon name="trophy" />{' '}
            <span>
              Won <b>{total.count === 0 ? '0' : total.label}</b>
            </span>
          </span>
          <span className="iw-spacer" />
          {config.sound && (
            <button
              type="button"
              className="iw-icon-btn"
              aria-pressed={!muted}
              aria-label={muted ? 'Sound off. Turn sound on' : 'Sound on. Turn sound off'}
              data-iw-sound={muted ? 'off' : 'on'}
              onClick={() => {
                sound.setMuted(!muted);
                setMuted(!muted);
                sound.play('tap');
              }}
            >
              <Icon name={muted ? 'soundOff' : 'soundOn'} />
            </button>
          )}
        </div>

        <div
          className="iw-heading"
          aria-hidden="true"
          style={{
            ['--n' as string]: Math.max(...titleLines(config.title ?? def.name).map((t) => t.length)),
          }}
        >
          {titleLines(config.title ?? def.name).map((t, i) => (
            <span key={i}>{t}</span>
          ))}
        </div>

        <div className="iw-stagewrap">
          {load.status === 'loading' && (
            <div className="iw-state" role="status">
              <div className="iw-spinner" />
              Loading your tickets…
            </div>
          )}
          {load.status === 'error' && (
            <div className="iw-state" role="alert">
              <span>We couldn’t load your results. Your tickets are safe.</span>
              {adapter && !props.results && setupOk && fetched.status === 'error' && (
                <button type="button" className="iw-btn" onClick={() => setAttempt((n) => n + 1)}>
                  Try again
                </button>
              )}
            </div>
          )}
          {load.status === 'ready' && plan && ticket && s.phase !== 'summary' && s.phase !== 'title' && (
            <div
              ref={stageRef}
              tabIndex={-1}
              className="iw-fit"
              data-iw-stage
              data-odd={s.index % 2}
              data-result={shown ? shown.displayed.kind : undefined}
              style={{ ['--iw-ar' as string]: def.aspect, ['--iw-tall' as string]: def.tall }}
            >
              <Stage
                key={`${ticket.ticketId}:${s.loop}`}
                plan={plan}
                tiers={tiers}
                config={config}
                skin={skin}
                theme={theme}
                interactive={mode === 'play' && !s.all && s.phase === 'play' && !auto}
                pace={pace}
                sfx={sfx}
                onStart={onStart}
                onDone={onDone}
              />
            </div>
          )}
        </div>

        <div className="iw-foot">
          <span className="iw-hint">
            {s.phase === 'play' && mode === 'play' && !s.all ? (auto ? 'Auto-play is on.' : def.hint) : ' '}
          </span>
          {s.phase === 'play' && (revealAllVisible || autoVisible) && (
            <span className="iw-foot-actions">
              {autoVisible && autoButton}
              {revealAllVisible && (
                <button
                  type="button"
                  className="iw-btn"
                  data-kind="ghost"
                  onClick={revealAll}
                  data-iw-reveal-all
                >
                  Reveal all
                </button>
              )}
            </span>
          )}
          {config.poweredBy && (
            <span className="iw-powered">
              Powered by <b>RaffleLabs</b>
            </span>
          )}
        </div>
      </div>
      {shown && shownTier && pace !== 'calm' && (
        <Celebration
          key={shown.ticket.ticketId}
          seed={shown.ticket.ticketId}
          intensity={intensityFor(shownTier.rank, tiers.length)}
          palette={theme.palette}
        />
      )}
      {shown && mode === 'play' && !reduced && stamped !== s.index && (
        // A big stamp across the game for a moment, so win or no win cannot be missed. It clears by
        // itself and leaves the finished game in view.
        <div
          className="iw-stamp"
          data-win={shownTier ? 1 : 0}
          data-at={def.stamp}
          key={s.index}
          aria-hidden="true"
          onAnimationEnd={() => setStamped(s.index)}
        >
          <span>
            <small>{shownTier ? config.winHeading : config.loseHeading}</small>
            {shownTier && <CountUp label={shownTier.valueLabel ?? shownTier.name} />}
          </span>
        </div>
      )}
      {shown && (
        <div className="iw-result" data-win={shown.displayed.kind === 'win' ? 1 : 0} data-iw-result>
          <span className="iw-badge">
            {shownTier ? (
              <Sym
                id={tierSymbolMap(tiers, skin, config).get(shownTier.id)!}
                base={config.assetBase}
                imageUrl={shownTier.imageUrl ?? config.tierSymbols[shownTier.id]?.imageUrl}
                hidden
              />
            ) : (
              <Icon name="miss" />
            )}
          </span>
          <span className="iw-result-text">
            <strong>{shownTier ? config.winHeading : config.loseHeading}</strong>
            <span>{shownTier ? prizeText(shown.displayed, tiers) : config.loseBody}</span>
          </span>
          {auto && autoVisible
            ? autoButton
            : revealAllVisible && (
                <button
                  type="button"
                  className="iw-btn"
                  data-kind="ghost"
                  onClick={revealAll}
                  data-iw-reveal-all
                >
                  Reveal all
                </button>
              )}
          <button
            ref={nextRef}
            type="button"
            className="iw-btn"
            onClick={next}
            onKeyDown={guardKey}
            onKeyUp={guardKey}
            data-iw-next
          >
            {s.index + 1 >= results.length ? (results.length > 1 ? 'Summary' : 'Done') : 'Next'}
          </button>
        </div>
      )}

      {load.status === 'ready' && s.phase === 'title' && (
        <button
          type="button"
          className="iw-overlay iw-title"
          onClick={() => dispatch({ type: 'skipTitle' })}
          data-iw-title
        >
          <span>
            <span className="iw-title-mascot" style={{ display: 'block' }}>
              <Sym id={def.mascot} base={config.assetBase} hidden />
            </span>
            <span className="iw-title-name">
              {titleLines(config.title ?? def.name).map((t, i) => (
                <span key={i}>{t}</span>
              ))}
            </span>
            <span className="iw-title-hint">{def.hint}</span>
            <span className="iw-skip">Tap to skip</span>
          </span>
        </button>
      )}

      {s.phase === 'summary' && (
        <Summary
          key={s.loop}
          reveals={s.reveals}
          seen={s.seen ?? s.reveals.length}
          tiers={tiers}
          config={config}
          skin={skin}
          theme={theme}
          instant={reduced || mode === 'preview'}
          sound={sound}
          headingRef={summaryRef}
          total={(list) => winTotal(list, tiers)}
          prizeText={(o) => prizeText(o, tiers)}
        />
      )}
      <div className="iw-sr" aria-live="polite" role="status" data-iw-live>
        {announce}
      </div>
    </div>
  );
}

/** Wraps a game definition as the public component: `<ScratchCard results tiers config mode … />`. */
export function createGame<P>(def: GameDefinition<P>) {
  function Game(props: GameProps) {
    // A new set of tickets (or a new mode) is a new session: start from a clean state.
    const session = `${props.mode ?? 'play'}:${(props.results?.map((r) => r.ticketId) ?? props.ticketIds ?? []).join(',')}`;
    return <GameHost key={session} def={def} {...props} />;
  }
  Game.displayName = def.name.replace(/\W/g, '');
  Game.definition = def;
  return Game;
}
