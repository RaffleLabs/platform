/**
 * The public games showcase (/games/ on the marketing site): every instant-win game in @rafflelabs/iw-games,
 * playable with sample results. Games come from the package's GAMES export, so a new game appears here by
 * itself. Results are made up in the browser by the package's createMockAdapter: no draw, order or Verity
 * call is involved (see docs/INTEGRATION.md in packages/iw-games for the real thing).
 */
import type { GameEntry, GameId, Outcome, PrizeTier, TicketResult } from '@rafflelabs/iw-games';
import { createMockAdapter, GAME_IDS, GAMES, InstantWinGame, Sym } from '@rafflelabs/iw-games';
import { StrictMode, useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';

const TIERS: PrizeTier[] = [
    { id: 't1', name: '£1,000 Cash', valueLabel: '£1,000', rank: 1, valuePence: 100000 },
    { id: 't2', name: '£50 Site Credit', valueLabel: '£50', rank: 2, valuePence: 5000 },
    { id: 't3', name: '£5 Site Credit', valueLabel: '£5', rank: 3, valuePence: 500 },
    { id: 't4', name: 'Free Ticket', rank: 4, valuePence: 0 },
];

/** Three sample tickets per go, so "Reveal all" and auto-play can be tried too. */
const RESULTS = {
    win: {
        label: 'Win',
        plan: [
            { kind: 'win', prizeTierId: 't2' },
            { kind: 'win', prizeTierId: 't1' },
            { kind: 'win', prizeTierId: 't3' },
        ],
    },
    lose: { label: 'No win', plan: [{ kind: 'lose' }, { kind: 'lose' }, { kind: 'lose' }] },
    mixed: { label: 'Mixed', plan: [{ kind: 'win', prizeTierId: 't3' }, { kind: 'lose' }, { kind: 'win', prizeTierId: 't1' }] },
} satisfies Record<string, { label: string; plan: Outcome[] }>;
type ResultKey = keyof typeof RESULTS;

const COLOURS = ['#B4F03C', '#FF3D7F', '#2563EB', '#FFC83D', '#8B5CF6'];
const ASSETS = '/iw-games/';

/**
 * Games with a recorded still at /images/games/{id}.webp (the same clips the marketing pages play). A new game
 * without one falls back to its tile art below until it is recorded.
 */
const POSTERS = new Set<GameId>(['scratch', 'wheel', 'gems', 'slots', 'plinko', 'bingo', 'pinata', 'whack', 'claw', 'duck', 'balloon']);

/** A picture for each tile ("#zoom": the picture has space round it, so show it larger). A game not listed here shows its first prize symbol. */
const TILE_ART: Partial<Record<GameId, string>> = {
    scratch: 'symbols/coins.webp',
    wheel: 'symbols/star.webp',
    gems: 'symbols/diamond.webp',
    slots: 'symbols/cherry.webp',
    plinko: 'symbols/gold-bars.webp',
    bingo: 'symbols/ticket.webp',
    pinata: 'characters/pinata-star.webp',
    whack: 'characters/mole-up.webp#zoom',
    claw: 'symbols/gift.webp',
    duck: 'symbols/clover.webp',
    balloon: 'symbols/heart.webp',
};

const games = GAME_IDS.map((id) => GAMES[id]).filter((g): g is GameEntry => Boolean(g));
const fromHash = (): GameId | null => {
    const id = decodeURIComponent(window.location.hash.slice(1));
    return games.some((g) => g.id === id) ? (id as GameId) : null;
};

function Tile({ game, onOpen }: { game: GameEntry; onOpen: () => void }) {
    const art = TILE_ART[game.id];
    return (
        <a
            href={`#${game.id}`}
            className="gs-tile cd"
            onClick={(e) => {
                e.preventDefault();
                onOpen();
            }}
        >
            {POSTERS.has(game.id) ? (
                <span className="gs-poster" aria-hidden="true">
                    <img src={`/images/games/${game.id}.webp`} width={480} height={480} alt="" loading="lazy" decoding="async" />
                </span>
            ) : (
                <span className="gs-art" aria-hidden="true">
                    {art ? (
                        <img
                            src={ASSETS + art.replace('#zoom', '')}
                            className={art.endsWith('#zoom') ? 'gs-zoom' : undefined}
                            alt=""
                            loading="lazy"
                            decoding="async"
                        />
                    ) : (
                        <Sym id={game.skins[0]?.symbols[0] ?? 'star'} base={ASSETS} hidden />
                    )}
                </span>
            )}
            <span className="gs-name d">{game.name}</span>
            <span className="gs-skins mu">
                {game.skins.length} {game.skins.length === 1 ? 'style' : 'styles'}
            </span>
        </a>
    );
}

function Player({ game, onBack }: { game: GameEntry; onBack: () => void }) {
    const [skin, setSkin] = useState(game.skins[0]?.id ?? '');
    const [result, setResult] = useState<ResultKey>('win');
    const [colour, setColour] = useState(COLOURS[0]!);
    const [dark, setDark] = useState(true);
    const [run, setRun] = useState(1);
    const [results, setResults] = useState<TicketResult[] | null>(null);

    const ids = useMemo(() => RESULTS[result].plan.map((_, i) => `demo-${game.id}-${run}-${i}`), [game.id, run, result]);
    useEffect(() => {
        setResults(null);
        const forced: Record<string, Outcome> = {};
        RESULTS[result].plan.forEach((outcome, i) => (forced[ids[i]!] = outcome));
        let live = true;
        void createMockAdapter({ tiers: TIERS, forced })
            .getResults(ids)
            .then((r) => live && setResults(r));
        return () => {
            live = false;
        };
    }, [ids, result]);

    const restart = () => setRun((r) => r + 1);

    return (
        <section className="gs-player" aria-label={game.name}>
            <div className="gs-head">
                <button type="button" className="btn gs-back" onClick={onBack}>
                    ← All games
                </button>
                <h2 className="d gs-title">{game.name}</h2>
            </div>

            <div className="gs-controls cd">
                <div className="gs-row">
                    <label className="gs-field">
                        <span>Style</span>
                        <select className="input" value={skin} onChange={(e) => (setSkin(e.target.value), restart())}>
                            {game.skins.map((k) => (
                                <option key={k.id} value={k.id}>
                                    {k.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="gs-field">
                        <span id="gs-result">Sample result</span>
                        <div className="gs-seg" role="radiogroup" aria-labelledby="gs-result">
                            {(Object.keys(RESULTS) as ResultKey[]).map((key) => (
                                <button
                                    key={key}
                                    type="button"
                                    role="radio"
                                    aria-checked={result === key}
                                    className={result === key ? 'on' : undefined}
                                    onClick={() => (setResult(key), restart())}
                                >
                                    {RESULTS[key].label}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
                <div className="gs-row">
                    <div className="gs-field">
                        <span id="gs-colour">Brand colour</span>
                        <div className="gs-colours" role="radiogroup" aria-labelledby="gs-colour">
                            {COLOURS.map((c) => (
                                <button
                                    key={c}
                                    type="button"
                                    role="radio"
                                    aria-checked={c.toLowerCase() === colour.toLowerCase()}
                                    aria-label={`Colour ${c}`}
                                    className="gs-swatch"
                                    style={{ background: c }}
                                    onClick={() => setColour(c)}
                                />
                            ))}
                            <input
                                type="color"
                                className="gs-swatch gs-pick"
                                aria-label="Any colour"
                                value={colour.toLowerCase()}
                                onChange={(e) => setColour(e.target.value)}
                            />
                        </div>
                    </div>
                    <div className="gs-field">
                        <span id="gs-mode">Background</span>
                        <div className="gs-seg" role="radiogroup" aria-labelledby="gs-mode">
                            {(
                                [
                                    [true, 'Dark'],
                                    [false, 'Light'],
                                ] as const
                            ).map(([value, label]) => (
                                <button
                                    key={label}
                                    type="button"
                                    role="radio"
                                    aria-checked={dark === value}
                                    className={dark === value ? 'on' : undefined}
                                    onClick={() => setDark(value)}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                    </div>
                    <button type="button" className="btn btn-lime gs-again" onClick={restart}>
                        Play again
                    </button>
                </div>
            </div>

            <div className="gs-stage">
                {results ? (
                    <InstantWinGame
                        key={`${game.id}-${skin}-${run}-${result}`}
                        results={results}
                        tiers={TIERS}
                        config={{ game: game.id, skin: skin || undefined, brandColor: colour, colorMode: dark ? 'dark' : 'light', assetBase: ASSETS }}
                    />
                ) : (
                    <div className="gs-loading mu" role="status">
                        Getting your sample tickets…
                    </div>
                )}
            </div>
            <p className="su gs-note">
                Demo: three sample tickets with made-up results. In a real competition the result is decided by our Verity draw engine before the game
                starts, and nothing the player does can change it.
            </p>
        </section>
    );
}

function Showcase() {
    const [open, setOpen] = useState<GameId | null>(fromHash);
    useEffect(() => {
        const sync = () => setOpen(fromHash());
        window.addEventListener('hashchange', sync);
        return () => window.removeEventListener('hashchange', sync);
    }, []);
    const show = (id: GameId | null) => {
        if (id) window.location.hash = id;
        else history.pushState(null, '', window.location.pathname + window.location.search);
        setOpen(id);
        window.scrollTo({ top: document.getElementById('games')?.offsetTop ?? 0 });
    };

    const game = open ? games.find((g) => g.id === open) : undefined;
    if (game) return <Player key={game.id} game={game} onBack={() => show(null)} />;

    return (
        <ul className="gs-grid" aria-label="Games">
            {games.map((g) => (
                <li key={g.id}>
                    <Tile game={g} onOpen={() => show(g.id)} />
                </li>
            ))}
        </ul>
    );
}

const root = document.getElementById('games');
if (root) {
    root.replaceChildren();
    createRoot(root).render(
        <StrictMode>
            <Showcase />
        </StrictMode>,
    );
}
