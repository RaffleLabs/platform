import { type CatalogueItem, type Section, SectionEditor, Seg, type Settings } from '@/components/builder/section-editors';
import { Field, Toggle } from '@/components/dash/fields';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowDown,
    ArrowUp,
    BadgeCheck,
    ChevronDown,
    CircleHelp,
    Copy,
    Eye,
    EyeOff,
    GalleryHorizontal,
    Gift,
    GripVertical,
    Image as ImageIcon,
    ImageUp,
    LayoutGrid,
    ListOrdered,
    Loader2,
    type LucideIcon,
    Megaphone,
    Monitor,
    Paintbrush,
    PanelTop,
    Plus,
    Radio,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Star,
    Timer,
    Trash2,
    Trophy,
    Type,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

type Design = {
    brand: string;
    accent: string;
    background: string;
    cards: string;
    text: string;
    muted: string;
    heading_style: string;
    heading_italic: boolean | null;
    heading_upper: boolean | null;
    body_font: string;
    corners: string;
    pill_buttons: boolean;
    glow: boolean;
    button_style: string;
    card_style: string;
    image_ratio: string;
    mobile_columns: number;
    background_style: string;
    container: string;
    ticker: string[];
    ticker_scroll: boolean;
    show_wins_today: boolean;
    mobile_bar: boolean;
    activity_toasts: boolean;
    selling_fast: boolean;
    motion: boolean;
    confetti: boolean;
    reveal_style: 'tiles' | 'scratch' | 'wheel' | 'slots';
    daily_spin: boolean;
    spin_prizes: { label: string; credit_pence: number; weight: number }[];
    vip: boolean;
    vip_tiers: { name: string; min_pence: number; perk: string }[];
    menu: { label: string; link: string }[] | null;
    sections: Section[];
};
type FontOption = { value: string; label: string; family: string };

interface Props {
    theme: Design;
    fontDefaults: Record<string, { italic: boolean; upper: boolean }>;
    logoUrl: string | null;
    mediaBase: string;
    previewUrl: string;
    catalogue: CatalogueItem[];
    categories: { name: string; slug: string }[];
    options: { heading_style: FontOption[]; body_font: FontOption[]; corners: string[] };
}

const ICONS: Record<string, LucideIcon> = {
    hero: GalleryHorizontal,
    live_stats: Activity,
    competitions: LayoutGrid,
    ending_soon: Timer,
    steps: ListOrdered,
    winners: Trophy,
    verified: ShieldCheck,
    trust: BadgeCheck,
    faq: CircleHelp,
    text: Type,
    banner: ImageIcon,
    cta: Megaphone,
    live_feed: Radio,
    trustpilot: Star,
    daily_spin: Gift,
};
const brandPresets = ['#7c5cff', '#19d3e0', '#ff3fa4', '#b6f23c', '#ffc83d', '#ff6a2b', '#22c55e', '#3b82f6', '#ef4444', '#f5f5f5'];
const accentPresets = ['#ffd23d', '#ff3fa4', '#19d3e0', '#b6f23c', '#ffffff', '#ff6a2b'];
const palettes: { name: string; values: Pick<Design, 'background' | 'cards' | 'text' | 'muted'> }[] = [
    { name: 'Midnight', values: { background: '#07080c', cards: '#0f1117', text: '#ffffff', muted: '#9aa0ae' } },
    { name: 'Jet black', values: { background: '#000000', cards: '#0b0d0f', text: '#ffffff', muted: '#8d939c' } },
    { name: 'Deep sea', values: { background: '#03080a', cards: '#081114', text: '#e9f6f7', muted: '#8fa9ad' } },
    { name: 'Plum', values: { background: '#0b0612', cards: '#140c1d', text: '#ffffff', muted: '#a596b5' } },
    { name: 'Forest', values: { background: '#050a07', cards: '#0b140f', text: '#f1f7f2', muted: '#8fa597' } },
    { name: 'Light', values: { background: '#f4f5f8', cards: '#ffffff', text: '#14161c', muted: '#646a78' } },
];
const DESKTOP_WIDTH = 1280;
const newId = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');

function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

/** Loads a Google Font into the dashboard so the font pickers can show what each font looks like. */
function useFonts(families: string[]) {
    useEffect(() => {
        const href = `https://fonts.googleapis.com/css2?family=${families.join('&family=')}&display=swap`;
        if (document.querySelector(`link[data-builder-fonts]`)) return;
        const link = Object.assign(document.createElement('link'), { rel: 'stylesheet', href });
        link.dataset.builderFonts = '1';
        document.head.appendChild(link);
    }, [families]);
}

function Colour({ label, value, onChange, presets }: { label: string; value: string; onChange: (v: string) => void; presets?: string[] }) {
    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-3">
                <span className="text-[13px] font-medium">{label}</span>
                <span className="flex items-center gap-2">
                    <input
                        type="color"
                        value={value}
                        onChange={(e) => onChange(e.target.value)}
                        className="border-foreground/10 size-7 cursor-pointer rounded-md border bg-transparent"
                        aria-label={label}
                    />
                    <input
                        aria-label={`${label} hex`}
                        value={value}
                        onChange={(e) => /^#[0-9a-fA-F]{0,6}$/.test(e.target.value) && onChange(e.target.value)}
                        className="field h-8 w-24 font-mono text-xs"
                    />
                </span>
            </div>
            {presets && (
                <div className="flex flex-wrap gap-1.5">
                    {presets.map((c) => (
                        <button
                            key={c}
                            type="button"
                            onClick={() => onChange(c)}
                            aria-label={c}
                            className={cn(
                                'border-foreground/10 size-6 rounded-full border transition-transform hover:scale-110',
                                value.toLowerCase() === c && 'ring-primary ring-offset-card ring-2 ring-offset-2',
                            )}
                            style={{ background: c }}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

function Group({ title, children, sub }: { title: string; sub?: string; children: React.ReactNode }) {
    return (
        <section className="border-border grid gap-3.5 border-b px-4 py-5 last:border-0">
            <div>
                <h3 className="text-[13px] font-semibold">{title}</h3>
                {sub && <p className="text-subtle mt-0.5 text-xs">{sub}</p>}
            </div>
            {children}
        </section>
    );
}

export default function DesignPage({ theme, fontDefaults, logoUrl, mediaBase, previewUrl, catalogue, categories, options }: Props) {
    const site = usePage<SharedData>().props.site!;
    const errors = usePage().props.errors as Record<string, string>;
    const base = `/sites/${site.slug}`;
    const [design, setDesign] = useState<Design>(theme);
    const [saved, setSaved] = useState(JSON.stringify(theme));
    const [tab, setTab] = useState<'sections' | 'style' | 'header' | 'engage'>('sections');
    const [open, setOpen] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
    const [saving, setSaving] = useState(false);
    const [logo, setLogo] = useState<File | null>(null);
    const [localLogo, setLocalLogo] = useState<string | null>(null);
    const [removeLogo, setRemoveLogo] = useState(false);
    const [dragging, setDragging] = useState<number | null>(null);

    useFonts(useMemo(() => [...options.heading_style.map((f) => f.family), ...options.body_font.map((f) => f.family)], [options]));

    const dirty = JSON.stringify(design) !== saved || !!logo || removeLogo;
    const set = <K extends keyof Design>(k: K, v: Design[K]) => setDesign((d) => ({ ...d, [k]: v }));
    const setSections = (fn: (s: Section[]) => Section[]) => setDesign((d) => ({ ...d, sections: fn(d.sections) }));
    const shownLogo = removeLogo ? null : (localLogo ?? logoUrl);

    // Warn before leaving with unsaved changes.
    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty) e.preventDefault();
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    /* ---------------- Live preview: two frames, the new one swaps in once loaded (no flash) ---------------- */
    const [frames, setFrames] = useState<[string, string]>([previewUrl, '']);
    const [active, setActive] = useState(0);
    const [loading, setLoading] = useState(false);
    const refs = [useRef<HTMLIFrameElement>(null), useRef<HTMLIFrameElement>(null)];
    const pending = useRef(0);
    useEffect(() => {
        const json = JSON.stringify(design);
        const n = ++pending.current;
        setLoading(true);
        const t = window.setTimeout(async () => {
            const res = await fetch(`${base}/design/preview`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': xsrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ design: json }),
            }).catch(() => null);
            if (!res?.ok || n !== pending.current) return;
            const { url } = (await res.json()) as { url: string };
            const next = 1 - active;
            setFrames((f) => (next === 0 ? [url, f[1]] : [f[0], url]));
        }, 450);
        return () => window.clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [design]);
    const onFrameLoad = (i: number) => {
        if (i !== active && frames[i]) {
            setActive(i);
            setLoading(false);
        } else if (i === active) setLoading(false);
        sendLogo(i);
        if (open) refs[i].current?.contentWindow?.postMessage({ type: 'rl-preview-section', section: open }, '*');
    };
    const sendLogo = useCallback(
        (i?: number) => {
            if (!localLogo) return;
            (i === undefined ? refs : [refs[i]]).forEach((r) =>
                r.current?.contentWindow?.postMessage({ type: 'rl-preview-logo', src: localLogo }, '*'),
            );
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [localLogo],
    );
    useEffect(() => sendLogo(), [sendLogo]);
    // The desktop preview renders the site at a real desktop width and scales it down to fit.
    const stage = useRef<HTMLDivElement>(null);
    const [stageSize, setStageSize] = useState({ w: 0, h: 0 });
    useEffect(() => {
        if (!stage.current) return;
        const ro = new ResizeObserver(([e]) => setStageSize({ w: e.contentRect.width, h: e.contentRect.height }));
        ro.observe(stage.current);
        return () => ro.disconnect();
    }, []);
    const scale = device === 'desktop' && stageSize.w > 0 ? Math.min(1, stageSize.w / DESKTOP_WIDTH) : 1;

    const focusSection = (id: string | null) => {
        setOpen(id);
        if (id) refs[active].current?.contentWindow?.postMessage({ type: 'rl-preview-section', section: id }, '*');
    };

    /* ---------------- Saving and uploads ---------------- */
    const save = () => {
        setSaving(true);
        router.post(
            `${base}/design`,
            { design: JSON.stringify(design), logo, remove_logo: removeLogo ? 1 : 0 },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setSaved(JSON.stringify(design));
                    setLogo(null);
                    setRemoveLogo(false);
                },
                onFinish: () => setSaving(false),
            },
        );
    };
    const upload = async (file: File): Promise<string | null> => {
        const body = new FormData();
        body.append('image', file);
        const res = await fetch(`${base}/design/media`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body,
        }).catch(() => null);
        if (!res?.ok) return null;
        return ((await res.json()) as { path: string }).path;
    };
    const pickLogo = (file: File) => {
        setLogo(file);
        setRemoveLogo(false);
        const reader = new FileReader();
        reader.onload = () => setLocalLogo(typeof reader.result === 'string' ? reader.result : null);
        reader.readAsDataURL(file);
    };

    /* ---------------- Sections ---------------- */
    const move = (from: number, to: number) =>
        setSections((list) => {
            if (to < 0 || to >= list.length) return list;
            const copy = [...list];
            const [item] = copy.splice(from, 1);
            copy.splice(to, 0, item);
            return copy;
        });
    const add = (item: CatalogueItem) => {
        const s: Section = { id: newId(), type: item.type, enabled: true, settings: structuredClone(item.defaults) };
        setSections((list) => [...list, s]);
        setAdding(false);
        setOpen(s.id);
        window.setTimeout(() => document.getElementById(`sec-row-${s.id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50);
    };
    const nameOf = (type: string) => catalogue.find((c) => c.type === type)?.name ?? type;
    const summary = (s: Section) => {
        const h = (s.settings.heading as string) || '';
        return h ? `“${h}”` : (catalogue.find((c) => c.type === s.type)?.description ?? '');
    };

    const italic = design.heading_italic ?? fontDefaults[design.heading_style]?.italic ?? false;
    const upper = design.heading_upper ?? fontDefaults[design.heading_style]?.upper ?? false;
    const headingFont = options.heading_style.find((f) => f.value === design.heading_style);

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Website builder', href: `${base}/design` },
            ]}
        >
            <Head title="Website builder" />
            <div className="grid h-[calc(100svh-57px)] min-h-[620px] grid-rows-[auto_1fr] lg:grid-cols-[380px_1fr] lg:grid-rows-1">
                {/* ---------- Editor ---------- */}
                <aside className="border-border flex min-h-0 min-w-0 flex-col overflow-hidden lg:border-r">
                    <div className="border-border flex items-center justify-between gap-3 border-b px-4 py-3">
                        <div>
                            <h1 className="font-display text-[19px] leading-6 font-bold">Website builder</h1>
                            <p className={cn('text-xs', dirty ? 'text-[#fbbf24]' : 'text-subtle')}>
                                {dirty ? 'Unsaved changes' : 'All changes saved'}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            {dirty && (
                                <button
                                    type="button"
                                    className="btn btn-sm btn-ghost"
                                    onClick={() => {
                                        setDesign(JSON.parse(saved));
                                        setLogo(null);
                                        setLocalLogo(null);
                                        setRemoveLogo(false);
                                    }}
                                >
                                    Discard
                                </button>
                            )}
                            <button type="button" className="btn btn-sm btn-primary" disabled={!dirty || saving} onClick={save}>
                                {saving && <Loader2 className="size-3.5 animate-spin" />} Save
                            </button>
                        </div>
                    </div>
                    <div className="px-4 pt-3">
                        <Flash />
                        <InputError message={errors?.design ?? errors?.logo ?? Object.values(errors ?? {})[0]} />
                        <Seg
                            value={tab}
                            onChange={setTab}
                            className="mt-1"
                            options={[
                                {
                                    value: 'sections',
                                    label: (
                                        <>
                                            <LayoutGrid className="size-3.5" />
                                            Sections
                                        </>
                                    ),
                                },
                                {
                                    value: 'style',
                                    label: (
                                        <>
                                            <Paintbrush className="size-3.5" />
                                            Style
                                        </>
                                    ),
                                },
                                {
                                    value: 'header',
                                    label: (
                                        <>
                                            <PanelTop className="size-3.5" />
                                            Header
                                        </>
                                    ),
                                },
                                {
                                    value: 'engage',
                                    label: (
                                        <>
                                            <Sparkles className="size-3.5" />
                                            Engage
                                        </>
                                    ),
                                },
                            ]}
                        />
                    </div>

                    <div className="min-h-0 flex-1 overflow-y-auto pb-10">
                        {tab === 'sections' && (
                            <div className="grid grid-cols-[minmax(0,1fr)] gap-2 p-4">
                                <p className="text-subtle text-xs">
                                    Your home page, top to bottom. Drag to reorder, click to edit, use the eye to hide.
                                </p>
                                {design.sections.map((s, i) => {
                                    const Icon = ICONS[s.type] ?? LayoutGrid;
                                    const isOpen = open === s.id;
                                    const item = catalogue.find((c) => c.type === s.type);
                                    return (
                                        <div
                                            key={s.id}
                                            id={`sec-row-${s.id}`}
                                            draggable={!isOpen}
                                            onDragStart={() => setDragging(i)}
                                            onDragOver={(e) => {
                                                e.preventDefault();
                                                if (dragging !== null && dragging !== i) {
                                                    move(dragging, i);
                                                    setDragging(i);
                                                }
                                            }}
                                            onDragEnd={() => setDragging(null)}
                                            className={cn(
                                                'bg-card rounded-xl border transition-all',
                                                isOpen
                                                    ? 'border-primary/40 shadow-[0_0_0_3px_rgba(180,240,60,.08)]'
                                                    : 'border-border hover:border-foreground/15',
                                                !s.enabled && 'opacity-55',
                                                dragging === i && 'scale-[.98] opacity-60',
                                            )}
                                        >
                                            <div className="flex items-center gap-2 p-2.5">
                                                <GripVertical className="text-subtle size-4 flex-none cursor-grab" />
                                                <span className="bg-primary/10 text-primary grid size-8 flex-none place-items-center rounded-lg">
                                                    <Icon className="size-4" />
                                                </span>
                                                <button
                                                    type="button"
                                                    className="min-w-0 flex-1 text-left"
                                                    onClick={() => focusSection(isOpen ? null : s.id)}
                                                >
                                                    <span className="block text-[13px] font-semibold">{nameOf(s.type)}</span>
                                                    <span className="text-subtle block truncate text-[11.5px]">{summary(s)}</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    className="text-subtle hover:bg-foreground/5 hover:text-foreground grid size-7 place-items-center rounded-md"
                                                    onClick={() =>
                                                        setSections((l) => l.map((x) => (x.id === s.id ? { ...x, enabled: !x.enabled } : x)))
                                                    }
                                                    aria-label={s.enabled ? 'Hide section' : 'Show section'}
                                                    title={s.enabled ? 'Hide' : 'Show'}
                                                >
                                                    {s.enabled ? <Eye className="size-4" /> : <EyeOff className="size-4" />}
                                                </button>
                                                <button
                                                    type="button"
                                                    className="text-subtle hover:bg-foreground/5 hover:text-foreground grid size-7 place-items-center rounded-md"
                                                    onClick={() => focusSection(isOpen ? null : s.id)}
                                                    aria-label="Edit"
                                                >
                                                    <ChevronDown className={cn('size-4 transition-transform', isOpen && 'rotate-180')} />
                                                </button>
                                            </div>
                                            {isOpen && (
                                                <div className="border-border grid gap-3.5 border-t p-3.5">
                                                    <SectionEditor
                                                        section={s}
                                                        categories={categories}
                                                        mediaBase={mediaBase}
                                                        upload={upload}
                                                        onChange={(settings: Settings) =>
                                                            setSections((l) => l.map((x) => (x.id === s.id ? { ...x, settings } : x)))
                                                        }
                                                    />
                                                    <div className="border-border flex flex-wrap items-center gap-1.5 border-t pt-3">
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-ghost"
                                                            onClick={() => move(i, i - 1)}
                                                            disabled={i === 0}
                                                        >
                                                            <ArrowUp className="size-3.5" /> Up
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-ghost"
                                                            onClick={() => move(i, i + 1)}
                                                            disabled={i === design.sections.length - 1}
                                                        >
                                                            <ArrowDown className="size-3.5" /> Down
                                                        </button>
                                                        {item?.multiple && (
                                                            <button
                                                                type="button"
                                                                className="btn btn-sm btn-ghost"
                                                                onClick={() =>
                                                                    setSections((l) => {
                                                                        const c = [...l];
                                                                        c.splice(i + 1, 0, { ...structuredClone(s), id: newId() });
                                                                        return c;
                                                                    })
                                                                }
                                                            >
                                                                <Copy className="size-3.5" /> Duplicate
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-ghost ml-auto text-[#f87171]"
                                                            onClick={() => {
                                                                setSections((l) => l.filter((x) => x.id !== s.id));
                                                                setOpen(null);
                                                            }}
                                                        >
                                                            <Trash2 className="size-3.5" /> Remove
                                                        </button>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                                {design.sections.length === 0 && (
                                    <p className="text-muted-foreground border-foreground/10 rounded-xl border border-dashed p-6 text-center text-sm">
                                        Your home page is empty. Add a section to get started.
                                    </p>
                                )}
                                <button
                                    type="button"
                                    className="btn mt-1 w-full justify-center border-dashed"
                                    onClick={() => setAdding(true)}
                                    disabled={design.sections.length >= 24}
                                >
                                    <Plus className="size-4" /> Add a section
                                </button>
                            </div>
                        )}

                        {tab === 'style' && (
                            <>
                                <Group title="Logo" sub="In your header, footer and browser tab.">
                                    <label
                                        className="hover:border-primary/60 group border-foreground/15 grid cursor-pointer place-items-center gap-2 rounded-xl border border-dashed p-4 text-center transition-colors"
                                        onDragOver={(e) => e.preventDefault()}
                                        onDrop={(e) => {
                                            e.preventDefault();
                                            const f = e.dataTransfer.files?.[0];
                                            if (f) pickLogo(f);
                                        }}
                                    >
                                        {shownLogo ? (
                                            <span className="grid h-20 w-full place-items-center rounded-lg bg-[repeating-conic-gradient(#ffffff0d_0%_25%,transparent_0%_50%)] bg-[length:16px_16px] p-2">
                                                <img src={shownLogo} alt="Your logo" className="h-16 w-auto max-w-full object-contain" />
                                            </span>
                                        ) : (
                                            <span className="bg-primary/10 text-primary grid size-11 place-items-center rounded-xl">
                                                <ImageUp className="size-5" />
                                            </span>
                                        )}
                                        <span className="text-sm font-semibold">
                                            {shownLogo ? 'Drop a new file or click to replace' : 'Upload your logo'}
                                        </span>
                                        <span className="text-subtle text-xs">
                                            PNG, SVG, WebP or JPG, up to 2 MB. Transparent background looks best.
                                        </span>
                                        <input
                                            type="file"
                                            className="sr-only"
                                            accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                            aria-label="Upload a logo"
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];
                                                if (f) pickLogo(f);
                                                e.target.value = '';
                                            }}
                                        />
                                    </label>
                                    {(logoUrl || logo) && !removeLogo && (
                                        <button
                                            type="button"
                                            className="btn btn-sm w-fit"
                                            onClick={() => {
                                                setLogo(null);
                                                setLocalLogo(null);
                                                setRemoveLogo(!!logoUrl);
                                            }}
                                        >
                                            <X className="size-3.5" /> Remove logo
                                        </button>
                                    )}
                                    {removeLogo && (
                                        <p className="text-subtle text-xs">
                                            Removed when you save.{' '}
                                            <button type="button" className="text-primary hover:underline" onClick={() => setRemoveLogo(false)}>
                                                Undo
                                            </button>
                                        </p>
                                    )}
                                </Group>

                                <Group title="Colours" sub="Your brand colour drives buttons, prices, frames and glow.">
                                    <Colour label="Brand" value={design.brand} onChange={(v) => set('brand', v)} presets={brandPresets} />
                                    <Colour label="Highlight" value={design.accent} onChange={(v) => set('accent', v)} presets={accentPresets} />
                                    <p className="text-subtle -mt-1 text-xs">Used for sale badges, “most popular” and money paid out.</p>
                                    <div className="grid grid-cols-3 gap-1.5">
                                        {palettes.map((p) => (
                                            <button
                                                key={p.name}
                                                type="button"
                                                onClick={() => setDesign((d) => ({ ...d, ...p.values }))}
                                                className={cn(
                                                    'flex items-center gap-2 rounded-lg border px-2 py-2 text-left text-[11.5px] font-medium transition-colors',
                                                    design.background === p.values.background
                                                        ? 'border-primary/60 bg-primary/5'
                                                        : 'border-border hover:border-foreground/20',
                                                )}
                                            >
                                                <span
                                                    className="border-foreground/15 size-4 flex-none rounded border"
                                                    style={{
                                                        background: `linear-gradient(135deg, ${p.values.background} 50%, ${p.values.cards} 50%)`,
                                                    }}
                                                />
                                                {p.name}
                                            </button>
                                        ))}
                                    </div>
                                    <Colour label="Page" value={design.background} onChange={(v) => set('background', v)} />
                                    <Colour label="Cards" value={design.cards} onChange={(v) => set('cards', v)} />
                                    <Colour label="Text" value={design.text} onChange={(v) => set('text', v)} />
                                    <Colour label="Secondary text" value={design.muted} onChange={(v) => set('muted', v)} />
                                    <Field label="Background effect">
                                        <Seg
                                            value={design.background_style}
                                            onChange={(v) => set('background_style', v)}
                                            options={[
                                                { value: 'plain', label: 'Plain' },
                                                { value: 'glow', label: 'Glow' },
                                                { value: 'grid', label: 'Grid' },
                                            ]}
                                        />
                                    </Field>
                                </Group>

                                <Group title="Fonts">
                                    <Field label="Headings">
                                        <div className="grid max-h-64 grid-cols-2 gap-1.5 overflow-y-auto pr-1">
                                            {options.heading_style.map((f) => (
                                                <button
                                                    key={f.value}
                                                    type="button"
                                                    onClick={() =>
                                                        setDesign((d) => ({
                                                            ...d,
                                                            heading_style: f.value,
                                                            heading_italic: null,
                                                            heading_upper: null,
                                                        }))
                                                    }
                                                    className={cn(
                                                        'rounded-lg border px-2.5 py-2 text-left transition-colors',
                                                        design.heading_style === f.value
                                                            ? 'border-primary/60 bg-primary/5'
                                                            : 'border-border hover:border-foreground/20',
                                                    )}
                                                >
                                                    <span
                                                        className="block truncate text-[17px] leading-6"
                                                        style={{
                                                            fontFamily: `"${f.label}"`,
                                                            fontStyle: fontDefaults[f.value]?.italic ? 'italic' : 'normal',
                                                            textTransform: fontDefaults[f.value]?.upper ? 'uppercase' : 'none',
                                                            fontWeight: 800,
                                                        }}
                                                    >
                                                        Win big
                                                    </span>
                                                    <span className="text-subtle block truncate text-[10.5px]">{f.label}</span>
                                                </button>
                                            ))}
                                        </div>
                                    </Field>
                                    <div className="border-border bg-foreground/[.02] rounded-lg border px-3 py-3 text-center">
                                        <span
                                            className="text-[24px] leading-7"
                                            style={{
                                                fontFamily: `"${headingFont?.label}"`,
                                                fontStyle: italic ? 'italic' : 'normal',
                                                textTransform: upper ? 'uppercase' : 'none',
                                                fontWeight: 800,
                                            }}
                                        >
                                            Live <span style={{ color: design.brand }}>competitions</span>
                                        </span>
                                    </div>
                                    <Toggle checked={italic} onChange={(v) => set('heading_italic', v)} label="Italic headings" />
                                    <Toggle checked={upper} onChange={(v) => set('heading_upper', v)} label="Capital letters" />
                                    <Field label="Body text">
                                        <select
                                            className="field"
                                            value={design.body_font}
                                            onChange={(e) => set('body_font', e.target.value)}
                                            style={{ fontFamily: `"${options.body_font.find((f) => f.value === design.body_font)?.label}"` }}
                                        >
                                            {options.body_font.map((f) => (
                                                <option key={f.value} value={f.value}>
                                                    {f.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </Group>

                                <Group title="Buttons and corners">
                                    <Field label="Button style">
                                        <Seg
                                            value={design.button_style}
                                            onChange={(v) => set('button_style', v)}
                                            options={[
                                                { value: 'solid', label: 'Solid' },
                                                { value: 'gradient', label: 'Gradient' },
                                                { value: 'outline', label: 'Outline' },
                                            ]}
                                        />
                                    </Field>
                                    <Toggle checked={design.pill_buttons} onChange={(v) => set('pill_buttons', v)} label="Round (pill) buttons" />
                                    <Toggle
                                        checked={design.glow}
                                        onChange={(v) => set('glow', v)}
                                        label="Glow"
                                        sub="A soft glow on buttons, prices and featured cards."
                                    />
                                    <Field label="Corners">
                                        <Seg
                                            value={design.corners}
                                            onChange={(v) => set('corners', v)}
                                            options={[
                                                { value: 'sharp', label: 'Sharp' },
                                                { value: 'rounded', label: 'Rounded' },
                                                { value: 'extra', label: 'Extra round' },
                                            ]}
                                        />
                                    </Field>
                                </Group>

                                <Group title="Competition cards">
                                    <Field label="Card style">
                                        <Seg
                                            value={design.card_style}
                                            onChange={(v) => set('card_style', v)}
                                            options={[
                                                { value: 'bordered', label: 'Bordered' },
                                                { value: 'glass', label: 'Glass' },
                                                { value: 'flat', label: 'Flat' },
                                                { value: 'raised', label: 'Raised' },
                                            ]}
                                        />
                                    </Field>
                                    <Field label="Picture shape">
                                        <Seg
                                            value={design.image_ratio}
                                            onChange={(v) => set('image_ratio', v)}
                                            options={[
                                                { value: 'square', label: 'Square' },
                                                { value: 'portrait', label: 'Tall' },
                                                { value: 'landscape', label: 'Wide' },
                                            ]}
                                        />
                                    </Field>
                                    <Field label="Cards per row on phones" hint="Two per row shows more at once, with less detail on each card.">
                                        <Seg
                                            value={design.mobile_columns}
                                            onChange={(v) => set('mobile_columns', v)}
                                            options={[
                                                { value: 1, label: 'One' },
                                                { value: 2, label: 'Two' },
                                            ]}
                                        />
                                    </Field>
                                    <Field label="Page width">
                                        <Seg
                                            value={design.container}
                                            onChange={(v) => set('container', v)}
                                            options={[
                                                { value: 'normal', label: 'Normal' },
                                                { value: 'wide', label: 'Wide' },
                                            ]}
                                        />
                                    </Field>
                                </Group>
                            </>
                        )}

                        {tab === 'engage' && (
                            <>
                                <Group title="Live activity" sub="Make the site feel busy, using only real entries and wins.">
                                    <Toggle
                                        checked={design.activity_toasts}
                                        onChange={(v) => set('activity_toasts', v)}
                                        label="“Just entered” pop-ups"
                                        sub="Small pop-ups like “Jo B. entered with 10 tickets”, from real orders in the last two hours."
                                    />
                                    <Toggle
                                        checked={design.selling_fast}
                                        onChange={(v) => set('selling_fast', v)}
                                        label="“Selling fast” badges"
                                        sub="On competitions with 25+ tickets (or 5%) sold in the last day."
                                    />
                                    <p className="text-subtle text-xs">
                                        Add the Live activity section on the Sections tab for a scrolling feed on your home page.
                                    </p>
                                </Group>
                                <Group
                                    title="Instant win reveal"
                                    sub="How players reveal their instant wins after paying. The result is fixed at payment either way."
                                >
                                    <div className="grid grid-cols-2 gap-1.5">
                                        {(
                                            [
                                                ['scratch', 'Scratch cards', 'Scratch the foil off each ticket'],
                                                ['wheel', 'Prize wheel', 'Spin a wheel for each ticket'],
                                                ['slots', 'Slot machine', 'Three reels, three trophies wins'],
                                                ['tiles', 'Flip tiles', 'Tap to flip, or reveal all'],
                                            ] as const
                                        ).map(([v, l, d]) => (
                                            <button
                                                key={v}
                                                type="button"
                                                onClick={() => set('reveal_style', v)}
                                                className={cn(
                                                    'rounded-lg border px-3 py-2.5 text-left transition-colors',
                                                    design.reveal_style === v
                                                        ? 'border-primary/60 bg-primary/5'
                                                        : 'border-border hover:border-foreground/20',
                                                )}
                                            >
                                                <span className="block text-[13px] font-semibold">{l}</span>
                                                <span className="text-subtle block text-[11.5px]">{d}</span>
                                            </button>
                                        ))}
                                    </div>
                                </Group>
                                <Group title="Motion">
                                    <Toggle
                                        checked={design.motion}
                                        onChange={(v) => set('motion', v)}
                                        label="Animations"
                                        sub="Cards that tilt and shine, pulsing buttons, bars that fill. Visitors who turn motion off on their phone never see it."
                                    />
                                    <Toggle
                                        checked={design.confetti}
                                        onChange={(v) => set('confetti', v)}
                                        label="Confetti"
                                        sub="On instant wins, spin prizes and live draw results."
                                    />
                                </Group>
                                <Group
                                    title="Daily free spin"
                                    sub="Signed-in players spin once a day for free site credit. Free to play, so it’s a free prize draw."
                                >
                                    <Toggle
                                        checked={design.daily_spin}
                                        onChange={(v) => set('daily_spin', v)}
                                        label="Daily free spin"
                                        sub="Adds a Free spin page and menu link."
                                    />
                                    {design.daily_spin && (
                                        <>
                                            <div className="grid gap-2">
                                                <div className="text-subtle grid grid-cols-[1fr_74px_64px_24px] gap-2 text-[11px] font-medium">
                                                    <span>Segment</span>
                                                    <span>Credit (£)</span>
                                                    <span>Odds</span>
                                                    <span />
                                                </div>
                                                {design.spin_prizes.map((p, i) => (
                                                    <div key={i} className="grid grid-cols-[1fr_74px_64px_24px] items-center gap-2">
                                                        <input
                                                            className="field h-8 text-xs"
                                                            maxLength={24}
                                                            value={p.label}
                                                            aria-label="Segment label"
                                                            onChange={(e) =>
                                                                set(
                                                                    'spin_prizes',
                                                                    design.spin_prizes.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)),
                                                                )
                                                            }
                                                        />
                                                        <input
                                                            className="field h-8 text-xs"
                                                            inputMode="decimal"
                                                            aria-label="Credit in pounds"
                                                            defaultValue={(p.credit_pence / 100).toFixed(2)}
                                                            onBlur={(e) => {
                                                                const pence = Math.max(
                                                                    0,
                                                                    Math.min(2000, Math.round(parseFloat(e.target.value || '0') * 100) || 0),
                                                                );
                                                                e.target.value = (pence / 100).toFixed(2);
                                                                set(
                                                                    'spin_prizes',
                                                                    design.spin_prizes.map((x, j) => (j === i ? { ...x, credit_pence: pence } : x)),
                                                                );
                                                            }}
                                                        />
                                                        <input
                                                            className="field h-8 text-xs"
                                                            type="number"
                                                            min={0}
                                                            max={1000}
                                                            aria-label="Odds weight"
                                                            value={p.weight}
                                                            onChange={(e) =>
                                                                set(
                                                                    'spin_prizes',
                                                                    design.spin_prizes.map((x, j) =>
                                                                        j === i ? { ...x, weight: Math.max(0, Number(e.target.value) || 0) } : x,
                                                                    ),
                                                                )
                                                            }
                                                        />
                                                        <button
                                                            type="button"
                                                            className="text-subtle hover:text-[#f87171] disabled:opacity-30"
                                                            disabled={design.spin_prizes.length <= 2}
                                                            onClick={() =>
                                                                set(
                                                                    'spin_prizes',
                                                                    design.spin_prizes.filter((_, j) => j !== i),
                                                                )
                                                            }
                                                            aria-label="Remove segment"
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    </div>
                                                ))}
                                            </div>
                                            {design.spin_prizes.length < 12 && (
                                                <button
                                                    type="button"
                                                    className="btn btn-sm w-fit"
                                                    onClick={() =>
                                                        set('spin_prizes', [
                                                            ...design.spin_prizes,
                                                            { label: 'Try again', credit_pence: 0, weight: 10 },
                                                        ])
                                                    }
                                                >
                                                    <Plus className="size-3.5" /> Add a segment
                                                </button>
                                            )}
                                            <p className="text-subtle text-xs">
                                                Odds are relative: a segment with 40 comes up four times as often as one with 10. Up to £20 per
                                                segment. Players see the chances on the spin page.
                                            </p>
                                        </>
                                    )}
                                </Group>
                                <Group title="VIP levels" sub="Levels by how much someone has entered, shown on their account page.">
                                    <Toggle checked={design.vip} onChange={(v) => set('vip', v)} label="VIP levels" />
                                    {design.vip && (
                                        <>
                                            {design.vip_tiers.map((t, i) => (
                                                <div key={i} className="border-border grid gap-1.5 rounded-lg border p-2.5">
                                                    <div className="grid grid-cols-[1fr_96px_24px] items-center gap-2">
                                                        <input
                                                            className="field h-8 text-xs"
                                                            maxLength={24}
                                                            value={t.name}
                                                            aria-label="Level name"
                                                            onChange={(e) =>
                                                                set(
                                                                    'vip_tiers',
                                                                    design.vip_tiers.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)),
                                                                )
                                                            }
                                                        />
                                                        <input
                                                            className="field h-8 text-xs disabled:opacity-60"
                                                            inputMode="decimal"
                                                            aria-label="Spent to reach, in pounds"
                                                            disabled={i === 0}
                                                            defaultValue={i === 0 ? 'From £0' : (t.min_pence / 100).toFixed(0)}
                                                            onBlur={(e) => {
                                                                const pence = Math.max(0, Math.round(parseFloat(e.target.value || '0') * 100) || 0);
                                                                set(
                                                                    'vip_tiers',
                                                                    design.vip_tiers.map((x, j) => (j === i ? { ...x, min_pence: pence } : x)),
                                                                );
                                                            }}
                                                        />
                                                        <button
                                                            type="button"
                                                            className="text-subtle hover:text-[#f87171] disabled:opacity-30"
                                                            disabled={design.vip_tiers.length <= 1}
                                                            onClick={() =>
                                                                set(
                                                                    'vip_tiers',
                                                                    design.vip_tiers.filter((_, j) => j !== i),
                                                                )
                                                            }
                                                            aria-label="Remove level"
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    </div>
                                                    <input
                                                        className="field h-8 text-xs"
                                                        maxLength={140}
                                                        placeholder="What they get"
                                                        value={t.perk}
                                                        aria-label="Perk"
                                                        onChange={(e) =>
                                                            set(
                                                                'vip_tiers',
                                                                design.vip_tiers.map((x, j) => (j === i ? { ...x, perk: e.target.value } : x)),
                                                            )
                                                        }
                                                    />
                                                </div>
                                            ))}
                                            {design.vip_tiers.length < 6 && (
                                                <button
                                                    type="button"
                                                    className="btn btn-sm w-fit"
                                                    onClick={() =>
                                                        set('vip_tiers', [
                                                            ...design.vip_tiers,
                                                            {
                                                                name: 'New level',
                                                                min_pence: (design.vip_tiers.at(-1)?.min_pence ?? 0) + 10000,
                                                                perk: '',
                                                            },
                                                        ])
                                                    }
                                                >
                                                    <Plus className="size-3.5" /> Add a level
                                                </button>
                                            )}
                                            <p className="text-subtle text-xs">
                                                The second box is how much someone has spent on entries to reach the level (£). Perks are for you to
                                                honour; the site shows them. Each card links to spending limits.
                                            </p>
                                        </>
                                    )}
                                </Group>
                            </>
                        )}

                        {tab === 'header' && (
                            <>
                                <Group title="Scrolling top bar" sub="Short messages that run across the very top of every page. Up to 8.">
                                    {design.ticker.map((m, i) => (
                                        <div key={i} className="flex items-center gap-2">
                                            <input
                                                className="field"
                                                maxLength={90}
                                                value={m}
                                                onChange={(e) =>
                                                    set(
                                                        'ticker',
                                                        design.ticker.map((x, j) => (j === i ? e.target.value : x)),
                                                    )
                                                }
                                                placeholder="Over £500,000 paid out"
                                            />
                                            <button
                                                type="button"
                                                className="text-subtle hover:text-[#f87171]"
                                                onClick={() =>
                                                    set(
                                                        'ticker',
                                                        design.ticker.filter((_, j) => j !== i),
                                                    )
                                                }
                                                aria-label="Remove message"
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        </div>
                                    ))}
                                    {design.ticker.length < 8 && (
                                        <button type="button" className="btn btn-sm w-fit" onClick={() => set('ticker', [...design.ticker, ''])}>
                                            <Plus className="size-3.5" /> Add a message
                                        </button>
                                    )}
                                    <Toggle
                                        checked={design.ticker_scroll}
                                        onChange={(v) => set('ticker_scroll', v)}
                                        label="Scroll the messages"
                                        sub="Off shows a single still message."
                                    />
                                </Group>
                                <Group title="Menu" sub="The links in your header and the menu on phones.">
                                    <Toggle
                                        checked={design.menu !== null}
                                        onChange={(v) =>
                                            set(
                                                'menu',
                                                v
                                                    ? [
                                                          { label: 'Competitions', link: '/competitions' },
                                                          ...(design.daily_spin ? [{ label: 'Free spin', link: '/spin' }] : []),
                                                          { label: 'Results', link: '/results' },
                                                          { label: 'Winners', link: '/winners' },
                                                          { label: 'How it works', link: '/how-it-works' },
                                                          { label: 'FAQs', link: '/faq' },
                                                      ]
                                                    : null,
                                            )
                                        }
                                        label="Use my own menu"
                                        sub="Off: the standard menu (Competitions, Results, Winners, How it works, FAQs)."
                                    />
                                    {design.menu && (
                                        <>
                                            {design.menu.map((m, i) => (
                                                <div key={i} className="grid grid-cols-[1fr_1.2fr_auto] items-center gap-1.5">
                                                    <input
                                                        className="field h-8 text-xs"
                                                        maxLength={24}
                                                        value={m.label}
                                                        placeholder="Label"
                                                        aria-label={`Link ${i + 1} label`}
                                                        onChange={(e) =>
                                                            set(
                                                                'menu',
                                                                design.menu!.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)),
                                                            )
                                                        }
                                                    />
                                                    <input
                                                        className="field h-8 font-mono text-[11px]"
                                                        maxLength={255}
                                                        value={m.link}
                                                        placeholder="/competitions or https://…"
                                                        aria-label={`Link ${i + 1} address`}
                                                        onChange={(e) =>
                                                            set(
                                                                'menu',
                                                                design.menu!.map((x, j) => (j === i ? { ...x, link: e.target.value } : x)),
                                                            )
                                                        }
                                                    />
                                                    <span className="flex">
                                                        <button
                                                            type="button"
                                                            className="text-subtle hover:text-foreground grid size-7 place-items-center disabled:opacity-30"
                                                            disabled={i === 0}
                                                            aria-label="Move up"
                                                            onClick={() =>
                                                                set(
                                                                    'menu',
                                                                    design.menu!.map((x, j, a) => (j === i - 1 ? a[i] : j === i ? a[i - 1] : x)),
                                                                )
                                                            }
                                                        >
                                                            <ArrowUp className="size-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="text-subtle grid size-7 place-items-center hover:text-[#f87171]"
                                                            aria-label="Remove link"
                                                            onClick={() =>
                                                                set('menu', design.menu!.length > 1 ? design.menu!.filter((_, j) => j !== i) : null)
                                                            }
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </button>
                                                    </span>
                                                </div>
                                            ))}
                                            {design.menu.length < 8 && (
                                                <button
                                                    type="button"
                                                    className="btn btn-sm w-fit"
                                                    onClick={() => set('menu', [...design.menu!, { label: '', link: '/' }])}
                                                >
                                                    <Plus className="size-3.5" /> Add a link
                                                </button>
                                            )}
                                            <p className="text-subtle text-xs">
                                                Up to 8. Use a page on your site (like /competitions?instant=1 or /spin) or a full https:// link,
                                                which opens in a new tab. Links without a label or address are dropped when you save.
                                            </p>
                                        </>
                                    )}
                                </Group>
                                <Group title="Header">
                                    <Toggle
                                        checked={design.show_wins_today}
                                        onChange={(v) => set('show_wins_today', v)}
                                        label="“Wins today” counter"
                                        sub="Shows today’s instant wins next to Log in (desktop)."
                                    />
                                </Group>
                                <Group title="Phones">
                                    <Toggle
                                        checked={design.mobile_bar}
                                        onChange={(v) => set('mobile_bar', v)}
                                        label="Bottom tab bar"
                                        sub="Home, Competitions, Winners, Basket and Account, always in reach of a thumb."
                                    />
                                    <button type="button" className="btn btn-sm w-fit" onClick={() => setDevice('mobile')}>
                                        <Smartphone className="size-3.5" /> Preview on a phone
                                    </button>
                                </Group>
                            </>
                        )}
                    </div>
                </aside>

                {/* ---------- Preview ---------- */}
                <section className="bg-sunken hidden min-h-0 flex-col lg:flex">
                    <div className="border-border flex items-center justify-between gap-3 border-b px-4 py-2.5">
                        <span className="text-muted-foreground flex items-center gap-2 text-sm">
                            {loading ? (
                                <Loader2 className="size-3.5 animate-spin" />
                            ) : (
                                <span className="live-dot size-1.5 rounded-full bg-[#4ade80]" />
                            )}
                            Live preview{dirty ? ' · not saved yet' : ''}
                        </span>
                        <div className="flex items-center gap-2">
                            <div className="seg">
                                <button
                                    type="button"
                                    className={cn(device === 'desktop' && 'on')}
                                    onClick={() => setDevice('desktop')}
                                    aria-label="Desktop preview"
                                >
                                    <Monitor className="size-3.5" /> Desktop
                                </button>
                                <button
                                    type="button"
                                    className={cn(device === 'mobile' && 'on')}
                                    onClick={() => setDevice('mobile')}
                                    aria-label="Mobile preview"
                                >
                                    <Smartphone className="size-3.5" /> Phone
                                </button>
                            </div>
                            <a href={previewUrl} target="_blank" rel="noreferrer" className="btn btn-sm">
                                View site
                            </a>
                        </div>
                    </div>
                    <div className="flex min-h-0 flex-1 justify-center overflow-hidden p-4">
                        <div
                            ref={stage}
                            className={cn(
                                'relative h-full overflow-hidden transition-[width,border-radius] duration-300',
                                device === 'desktop'
                                    ? 'border-border w-full rounded-xl border'
                                    : 'h-[min(100%,844px)] w-[390px] rounded-[44px] border-[10px] border-[#1c1d21] shadow-2xl',
                            )}
                        >
                            <div
                                className="absolute top-0 left-0 origin-top-left"
                                style={
                                    scale < 1
                                        ? { width: DESKTOP_WIDTH, height: stageSize.h / scale, transform: `scale(${scale})` }
                                        : { width: '100%', height: '100%' }
                                }
                            >
                                {frames.map((src, i) =>
                                    src ? (
                                        <iframe
                                            key={i}
                                            ref={refs[i]}
                                            title={i === active ? 'Site preview' : 'Next preview'}
                                            src={src}
                                            onLoad={() => onFrameLoad(i)}
                                            className={cn(
                                                'absolute inset-0 h-full w-full bg-[#07080c] transition-opacity duration-200',
                                                i === active ? 'z-[1] opacity-100' : 'pointer-events-none z-0 opacity-0',
                                            )}
                                        />
                                    ) : null,
                                )}
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            {/* ---------- Add a section ---------- */}
            {adding && (
                <div className="fixed inset-0 z-50 grid place-items-center bg-black/60 p-4 backdrop-blur-sm" onClick={() => setAdding(false)}>
                    <div className="rise panel max-h-[85vh] w-full max-w-2xl overflow-y-auto p-5" onClick={(e) => e.stopPropagation()}>
                        <div className="mb-4 flex items-center justify-between">
                            <div>
                                <h2 className="font-display text-lg font-bold">Add a section</h2>
                                <p className="text-subtle text-xs">It goes at the bottom of your home page. You can move it after.</p>
                            </div>
                            <button type="button" className="text-subtle hover:text-foreground" onClick={() => setAdding(false)} aria-label="Close">
                                <X className="size-5" />
                            </button>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {catalogue.map((c) => {
                                const Icon = ICONS[c.type] ?? LayoutGrid;
                                const taken = !c.multiple && design.sections.some((s) => s.type === c.type);
                                return (
                                    <button
                                        key={c.type}
                                        type="button"
                                        disabled={taken}
                                        onClick={() => add(c)}
                                        className="hover:border-primary/50 border-border hover:bg-foreground/[.02] flex items-start gap-3 rounded-xl border p-3 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        <span className="bg-primary/10 text-primary grid size-9 flex-none place-items-center rounded-lg">
                                            <Icon className="size-4" />
                                        </span>
                                        <span>
                                            <span className="block text-[13px] font-semibold">
                                                {c.name}
                                                {taken && <span className="text-subtle ml-1.5 text-[11px] font-normal">already added</span>}
                                            </span>
                                            <span className="text-subtle block text-xs">{c.description}</span>
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
