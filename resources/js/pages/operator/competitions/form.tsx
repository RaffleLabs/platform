import { Affix, Choices, Field, FormSection, Toggle } from '@/components/dash/fields';
import { GamePicker, type GameOption } from '@/components/dash/game-picker';
import { Page } from '@/components/dash/page';
import { Thumb } from '@/components/dash/thumb';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    BadgePercent,
    Check,
    Gift,
    Hash,
    ImagePlus,
    LineChart,
    ListOrdered,
    Lock,
    MonitorPlay,
    Plus,
    Shuffle,
    Tag,
    Trash2,
    Trophy,
    Zap,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';

type PrizeType = 'item' | 'cash' | 'credit';
type PrizeInput = {
    id?: number;
    kind: 'end' | 'instant';
    name: string;
    description: string;
    value: string;
    quantity: number | string;
    prize_type?: PrizeType;
};

interface CompetitionForm {
    id: number;
    published: boolean;
    status: string;
    title: string;
    subtitle: string | null;
    description: string | null;
    category_id: number | null;
    ticket_price: string;
    max_tickets: number | string;
    max_per_person: number | string;
    opens_at: string;
    closes_at: string;
    draw_mode: 'auto' | 'live';
    ticket_allocation: 'random' | 'sequential' | 'chosen';
    cash_alternative: string;
    is_featured: boolean;
    is_mystery_box: boolean;
    instant_game: string;
    instant_game_skin: string;
    sale_price: string;
    sale_ends_at: string;
    bundles: { quantity: number | string; price: string }[];
    image_url: string | null;
    gallery: { path: string; url: string | null }[];
    prizes: PrizeInput[];
}

interface Props {
    competition: CompetitionForm | null;
    categories: { id: number; name: string }[];
    games: { options: GameOption[]; site_default: string };
}

const SECTIONS = [
    { id: 'basics', title: 'Basics' },
    { id: 'end-prizes', title: 'End prizes' },
    { id: 'drawn', title: 'How it’s drawn' },
    { id: 'instant', title: 'Instant wins' },
    { id: 'tickets', title: 'Tickets & rules' },
    { id: 'page', title: 'Page & offers' },
] as const;

const TYPE_PILL: Record<PrizeType, { label: string; cls: string }> = {
    cash: { label: 'Cash', cls: 'pill-green' },
    credit: { label: 'Credit', cls: 'pill-blue' },
    item: { label: 'Prize', cls: 'pill-lime' },
};

/** "1,995.50" or "1995" -> pence; anything else -> null. */
function pence(v: string | number | null | undefined): number | null {
    if (v === null || v === undefined || v === '') {
        return null;
    }
    const n = Number(String(v).replace(/[£,\s]/g, ''));

    return Number.isFinite(n) ? Math.round(n * 100) : null;
}

export default function CompetitionFormPage({ competition, categories, games }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const locked = competition?.published ?? false;
    const form = useForm({
        title: competition?.title ?? '',
        subtitle: competition?.subtitle ?? '',
        description: competition?.description ?? '',
        category_id: competition?.category_id ?? ('' as number | ''),
        ticket_price: competition?.ticket_price ?? '',
        max_tickets: competition?.max_tickets ?? '',
        max_per_person: competition?.max_per_person ?? '',
        opens_at: competition?.opens_at ?? '',
        closes_at: competition?.closes_at ?? '',
        draw_mode: competition?.draw_mode ?? 'auto',
        ticket_allocation: competition?.ticket_allocation ?? 'random',
        cash_alternative: competition?.cash_alternative ?? '',
        is_featured: competition?.is_featured ?? false,
        is_mystery_box: competition?.is_mystery_box ?? false,
        instant_game: competition?.instant_game ?? '',
        instant_game_skin: competition?.instant_game_skin ?? '',
        sale_price: competition?.sale_price ?? '',
        sale_ends_at: competition?.sale_ends_at ?? '',
        bundles: competition?.bundles ?? ([] as { quantity: number | string; price: string }[]),
        image: null as File | null,
        gallery_keep: (competition?.gallery ?? []).map((g) => g.path),
        gallery_new: [] as File[],
        gallery_changed: false as boolean,
        prizes: competition?.prizes ?? ([{ kind: 'end', name: '', description: '', value: '', quantity: 1, prize_type: 'item' }] as PrizeInput[]),
        publish_now: false,
    });
    const { data, setData, errors } = form;
    const err = errors as Record<string, string | undefined>;

    const [preview, setPreview] = useState<string | null>(competition?.image_url ?? null);
    useEffect(() => {
        if (!data.image) {
            return;
        }
        const url = URL.createObjectURL(data.image);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [data.image]);

    const galleryUrls = useMemo(() => Object.fromEntries((competition?.gallery ?? []).map((g) => [g.path, g.url])), [competition]);
    const newPreviews = useMemo(() => data.gallery_new.map((f) => URL.createObjectURL(f)), [data.gallery_new]);
    useEffect(() => () => newPreviews.forEach((u) => URL.revokeObjectURL(u)), [newPreviews]);
    const galleryCount = data.gallery_keep.length + data.gallery_new.length;
    const addGallery = (files: FileList | null) => {
        const room = 8 - galleryCount;
        if (!files || room <= 0) {
            return;
        }
        form.setData((d) => ({ ...d, gallery_new: [...d.gallery_new, ...Array.from(files).slice(0, room)], gallery_changed: true }));
    };

    const endPrizes = data.prizes.map((p, i) => ({ p, i })).filter(({ p }) => p.kind === 'end');
    const instantPrizes = data.prizes.map((p, i) => ({ p, i })).filter(({ p }) => p.kind === 'instant');
    const setPrize = (i: number, patch: Partial<PrizeInput>) =>
        setData(
            'prizes',
            data.prizes.map((p, j) => (j === i ? { ...p, ...patch } : p)),
        );
    const addPrize = (kind: PrizeInput['kind']) =>
        setData('prizes', [
            ...data.prizes,
            { kind, name: '', description: '', value: '', quantity: kind === 'instant' ? 10 : 1, prize_type: kind === 'instant' ? 'cash' : 'item' },
        ]);
    const removePrize = (i: number) =>
        setData(
            'prizes',
            data.prizes.filter((_, j) => j !== i),
        );

    // Profit at sell-out, before card fees and VAT.
    const money = useMemo(() => {
        const price = pence(data.ticket_price) ?? 0;
        const tickets = Number(data.max_tickets) || 0;
        const sum = (kind: 'end' | 'instant') =>
            data.prizes.filter((p) => p.kind === kind).reduce((s, p) => s + (pence(p.value) ?? 0) * (Number(p.quantity) || 0), 0);
        const revenue = price * tickets;
        const end = sum('end');
        const instant = sum('instant');
        const prizes = end + instant;
        const breakEven = tickets > 0 ? Math.ceil(prizes / tickets) : null;

        return {
            price,
            tickets,
            revenue,
            end,
            instant,
            profit: revenue - prizes,
            breakEven,
            margin: revenue > 0 ? Math.round(((revenue - prizes) / revenue) * 100) : null,
        };
    }, [data.prizes, data.ticket_price, data.max_tickets]);

    const checks = [
        { ok: !!data.title.trim(), label: 'Title set' },
        { ok: !!data.closes_at, label: 'Closing time set' },
        { ok: endPrizes.some(({ p }) => p.name.trim()), label: 'At least one end prize' },
        {
            ok: instantPrizes.length === 0 || data.ticket_allocation === 'random',
            label: instantPrizes.length ? 'Random numbers with instant wins' : 'Ticket numbers chosen',
        },
        { ok: true, label: 'Free postal entry route on the page' },
        {
            ok: money.revenue === 0 || money.profit >= 0,
            label: money.revenue === 0 ? 'Profit worked out' : money.profit >= 0 ? `Profit at sell-out (${money.margin}%)` : 'Loss at sell-out',
            warn: money.revenue > 0 && money.profit < 0,
        },
        { ok: !!preview, label: 'Picture added', warn: !preview },
    ];

    const done: Record<(typeof SECTIONS)[number]['id'], boolean> = {
        basics: !!(data.title && data.ticket_price && data.max_tickets && data.closes_at),
        'end-prizes': endPrizes.some(({ p }) => p.name.trim()),
        drawn: true,
        instant: instantPrizes.every(({ p }) => p.name.trim()),
        tickets: instantPrizes.length === 0 || data.ticket_allocation === 'random',
        page: !!preview,
    };

    const [active, setActive] = useState<string>('basics');
    const observed = useRef(false);
    useEffect(() => {
        if (observed.current) {
            return;
        }
        observed.current = true;
        const io = new IntersectionObserver(
            (entries) => {
                const visible = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
                if (visible) {
                    setActive(visible.target.id);
                }
            },
            { rootMargin: '-80px 0px -55% 0px' },
        );
        SECTIONS.forEach((s) => {
            const el = document.getElementById(s.id);
            if (el) {
                io.observe(el);
            }
        });

        return () => io.disconnect();
    }, []);

    const submit = (publish: boolean) => (e?: FormEvent) => {
        e?.preventDefault();
        form.transform((d) => ({ ...d, publish_now: publish }));
        const url = competition ? `${base}/competitions/${competition.id}` : `${base}/competitions`;
        form.post(url, { forceFormData: true, preserveScroll: true });
    };

    const heading = competition ? competition.title || 'Untitled draft' : 'New competition';
    const showPublish = !locked && site.canPublish;
    const firstError = Object.values(err).find(Boolean);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Competitions', href: `${base}/competitions` },
                ...(competition ? [{ title: competition.title || 'Draft', href: `${base}/competitions/${competition.id}` }] : []),
                { title: competition ? 'Edit' : 'New', href: '#' },
            ]}
        >
            <Head title={heading} />
            <form onSubmit={submit(false)} noValidate>
                <Page width="form">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h1 className="font-display text-[26px] leading-8 font-bold">{heading}</h1>
                            <p className="text-muted-foreground mt-1 text-sm">
                                {locked
                                    ? 'Published · terms are locked in the draw record'
                                    : competition
                                      ? 'Draft · not on sale yet'
                                      : 'Draft · not saved yet'}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <Link href={competition ? `${base}/competitions/${competition.id}` : `${base}/competitions`} className="btn btn-ghost">
                                Cancel
                            </Link>
                            <button type="submit" className={cn('btn', !showPublish && 'btn-primary')} disabled={form.processing}>
                                {locked ? 'Save changes' : 'Save draft'}
                            </button>
                            {showPublish && (
                                <button type="button" className="btn btn-primary" disabled={form.processing} onClick={() => submit(true)()}>
                                    Publish
                                </button>
                            )}
                        </div>
                    </div>
                    <Flash />
                    {firstError && (
                        <div
                            className="rise flex items-start gap-2.5 rounded-xl border border-[rgba(248,113,113,.25)] bg-[rgba(248,113,113,.06)] px-4 py-3 text-[13px] text-[#fca5a5]"
                            role="alert"
                        >
                            <AlertTriangle className="mt-0.5 size-4 flex-none" />
                            <div>
                                {Object.values(err).filter(Boolean).length > 1 ? 'A few things need fixing before this can be saved:' : firstError}
                                {Object.values(err).filter(Boolean).length > 1 && (
                                    <ul className="mt-1 list-disc pl-4">
                                        {[...new Set(Object.values(err).filter(Boolean))].slice(0, 6).map((m) => (
                                            <li key={m}>{m}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>
                    )}
                    {locked && (
                        <div className="border-border bg-foreground/[.02] flex items-start gap-3 rounded-xl border px-4 py-3 text-[13px]">
                            <Lock className="text-subtle mt-0.5 size-4 flex-none" />
                            <p className="text-muted-foreground">
                                This competition is published, so its title, price, tickets, timing and prizes are locked in Verity’s record. You can
                                still change how it looks on your site and its offers.
                            </p>
                        </div>
                    )}

                    <div className="grid items-start gap-6 lg:grid-cols-[180px_minmax(0,1fr)] xl:grid-cols-[180px_minmax(0,1fr)_300px]">
                        {/* Section nav */}
                        <nav aria-label="Sections" className="sticky top-[76px] hidden flex-col gap-0.5 lg:flex">
                            {SECTIONS.map((s, i) => (
                                <a
                                    key={s.id}
                                    href={`#${s.id}`}
                                    onClick={(e) => {
                                        e.preventDefault();
                                        document.getElementById(s.id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                    }}
                                    className={cn(
                                        'flex h-[34px] items-center gap-2.5 rounded-lg px-2.5 text-[13px] font-medium transition-colors',
                                        active === s.id
                                            ? 'bg-sidebar-accent text-foreground'
                                            : 'text-muted-foreground hover:bg-foreground/[.03] hover:text-foreground',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'grid size-[18px] flex-none place-items-center rounded-full border text-[10px] font-bold transition-all',
                                            done[s.id]
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : active === s.id
                                                  ? 'border-primary text-primary'
                                                  : 'text-subtle border-foreground/15',
                                        )}
                                    >
                                        {done[s.id] ? <Check className="size-3" strokeWidth={3} /> : i + 1}
                                    </span>
                                    {s.title}
                                </a>
                            ))}
                        </nav>

                        <div className="stagger flex min-w-0 flex-col gap-5">
                            <FormSection id="basics" n={1} title="Basics" sub="What it is and when it runs." done={done.basics}>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field label="Title" htmlFor="title" error={err.title} className="sm:col-span-2">
                                        <input
                                            id="title"
                                            className="field"
                                            value={data.title}
                                            disabled={locked}
                                            onChange={(e) => setData('title', e.target.value)}
                                            placeholder="Dream home makeover — choose your prize"
                                        />
                                    </Field>
                                    <Field label="Ticket price" htmlFor="ticket_price" error={err.ticket_price} hint="Inc. VAT">
                                        <Affix prefix="£">
                                            <input
                                                id="ticket_price"
                                                inputMode="decimal"
                                                className="field"
                                                value={data.ticket_price}
                                                disabled={locked}
                                                onChange={(e) => setData('ticket_price', e.target.value)}
                                                placeholder="1.49"
                                            />
                                        </Affix>
                                    </Field>
                                    <Field label="Tickets" htmlFor="max_tickets" error={err.max_tickets}>
                                        <input
                                            id="max_tickets"
                                            inputMode="numeric"
                                            className="field"
                                            value={data.max_tickets}
                                            disabled={locked}
                                            onChange={(e) => setData('max_tickets', e.target.value.replace(/[^\d]/g, ''))}
                                            placeholder="15000"
                                        />
                                    </Field>
                                    <Field
                                        label="Max per person"
                                        htmlFor="max_per_person"
                                        error={err.max_per_person}
                                        hint="Shown on the page (DCMS code)"
                                    >
                                        <input
                                            id="max_per_person"
                                            inputMode="numeric"
                                            className="field"
                                            value={data.max_per_person}
                                            disabled={locked}
                                            onChange={(e) => setData('max_per_person', e.target.value.replace(/[^\d]/g, ''))}
                                            placeholder="250"
                                        />
                                    </Field>
                                    <Field label="Category" htmlFor="category" error={err.category_id}>
                                        <select
                                            id="category"
                                            className="field"
                                            value={data.category_id}
                                            onChange={(e) => setData('category_id', e.target.value === '' ? '' : Number(e.target.value))}
                                        >
                                            <option value="">None</option>
                                            {categories.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field label="Opens" htmlFor="opens_at" error={err.opens_at} hint="Leave empty to open as soon as it’s published">
                                        <input
                                            id="opens_at"
                                            type="datetime-local"
                                            className="field [color-scheme:dark]"
                                            value={data.opens_at}
                                            disabled={locked}
                                            onChange={(e) => setData('opens_at', e.target.value)}
                                        />
                                    </Field>
                                    <Field label="Closes" htmlFor="closes_at" error={err.closes_at} hint="UK time">
                                        <input
                                            id="closes_at"
                                            type="datetime-local"
                                            className="field [color-scheme:dark]"
                                            value={data.closes_at}
                                            disabled={locked}
                                            onChange={(e) => setData('closes_at', e.target.value)}
                                        />
                                    </Field>
                                </div>
                            </FormSection>

                            <FormSection
                                id="end-prizes"
                                n={2}
                                title="End prizes"
                                sub="Verity always picks who wins. This is what they win."
                                done={done['end-prizes']}
                            >
                                <Choices
                                    label="Prize format"
                                    value="fixed"
                                    onChange={() => undefined}
                                    disabled={locked}
                                    options={[
                                        { value: 'fixed', title: 'Fixed prizes', body: '1st, 2nd, 3rd in order', icon: Trophy },
                                        {
                                            value: 'choice',
                                            title: 'Prize Choice',
                                            body: 'Entrants rank a pool; winners get their best left',
                                            icon: Gift,
                                            soon: true,
                                        },
                                        {
                                            value: 'jackpot',
                                            title: 'Growing jackpot',
                                            body: 'A base plus a share of sales, capped',
                                            icon: LineChart,
                                            soon: true,
                                        },
                                    ]}
                                />
                                <div className="flex flex-col gap-2">
                                    {endPrizes.map(({ p, i }, n) => (
                                        <div
                                            key={i}
                                            className="fade-in grid grid-cols-[26px_minmax(0,1fr)_110px_64px_34px] items-start gap-2 sm:grid-cols-[26px_minmax(0,1fr)_140px_80px_34px]"
                                        >
                                            <span
                                                className="text-subtle bg-foreground/[.04] mt-2 grid size-[22px] place-items-center rounded-md text-[11px] font-bold"
                                                title={`Prize ${n + 1}`}
                                            >
                                                {n + 1}
                                            </span>
                                            <div>
                                                <input
                                                    className="field"
                                                    aria-label={`Prize ${n + 1} name`}
                                                    value={p.name}
                                                    disabled={locked}
                                                    onChange={(e) => setPrize(i, { name: e.target.value })}
                                                    placeholder={n === 0 ? '£15,000 home makeover' : 'Prize name'}
                                                />
                                                {err[`prizes.${i}.name`] && <p className="mt-1 text-xs text-[#f87171]">{err[`prizes.${i}.name`]}</p>}
                                            </div>
                                            <Affix prefix="£">
                                                <input
                                                    className="field"
                                                    aria-label="Value"
                                                    inputMode="decimal"
                                                    value={p.value}
                                                    disabled={locked}
                                                    onChange={(e) => setPrize(i, { value: e.target.value })}
                                                    placeholder="Value"
                                                />
                                            </Affix>
                                            <input
                                                className="field text-center"
                                                aria-label="Quantity"
                                                inputMode="numeric"
                                                value={p.quantity}
                                                disabled={locked}
                                                onChange={(e) => setPrize(i, { quantity: e.target.value.replace(/[^\d]/g, '') })}
                                            />
                                            <button
                                                type="button"
                                                className="btn btn-ghost size-9 px-0"
                                                disabled={locked || endPrizes.length === 1}
                                                onClick={() => removePrize(i)}
                                                aria-label={`Remove prize ${n + 1}`}
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                                <div className="flex flex-wrap items-end justify-between gap-4">
                                    <button type="button" className="btn btn-sm" disabled={locked} onClick={() => addPrize('end')}>
                                        <Plus className="size-3.5" /> Add prize
                                    </button>
                                    <Field label="Cash alternative" htmlFor="cash_alternative" error={err.cash_alternative} className="w-[200px]">
                                        <Affix prefix="£">
                                            <input
                                                id="cash_alternative"
                                                className="field"
                                                inputMode="decimal"
                                                value={data.cash_alternative}
                                                disabled={locked}
                                                onChange={(e) => setData('cash_alternative', e.target.value)}
                                                placeholder="Optional"
                                            />
                                        </Affix>
                                    </Field>
                                </div>
                            </FormSection>

                            <FormSection id="drawn" n={3} title="How it’s drawn" sub="Fixed once published." done={done.drawn}>
                                <Choices
                                    label="Draw method"
                                    value={data.draw_mode}
                                    onChange={(v) => setData('draw_mode', v)}
                                    disabled={locked}
                                    options={[
                                        { value: 'auto', title: 'Auto draw', body: 'The moment it closes', icon: Zap },
                                        { value: 'live', title: 'Live draw', body: 'Reveal the winner on stream', icon: MonitorPlay },
                                        {
                                            value: 'external' as 'auto',
                                            title: 'External',
                                            body: 'Your own tool, on a livestream',
                                            icon: Shuffle,
                                            soon: true,
                                        },
                                    ]}
                                />
                                <p className="text-subtle text-xs leading-5">
                                    Either way, Verity commits to a future drand round before the first ticket sells, so nobody, including you, can
                                    pick or change the winner. Anyone can check the draw afterwards on your verification page.
                                </p>
                            </FormSection>

                            <FormSection
                                id="instant"
                                n={4}
                                title="Instant wins"
                                sub="Sealed before the first ticket sells."
                                done={done.instant}
                                aside={
                                    instantPrizes.length > 0 ? (
                                        <span className="pill pill-lime pill-plain">
                                            {instantPrizes.reduce((s, { p }) => s + (Number(p.quantity) || 0), 0)} prizes
                                        </span>
                                    ) : undefined
                                }
                            >
                                <div className="mb-3">
                                    <Toggle
                                        checked={data.is_mystery_box}
                                        onChange={(v) => setData('is_mystery_box', v)}
                                        disabled={locked}
                                        label="Mystery box: every ticket wins"
                                        sub={
                                            data.is_mystery_box
                                                ? `Every ticket wins one prize from the pool below, so the instant prizes must add up to exactly ${Number(data.max_tickets || 0).toLocaleString('en-GB')} (now ${instantPrizes.reduce((s, { p }) => s + (Number(p.quantity) || 0), 0).toLocaleString('en-GB')}).`
                                                : 'A lucky-dip box: every ticket opens one prize from a pool you set, from small to big. An end prize is optional.'
                                        }
                                    />
                                </div>
                                {instantPrizes.length === 0 ? (
                                    <div className="border-foreground/10 flex flex-col items-center rounded-xl border border-dashed px-6 py-8 text-center">
                                        <Zap className="text-primary size-5" />
                                        <p className="mt-2 text-[13px] font-semibold">No instant wins</p>
                                        <p className="text-subtle mt-1 max-w-sm text-xs">
                                            Hide cash, site credit or prizes among the ticket numbers. They’re revealed the moment a ticket is bought.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="border-border overflow-hidden rounded-xl border">
                                        <table className="tbl">
                                            <thead>
                                                <tr>
                                                    <th>Prize</th>
                                                    <th className="w-[130px]">Type</th>
                                                    <th className="w-[110px]">Value</th>
                                                    <th className="w-[80px]">Qty</th>
                                                    <th className="w-[90px] text-right">Cost</th>
                                                    <th className="w-10">
                                                        <span className="sr-only">Actions</span>
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {instantPrizes.map(({ p, i }) => (
                                                    <tr key={i} className="fade-in">
                                                        <td className="py-2">
                                                            <input
                                                                className="field h-8"
                                                                aria-label="Instant prize name"
                                                                value={p.name}
                                                                disabled={locked}
                                                                onChange={(e) => setPrize(i, { name: e.target.value })}
                                                                placeholder="£50 cash"
                                                            />
                                                        </td>
                                                        <td className="py-2">
                                                            {locked ? (
                                                                <span className={cn('pill', TYPE_PILL[p.prize_type ?? 'item'].cls)}>
                                                                    {TYPE_PILL[p.prize_type ?? 'item'].label}
                                                                </span>
                                                            ) : (
                                                                <select
                                                                    className="field h-8"
                                                                    aria-label="Prize type"
                                                                    value={p.prize_type ?? 'item'}
                                                                    onChange={(e) => setPrize(i, { prize_type: e.target.value as PrizeType })}
                                                                >
                                                                    <option value="cash">Cash</option>
                                                                    <option value="credit">Site credit</option>
                                                                    <option value="item">Prize</option>
                                                                </select>
                                                            )}
                                                        </td>
                                                        <td className="py-2">
                                                            <Affix prefix="£">
                                                                <input
                                                                    className="field h-8"
                                                                    aria-label="Value"
                                                                    inputMode="decimal"
                                                                    value={p.value}
                                                                    disabled={locked}
                                                                    onChange={(e) => setPrize(i, { value: e.target.value })}
                                                                />
                                                            </Affix>
                                                        </td>
                                                        <td className="py-2">
                                                            <input
                                                                className="field h-8 text-center"
                                                                aria-label="Quantity"
                                                                inputMode="numeric"
                                                                value={p.quantity}
                                                                disabled={locked}
                                                                onChange={(e) => setPrize(i, { quantity: e.target.value.replace(/[^\d]/g, '') })}
                                                            />
                                                        </td>
                                                        <td className="py-2 text-right font-medium tabular-nums">
                                                            {formatPence((pence(p.value) ?? 0) * (Number(p.quantity) || 0), '£0')}
                                                        </td>
                                                        <td className="py-2 pr-2">
                                                            <button
                                                                type="button"
                                                                className="btn btn-ghost size-8 px-0"
                                                                disabled={locked}
                                                                onClick={() => removePrize(i)}
                                                                aria-label="Remove instant win"
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                <div>
                                    <button type="button" className="btn btn-sm" disabled={locked} onClick={() => addPrize('instant')}>
                                        <Plus className="size-3.5" /> Add instant win
                                    </button>
                                </div>
                                {data.prizes.some((p) => p.kind === 'instant') && (
                                    <div className="grid gap-2 border-t pt-4">
                                        <span className="field-label">Game players use to reveal their tickets</span>
                                        <GamePicker
                                            games={games.options}
                                            value={data.instant_game}
                                            skin={data.instant_game_skin}
                                            onChange={(game, skin) => setData((d) => ({ ...d, instant_game: game, instant_game_skin: skin }))}
                                            defaultLabel={`Your site’s default: ${games.options.find((g) => g.id === games.site_default)?.name ?? 'Flip tiles'}`}
                                        />
                                        <p className="text-subtle text-[12px]">
                                            You can change the game after publishing. The results stay the same.
                                        </p>
                                    </div>
                                )}
                            </FormSection>

                            <FormSection id="tickets" n={5} title="Tickets & rules" done={done.tickets}>
                                <Choices
                                    label="Ticket numbers"
                                    value={data.ticket_allocation}
                                    onChange={(v) => setData('ticket_allocation', v)}
                                    disabled={locked}
                                    options={[
                                        { value: 'random', title: 'Random numbers', body: 'Required with instant wins', icon: Shuffle },
                                        {
                                            value: 'chosen',
                                            title: 'Pick your numbers',
                                            body: 'End draws only',
                                            icon: Hash,
                                            disabled: instantPrizes.length > 0,
                                        },
                                        {
                                            value: 'sequential',
                                            title: 'Sequential',
                                            body: 'End draws only',
                                            icon: ListOrdered,
                                            disabled: instantPrizes.length > 0,
                                        },
                                    ]}
                                />
                                {err.ticket_allocation && <p className="text-xs text-[#f87171]">{err.ticket_allocation}</p>}
                                <div className="divide-border divide-y">
                                    <Toggle
                                        checked
                                        label="Free postal entry"
                                        sub="Address and rules on the page and in the T&Cs. Always on."
                                        disabled
                                    />
                                    <div className="pt-3">
                                        <Toggle
                                            checked={data.is_featured}
                                            onChange={(v) => setData('is_featured', v)}
                                            label="Feature on the home page"
                                            sub="Shown as the big competition at the top of your site"
                                        />
                                    </div>
                                </div>
                            </FormSection>

                            <FormSection
                                id="page"
                                n={6}
                                title="Page & offers"
                                sub="How it looks on your site. You can change these after publishing."
                                done={done.page}
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field label="Subtitle" htmlFor="subtitle" error={err.subtitle} className="sm:col-span-2">
                                        <input
                                            id="subtitle"
                                            className="field"
                                            value={data.subtitle ?? ''}
                                            onChange={(e) => setData('subtitle', e.target.value)}
                                            placeholder="Choose your prize · cash alternative available"
                                        />
                                    </Field>
                                    <Field label="Description" htmlFor="description" error={err.description} className="sm:col-span-2">
                                        <textarea
                                            id="description"
                                            rows={6}
                                            className="field"
                                            value={data.description ?? ''}
                                            onChange={(e) => setData('description', e.target.value)}
                                            placeholder="What’s included, delivery, and anything entrants should know."
                                        />
                                    </Field>
                                    <Field
                                        label="Sale price"
                                        htmlFor="sale_price"
                                        error={err.sale_price}
                                        hint="Optional. Lower than the ticket price."
                                    >
                                        <Affix prefix="£">
                                            <input
                                                id="sale_price"
                                                className="field"
                                                inputMode="decimal"
                                                value={data.sale_price}
                                                onChange={(e) => setData('sale_price', e.target.value)}
                                            />
                                        </Affix>
                                    </Field>
                                    <Field label="Sale ends" htmlFor="sale_ends_at" error={err.sale_ends_at}>
                                        <input
                                            id="sale_ends_at"
                                            type="datetime-local"
                                            className="field [color-scheme:dark]"
                                            value={data.sale_ends_at}
                                            onChange={(e) => setData('sale_ends_at', e.target.value)}
                                        />
                                    </Field>
                                </div>
                                <div>
                                    <div className="mb-2 flex items-center justify-between">
                                        <span className="field-label mb-0 flex items-center gap-1.5">
                                            <BadgePercent className="size-3.5" /> Multi-buy bundles
                                        </span>
                                        <button
                                            type="button"
                                            className="btn btn-sm"
                                            disabled={data.bundles.length >= 6}
                                            onClick={() => setData('bundles', [...data.bundles, { quantity: '', price: '' }])}
                                        >
                                            <Plus className="size-3.5" /> Add bundle
                                        </button>
                                    </div>
                                    {data.bundles.length === 0 ? (
                                        <p className="text-subtle text-xs">
                                            E.g. 10 tickets for £15. Shown as quick-pick buttons on the competition page.
                                        </p>
                                    ) : (
                                        <div className="flex flex-col gap-2">
                                            {data.bundles.map((b, i) => (
                                                <div key={i} className="fade-in grid grid-cols-[1fr_1fr_34px] items-start gap-2">
                                                    <Affix suffix="tickets">
                                                        <input
                                                            className="field"
                                                            aria-label="Tickets in bundle"
                                                            inputMode="numeric"
                                                            value={b.quantity}
                                                            onChange={(e) =>
                                                                setData(
                                                                    'bundles',
                                                                    data.bundles.map((x, j) =>
                                                                        j === i ? { ...x, quantity: e.target.value.replace(/[^\d]/g, '') } : x,
                                                                    ),
                                                                )
                                                            }
                                                        />
                                                    </Affix>
                                                    <Affix prefix="£">
                                                        <input
                                                            className="field"
                                                            aria-label="Bundle price"
                                                            inputMode="decimal"
                                                            value={b.price}
                                                            onChange={(e) =>
                                                                setData(
                                                                    'bundles',
                                                                    data.bundles.map((x, j) => (j === i ? { ...x, price: e.target.value } : x)),
                                                                )
                                                            }
                                                        />
                                                    </Affix>
                                                    <button
                                                        type="button"
                                                        className="btn btn-ghost size-9 px-0"
                                                        onClick={() =>
                                                            setData(
                                                                'bundles',
                                                                data.bundles.filter((_, j) => j !== i),
                                                            )
                                                        }
                                                        aria-label="Remove bundle"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
                                                    {(err[`bundles.${i}.price`] || err[`bundles.${i}.quantity`]) && (
                                                        <p className="col-span-3 text-xs text-[#f87171]">
                                                            {err[`bundles.${i}.price`] ?? err[`bundles.${i}.quantity`]}
                                                        </p>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </FormSection>
                        </div>

                        {/* Preview, profit and checks */}
                        <aside
                            aria-label="Image and summary"
                            className="flex flex-col gap-4 lg:col-start-2 xl:sticky xl:top-[76px] xl:col-start-auto"
                        >
                            <div className="panel overflow-hidden p-2.5">
                                <label className="group relative block aspect-[4/3] cursor-pointer overflow-hidden rounded-[10px]">
                                    {preview ? (
                                        <img
                                            src={preview}
                                            alt=""
                                            className="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03]"
                                        />
                                    ) : (
                                        <Thumb url={null} title={data.title || 'New competition'} className="size-full rounded-none" />
                                    )}
                                    <div className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent" />
                                    <div className="absolute inset-x-3.5 bottom-3">
                                        <div className="font-display line-clamp-2 text-[22px] leading-6 font-extrabold">
                                            {data.title || 'Your competition'}
                                        </div>
                                        {data.subtitle && (
                                            <div className="mt-1 line-clamp-1 text-[11px] font-bold tracking-wider text-white/80 uppercase">
                                                {data.subtitle}
                                            </div>
                                        )}
                                    </div>
                                    <span className="border-foreground/15 absolute top-2.5 right-2.5 flex items-center gap-1.5 rounded-lg border bg-black/50 px-2 py-1 text-[11px] font-semibold opacity-0 backdrop-blur transition-opacity group-hover:opacity-100">
                                        <ImagePlus className="size-3.5" /> {preview ? 'Change picture' : 'Add picture'}
                                    </span>
                                    <input
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/gif"
                                        className="sr-only"
                                        onChange={(e) => setData('image', e.target.files?.[0] ?? null)}
                                    />
                                </label>
                                {err.image && <p className="mt-2 px-1 text-xs text-[#f87171]">{err.image}</p>}
                                <div className="mt-2.5 px-1">
                                    <div className="text-subtle mb-1.5 text-xs">More photos ({galleryCount}/8)</div>
                                    <div className="grid grid-cols-4 gap-1.5">
                                        {data.gallery_keep.map((path) => (
                                            <GalleryThumb
                                                key={path}
                                                src={galleryUrls[path] ?? null}
                                                onRemove={() =>
                                                    form.setData((d) => ({
                                                        ...d,
                                                        gallery_keep: d.gallery_keep.filter((p) => p !== path),
                                                        gallery_changed: true,
                                                    }))
                                                }
                                            />
                                        ))}
                                        {data.gallery_new.map((file, i) => (
                                            <GalleryThumb
                                                key={`${file.name}-${i}`}
                                                src={newPreviews[i] ?? null}
                                                onRemove={() =>
                                                    form.setData((d) => ({
                                                        ...d,
                                                        gallery_new: d.gallery_new.filter((_, j) => j !== i),
                                                        gallery_changed: true,
                                                    }))
                                                }
                                            />
                                        ))}
                                        {galleryCount < 8 && (
                                            <label className="border-foreground/15 hover:border-primary text-subtle grid aspect-square cursor-pointer place-items-center rounded-lg border border-dashed transition-colors">
                                                <ImagePlus className="size-4" />
                                                <span className="sr-only">Add photos</span>
                                                <input
                                                    type="file"
                                                    multiple
                                                    accept="image/png,image/jpeg,image/webp,image/gif"
                                                    className="sr-only"
                                                    onChange={(e) => {
                                                        addGallery(e.target.files);
                                                        e.target.value = '';
                                                    }}
                                                />
                                            </label>
                                        )}
                                    </div>
                                    {Object.entries(err)
                                        .filter(([k]) => k.startsWith('gallery'))
                                        .map(([k, v]) => (
                                            <p key={k} className="mt-1 text-xs text-[#f87171]">
                                                {v}
                                            </p>
                                        ))}
                                </div>
                                <div className="text-subtle mt-2.5 flex items-center justify-between px-1 text-xs">
                                    <span>{money.price ? `${formatPence(money.price)} a ticket` : 'No price yet'}</span>
                                    <span>{money.tickets ? `${money.tickets.toLocaleString('en-GB')} tickets` : ''}</span>
                                </div>
                            </div>

                            <div className="panel">
                                <div className="panel-head">
                                    <div>
                                        <h2 className="panel-title">Profit preview</h2>
                                        <p className="panel-sub">At sell-out, before card fees and VAT</p>
                                    </div>
                                </div>
                                <dl className="flex flex-col gap-2.5 p-[18px] text-[13px]">
                                    <Row label="Max revenue" value={formatPence(money.revenue, '£0')} />
                                    <Row label="End prizes" value={money.end ? `−${formatPence(money.end)}` : '£0'} />
                                    <Row label="Instant wins" value={money.instant ? `−${formatPence(money.instant)}` : '£0'} />
                                    <div className="bg-foreground/[.06] my-1 h-px" />
                                    <div className="flex items-center justify-between">
                                        <dt className="font-semibold">Profit</dt>
                                        <dd
                                            className={cn(
                                                'font-display text-[15px] font-bold tabular-nums transition-colors',
                                                money.profit < 0 ? 'text-[#f87171]' : money.revenue ? 'text-[#4ade80]' : '',
                                            )}
                                        >
                                            {money.profit < 0 ? `−${formatPence(-money.profit)}` : formatPence(money.profit, '£0')}
                                        </dd>
                                    </div>
                                    {money.revenue > 0 && money.profit < 0 && money.breakEven !== null && (
                                        <p className="fade-in mt-1 rounded-lg border border-[rgba(251,191,36,.2)] bg-[rgba(251,191,36,.08)] px-3 py-2 text-xs leading-4 text-[#fbbf24]">
                                            Loss at sell-out. Break-even is {formatPence(money.breakEven)} a ticket, or cut some prizes.
                                        </p>
                                    )}
                                    {money.revenue > 0 && money.profit >= 0 && money.margin !== null && (
                                        <p className="text-subtle text-xs">{money.margin}% margin if it sells out.</p>
                                    )}
                                </dl>
                            </div>

                            <div className="panel">
                                <div className="panel-head">
                                    <h2 className="panel-title">Checks</h2>
                                    <span className="text-subtle text-xs">
                                        {checks.filter((c) => c.ok).length}/{checks.length}
                                    </span>
                                </div>
                                <ul className="flex flex-col gap-2.5 p-[18px] text-[13px]">
                                    {checks.map((c) => (
                                        <li key={c.label} className="flex items-center gap-2.5">
                                            {c.ok && !c.warn ? (
                                                <Check className="size-4 flex-none text-[#4ade80]" strokeWidth={2.5} />
                                            ) : (
                                                <AlertTriangle className={cn('size-4 flex-none', c.warn ? 'text-[#fbbf24]' : 'text-subtle')} />
                                            )}
                                            <span className={cn(!c.ok && !c.warn && 'text-muted-foreground')}>{c.label}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>

                            {!locked && (
                                <p className="text-subtle flex items-start gap-2 px-1 text-xs leading-4">
                                    <Tag className="mt-px size-3.5 flex-none" />
                                    Drafts are private. Publishing hands the terms to Verity and puts it on sale.
                                </p>
                            )}
                        </aside>
                    </div>
                </Page>
            </form>
        </AppLayout>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-center justify-between">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium tabular-nums">{value}</dd>
        </div>
    );
}

function GalleryThumb({ src, onRemove }: { src: string | null; onRemove: () => void }) {
    return (
        <div className="group relative aspect-square overflow-hidden rounded-lg bg-black/30">
            {src && <img src={src} alt="" className="size-full object-cover" />}
            <button
                type="button"
                onClick={onRemove}
                className="absolute top-1 right-1 grid size-5 place-items-center rounded-full bg-black/70 text-[11px] text-white opacity-80 hover:opacity-100"
                aria-label="Remove photo"
            >
                ×
            </button>
        </div>
    );
}
