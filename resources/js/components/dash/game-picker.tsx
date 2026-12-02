import { cn } from '@/lib/utils';

export interface GameOption {
    id: string;
    name: string;
    description: string;
    skins: { id: string; name: string }[];
}

/**
 * Pick how instant wins are revealed: one of the games from @rafflelabs/iw-games (with a style), or the simple
 * flip tiles. Used in Design → Engage (the site's default) and on each competition (with "Use the site default").
 * Stills come from /images/games, the same recordings the marketing site shows.
 */
export function GamePicker({
    games,
    value,
    skin,
    onChange,
    defaultLabel,
    studioUrl,
}: {
    games: GameOption[];
    value: string;
    skin: string;
    onChange: (game: string, skin: string) => void;
    /** When set, an extra first choice that leaves it to the site's default (value ''). */
    defaultLabel?: string;
    studioUrl?: string;
}) {
    const current = games.find((g) => g.id === value);
    const choice = (id: string, label: string, sub: string, image?: string) => (
        <button
            key={id || 'default'}
            type="button"
            aria-pressed={value === id}
            onClick={() => onChange(id, '')}
            className={cn(
                'overflow-hidden rounded-lg border text-left transition-colors',
                value === id ? 'border-primary/70 bg-primary/5 ring-primary/40 ring-1' : 'border-border hover:border-foreground/20',
            )}
        >
            {image ? (
                <img src={image} alt="" loading="lazy" className="aspect-[16/10] w-full bg-black/40 object-cover" />
            ) : (
                <span className="text-subtle grid aspect-[16/10] w-full place-items-center bg-black/30 text-[11px]">{label}</span>
            )}
            <span className="block px-2.5 pt-2 text-[13px] font-semibold">{label}</span>
            <span className="text-subtle block px-2.5 pb-2.5 text-[11.5px] leading-4">{sub}</span>
        </button>
    );
    return (
        <div className="grid gap-3">
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {defaultLabel !== undefined && choice('', 'Site default', defaultLabel)}
                {games.map((g) => choice(g.id, g.name, g.description, `/images/games/${g.id}.webp`))}
                {choice('tiles', 'Flip tiles', 'No game: tap to flip, or reveal all.')}
            </div>
            {current && current.skins.length > 1 && (
                <label className="grid gap-1.5 text-[13px]">
                    <span className="field-label">Style</span>
                    <select
                        className="field h-9 w-auto pr-8 text-[13px]"
                        value={skin || current.skins[0]!.id}
                        onChange={(e) => onChange(current.id, e.target.value)}
                    >
                        {current.skins.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {studioUrl && (
                <p className="text-subtle text-[12px]">
                    Every game uses your brand colour.{' '}
                    <a href={studioUrl} target="_blank" rel="noreferrer" className="text-accent-ink font-semibold hover:underline">
                        Try them all in the game studio
                    </a>
                    .
                </p>
            )}
        </div>
    );
}
