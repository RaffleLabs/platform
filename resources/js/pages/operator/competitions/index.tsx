import { CompetitionStatusBadge } from '@/components/competition-status';
import { EmptyState, Page, PageHeader } from '@/components/dash/page';
import { Thumb } from '@/components/dash/thumb';
import { Flash } from '@/components/flash';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type CompetitionRow, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Copy, ExternalLink, MoreHorizontal, Plus, Search, Star, Trophy } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Row = CompetitionRow & { slug: string; turnover_pence: number; instant_count: number; draw_mode: 'auto' | 'live'; opens_at: string | null };
type Tab = 'live' | 'scheduled' | 'draft' | 'to_draw' | 'ended' | 'archived';

interface Props {
    competitions: Row[];
    tab: Tab;
    counts: Record<Tab, number>;
    search: string;
}

const TABS: { key: Tab; label: string }[] = [
    { key: 'live', label: 'Live' },
    { key: 'scheduled', label: 'Scheduled' },
    { key: 'draft', label: 'Draft' },
    { key: 'to_draw', label: 'To draw' },
    { key: 'ended', label: 'Ended' },
    { key: 'archived', label: 'Archived' },
];

const london = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric', month: 'short' });
const londonTime = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', hour: 'numeric', minute: '2-digit', hour12: true });
const londonDay = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/London' });

function when(iso: string | null): string {
    if (!iso) {
        return 'Until sold out';
    }
    const d = new Date(iso);
    const today = londonDay.format(new Date());
    const tomorrow = londonDay.format(new Date(Date.now() + 86_400_000));
    const time = londonTime.format(d).replace(':00', '').replace(' ', '');
    if (londonDay.format(d) === today) {
        return `Today ${time}`;
    }
    if (londonDay.format(d) === tomorrow) {
        return `Tomorrow ${time}`;
    }

    return london.format(d);
}

function ends(c: Row): string {
    switch (c.status) {
        case 'scheduled':
            return c.opens_at ? `Opens ${when(c.opens_at)}` : 'Opening soon';
        case 'closed':
            return c.draw_mode === 'live' ? 'Ready for live draw' : 'Drawing now';
        case 'drawn':
        case 'carried':
        case 'void':
        case 'cancelled':
            return c.closes_at ? `Closed ${london.format(new Date(c.closes_at))}` : 'Closed';
        case 'draft':
            return c.closes_at ? `Would close ${london.format(new Date(c.closes_at))}` : 'No dates yet';
        default:
            return when(c.closes_at);
    }
}

export default function CompetitionsIndex({ competitions, tab, counts, search }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const [q, setQ] = useState(search);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }
        const t = window.setTimeout(
            () => router.get(`${base}/competitions`, { tab, q: q || undefined }, { preserveState: true, preserveScroll: true, replace: true }),
            250,
        );

        return () => window.clearTimeout(t);
    }, [q]); // eslint-disable-line react-hooks/exhaustive-deps

    const liveCount = counts.live;
    const toDraw = counts.to_draw;

    return (
        <AppLayout breadcrumbs={[{ title: 'Competitions', href: `${base}/competitions` }]}>
            <Head title="Competitions" />
            <Page>
                <PageHeader
                    title="Competitions"
                    sub={[
                        `${liveCount} live`,
                        toDraw ? `${toDraw} ready to draw` : null,
                        counts.draft ? `${counts.draft} ${counts.draft === 1 ? 'draft' : 'drafts'}` : null,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    actions={
                        site.canPublish && (
                            <Link href={`${base}/competitions/create`} className="btn btn-primary">
                                <Plus className="size-[15px]" /> New competition
                            </Link>
                        )
                    }
                />
                <Flash />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="seg max-w-full overflow-x-auto" role="tablist" aria-label="Stage">
                        {TABS.map((t) => (
                            <Link
                                key={t.key}
                                href={`${base}/competitions?tab=${t.key}`}
                                preserveScroll
                                role="tab"
                                aria-selected={tab === t.key}
                                className={cn(tab === t.key && 'on', 'flex-none')}
                            >
                                {t.label}
                                <span className={cn('text-[11px] font-medium tabular-nums', tab === t.key ? 'text-muted-foreground' : 'text-subtle')}>
                                    {counts[t.key]}
                                </span>
                            </Link>
                        ))}
                    </div>
                    <label className="relative w-full sm:w-[240px]">
                        <Search className="text-subtle pointer-events-none absolute top-1/2 left-3 size-[15px] -translate-y-1/2" />
                        <input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search competitions"
                            className="field pl-9"
                            aria-label="Search competitions"
                        />
                    </label>
                </div>

                <div key={tab} className="panel rise overflow-hidden">
                    {competitions.length === 0 ? (
                        <EmptyState
                            icon={<Trophy className="size-5" />}
                            title={q ? `Nothing matches “${q}”` : `No ${TABS.find((t) => t.key === tab)!.label.toLowerCase()} competitions`}
                            body={tab === 'live' && !q ? 'Create a competition, add its prizes and publish it to put it on sale.' : undefined}
                            action={
                                tab === 'live' &&
                                !q &&
                                site.canPublish && (
                                    <Link href={`${base}/competitions/create`} className="btn btn-primary">
                                        <Plus className="size-[15px]" /> New competition
                                    </Link>
                                )
                            }
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="tbl min-w-[860px]">
                                <thead>
                                    <tr>
                                        <th className="pl-[18px]">Competition</th>
                                        <th>Stage</th>
                                        <th className="w-[22%]">Sold</th>
                                        <th>Ends / draws</th>
                                        <th className="text-right">Turnover</th>
                                        <th className="w-24">
                                            <span className="sr-only">Actions</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="stagger">
                                    {competitions.map((c) => {
                                        const pct = c.max_tickets > 0 ? Math.round((c.sold / c.max_tickets) * 100) : 0;
                                        const sub = [
                                            c.ticket_price_pence ? formatPence(c.ticket_price_pence) : null,
                                            c.draw_mode === 'live' ? 'Live draw' : 'Auto draw',
                                            c.instant_count ? `${c.instant_count} instant ${c.instant_count === 1 ? 'prize' : 'prizes'}` : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ');

                                        return (
                                            <tr
                                                key={c.id}
                                                className="group cursor-pointer"
                                                onClick={() => router.visit(`${base}/competitions/${c.id}`)}
                                            >
                                                <td className="pl-[18px]">
                                                    <div className="flex items-center gap-3.5">
                                                        <Thumb
                                                            url={c.image_url}
                                                            title={c.title}
                                                            className="h-10 w-14 transition-transform duration-300 group-hover:scale-[1.04]"
                                                        />
                                                        <div className="min-w-0">
                                                            <Link
                                                                href={`${base}/competitions/${c.id}`}
                                                                onClick={(e) => e.stopPropagation()}
                                                                className="text-foreground flex items-center gap-1.5 font-semibold"
                                                            >
                                                                {c.is_featured && (
                                                                    <Star
                                                                        className="size-3.5 flex-none fill-[#fbbf24] text-[#fbbf24]"
                                                                        aria-label="Featured"
                                                                    />
                                                                )}
                                                                <span className="truncate">{c.title}</span>
                                                            </Link>
                                                            <span className="text-subtle block truncate text-xs">{sub}</span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <CompetitionStatusBadge status={c.status} />
                                                </td>
                                                <td>
                                                    {c.status === 'draft' ? (
                                                        <span className="text-subtle">—</span>
                                                    ) : (
                                                        <div className="flex items-center gap-3">
                                                            <div className="meter flex-1">
                                                                <span style={{ width: `${pct}%` }} />
                                                            </div>
                                                            <span className="text-muted-foreground w-9 text-right text-xs tabular-nums">{pct}%</span>
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="text-muted-foreground whitespace-nowrap">{ends(c)}</td>
                                                <td className="text-right font-semibold tabular-nums">
                                                    {c.status === 'draft' || c.status === 'scheduled' ? (
                                                        <span className="text-subtle">—</span>
                                                    ) : (
                                                        formatPence(c.turnover_pence, '£0')
                                                    )}
                                                </td>
                                                <td onClick={(e) => e.stopPropagation()}>
                                                    <div className="flex items-center justify-end gap-1 pr-1">
                                                        <Link href={`${base}/competitions/${c.id}/edit`} className="btn btn-ghost btn-sm">
                                                            Edit
                                                        </Link>
                                                        <RowMenu row={c} base={base} siteUrl={site.url} />
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </Page>
        </AppLayout>
    );
}

function RowMenu({ row, base, siteUrl }: { row: Row; base: string; siteUrl: string }) {
    const published = row.status !== 'draft';

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button type="button" className="btn btn-ghost btn-sm" aria-label={`More for ${row.title}`}>
                    <MoreHorizontal className="size-4" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-48">
                <DropdownMenuItem asChild>
                    <Link href={`${base}/competitions/${row.id}`}>Open</Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href={`${base}/competitions/${row.id}/edit`}>Edit</Link>
                </DropdownMenuItem>
                {published && row.ref && (
                    <DropdownMenuItem onSelect={() => navigator.clipboard?.writeText(row.ref!)}>
                        <Copy className="size-4" /> Copy Verity reference
                    </DropdownMenuItem>
                )}
                {published && (
                    <DropdownMenuItem asChild>
                        <a href={`${siteUrl}/competitions/${row.slug}`} target="_blank" rel="noreferrer">
                            <ExternalLink className="size-4" /> View on site
                        </a>
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
