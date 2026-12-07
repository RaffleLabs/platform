import { AreaChart, CountUp, Sparkline } from '@/components/dash/charts';
import { EmptyState, Page, PageHeader, Panel } from '@/components/dash/page';
import { hash, Thumb } from '@/components/dash/thumb';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type CompetitionRow, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, ExternalLink, FileText, Gift, Plus, Send, Trophy, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';

type Kpi = {
    key: string;
    label: string;
    value: number;
    money: boolean;
    change: number | null;
    note: string;
    trend: 'up' | 'down' | 'flat';
    spark: number[];
};
type Need = { kind: 'draw' | 'prize' | 'winner' | 'failed' | 'draft'; title: string; detail: string; href: string };
type Ending = CompetitionRow & { turnover_pence: number; when: string; live_draw: boolean };
type Activity = { who: string; what: string; kind: 'order' | 'win' | 'join'; at: string; ago: string };
type Series = { label: string; pence: number }[];

interface Props {
    dashboard: { kpis: Kpi[]; series: { d14: Series; d30: Series; m12: Series }; needs: Need[]; ending: Ending[]; activity: Activity[] };
    firstName: string;
    siteUrl: string;
    testMode: boolean;
    isLive: boolean;
}

const RANGES = [
    { key: 'd14', label: '14 days', sub: 'Last 14 days' },
    { key: 'd30', label: '30 days', sub: 'Last 30 days' },
    { key: 'm12', label: '12 months', sub: 'Last 12 months' },
] as const;

const NEED_ICON = {
    draw: { icon: Trophy, tone: 'text-[#fbbf24] bg-[rgba(251,191,36,.1)]' },
    prize: { icon: Send, tone: 'text-[#60a5fa] bg-[rgba(96,165,250,.1)]' },
    winner: { icon: Gift, tone: 'text-[#b4f03c] bg-[rgba(180,240,60,.1)]' },
    failed: { icon: AlertTriangle, tone: 'text-[#f87171] bg-[rgba(248,113,113,.1)]' },
    draft: { icon: FileText, tone: 'text-[#a1a5ad] bg-foreground/[.06]' },
} as const;

const AVATAR = ['#b4f03c', '#93c5fd', '#fca5a5', '#fcd34d', '#c4b5fd', '#5eead4'];

function greeting(): string {
    const h = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hour12: false, timeZone: 'Europe/London' }).format(new Date()));

    return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
}

export default function Overview({ dashboard, firstName, siteUrl, testMode, isLive }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const [range, setRange] = useState<(typeof RANGES)[number]['key']>('d14');

    // Keep the numbers and the feed fresh while the dashboard is open.
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['dashboard'] });
            }
        }, 30_000);

        return () => window.clearInterval(timer);
    }, []);

    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: base }]}>
            <Head title="Dashboard" />
            <Page>
                <PageHeader
                    title={`${greeting()}, ${firstName}`}
                    sub={isLive ? 'Here’s how today is going.' : 'Your site isn’t live yet. Finish setting up to start selling.'}
                    actions={
                        <>
                            <a href={siteUrl} target="_blank" rel="noreferrer" className="btn">
                                <ExternalLink className="size-[15px]" /> View site
                            </a>
                            {site.canPublish && (
                                <Link href={`${base}/competitions/create`} className="btn btn-primary">
                                    <Plus className="size-[15px]" /> New competition
                                </Link>
                            )}
                        </>
                    }
                />
                <Flash />
                {testMode && site.canPublish && (
                    <div className="rise flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[rgba(251,191,36,.25)] bg-[rgba(251,191,36,.06)] px-4 py-3 text-[13px]">
                        <span className="flex items-center gap-2.5">
                            <span className="pill pill-amber">Test mode</span>
                            Checkout is simulated, so no money is taken.
                        </span>
                        <Link
                            href={`${base}/settings/payments`}
                            className="text-accent-ink inline-flex items-center gap-1 font-semibold hover:underline"
                        >
                            Set up payments <ArrowRight className="size-3.5" />
                        </Link>
                    </div>
                )}

                {isLive && <LivePanel url={`${base}/live.json`} base={base} />}

                <div className="stagger grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {dashboard.kpis.map((k) => (
                        <div key={k.key} className="panel panel-hover p-[18px] pb-4">
                            <div className="flex items-start justify-between gap-3">
                                <span className="text-muted-foreground text-[13px]">{k.label}</span>
                                <Sparkline points={k.spark} tone={k.trend} />
                            </div>
                            <div className="font-display mt-3 text-[28px] leading-9 font-bold tabular-nums">
                                <CountUp value={k.value} format={(n) => (k.money ? formatPence(n) : n.toLocaleString('en-GB'))} />
                            </div>
                            <div
                                className={cn(
                                    'mt-1.5 text-xs font-medium',
                                    k.trend === 'down' ? 'text-[#f87171]' : k.trend === 'up' ? 'text-[#4ade80]' : 'text-subtle',
                                )}
                            >
                                {k.note}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
                    <Panel
                        title="Takings"
                        sub={`${RANGES.find((r) => r.key === range)!.sub} · card and site credit`}
                        actions={
                            <div className="seg" role="tablist" aria-label="Period">
                                {RANGES.map((r) => (
                                    <button
                                        key={r.key}
                                        type="button"
                                        role="tab"
                                        aria-selected={range === r.key}
                                        className={cn(range === r.key && 'on')}
                                        onClick={() => setRange(r.key)}
                                    >
                                        {r.label}
                                    </button>
                                ))}
                            </div>
                        }
                    >
                        <AreaChart key={range} data={dashboard.series[range]} />
                    </Panel>

                    <Panel
                        title="Needs you"
                        sub={
                            dashboard.needs.length === 0
                                ? 'Nothing waiting'
                                : `${dashboard.needs.length} ${dashboard.needs.length === 1 ? 'thing' : 'things'} waiting`
                        }
                        flush
                    >
                        {dashboard.needs.length === 0 ? (
                            <EmptyState
                                icon={<Trophy className="size-5" />}
                                title="All caught up"
                                body="Draws, prizes to send and failed payments will show here."
                            />
                        ) : (
                            <ul className="stagger">
                                {dashboard.needs.map((n) => {
                                    const { icon: Icon, tone } = NEED_ICON[n.kind];

                                    return (
                                        <li key={n.kind} className="border-border border-b last:border-0">
                                            <Link
                                                href={n.href}
                                                className="group flex items-center gap-3 px-[18px] py-3.5 transition-colors hover:bg-white/[.025]"
                                            >
                                                <span className={cn('grid size-8 flex-none place-items-center rounded-lg', tone)}>
                                                    <Icon className="size-4" />
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block text-[13px] font-semibold">{n.title}</span>
                                                    <span className="text-subtle block truncate text-xs">{n.detail}</span>
                                                </span>
                                                <ArrowRight className="text-subtle group-hover:text-foreground size-4 transition-transform group-hover:translate-x-0.5" />
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
                    <Panel
                        title="Ending soon"
                        flush
                        actions={
                            <Link href={`${base}/competitions`} className="btn btn-sm">
                                View all
                            </Link>
                        }
                    >
                        {dashboard.ending.length === 0 ? (
                            <EmptyState
                                icon={<Trophy className="size-5" />}
                                title="Nothing on sale right now"
                                body="Published competitions appear here with how many tickets have sold."
                                action={
                                    site.canPublish && (
                                        <Link href={`${base}/competitions/create`} className="btn btn-primary">
                                            <Plus className="size-[15px]" /> New competition
                                        </Link>
                                    )
                                }
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="tbl">
                                    <thead>
                                        <tr>
                                            <th>Competition</th>
                                            <th className="w-[34%]">Sold</th>
                                            <th className="text-right">Turnover</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {dashboard.ending.map((c) => {
                                            const pct = c.max_tickets > 0 ? Math.round((c.sold / c.max_tickets) * 100) : 0;

                                            return (
                                                <tr
                                                    key={c.id}
                                                    className="cursor-pointer"
                                                    onClick={() => router.visit(`${base}/competitions/${c.id}`)}
                                                >
                                                    <td>
                                                        <div className="flex items-center gap-3">
                                                            <Thumb url={c.image_url} title={c.title} />
                                                            <div className="min-w-0">
                                                                <Link
                                                                    href={`${base}/competitions/${c.id}`}
                                                                    className="text-foreground block truncate font-semibold hover:underline"
                                                                    onClick={(e) => e.stopPropagation()}
                                                                >
                                                                    {c.title}
                                                                </Link>
                                                                <span className="text-subtle text-xs">{c.when}</span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div className="flex items-center gap-3">
                                                            <div className="meter flex-1">
                                                                <span style={{ width: `${Math.max(pct, 2)}%` }} />
                                                            </div>
                                                            <span className="text-muted-foreground w-9 text-right text-xs tabular-nums">{pct}%</span>
                                                        </div>
                                                    </td>
                                                    <td className="text-right font-semibold tabular-nums">{formatPence(c.turnover_pence, '£0')}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Panel>

                    <Panel
                        title="Live activity"
                        flush
                        actions={
                            <span className="pill pill-green pill-live" title="Updates every 30 seconds">
                                Live
                            </span>
                        }
                    >
                        {dashboard.activity.length === 0 ? (
                            <EmptyState
                                icon={<UserRound className="size-5" />}
                                title="No activity yet"
                                body="Orders, wins and sign-ups show here as they happen."
                            />
                        ) : (
                            <ul className="px-[18px] py-1.5">
                                {dashboard.activity.map((a, i) => (
                                    <li
                                        key={`${a.at}-${a.who}-${i}`}
                                        className="fade-in flex items-start gap-2.5 py-2.5"
                                        style={{ animationDelay: `${i * 50}ms` }}
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="grid size-[26px] flex-none place-items-center rounded-full text-[9px] font-bold text-[#0b0d10]"
                                            style={{ background: AVATAR[hash(a.who) % AVATAR.length] }}
                                        >
                                            {a.who
                                                .split(/\s+/)
                                                .slice(0, 2)
                                                .map((w) => w[0])
                                                .join('')
                                                .toUpperCase()}
                                        </span>
                                        <span className="min-w-0 flex-1 text-[13px] leading-[18px]">
                                            <b className="font-semibold">{a.who}</b> <span className="text-muted-foreground">{a.what}</span>
                                            <br />
                                            <span className="text-subtle text-xs">{a.ago}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
            </Page>
        </AppLayout>
    );
}

interface Live {
    presence: { online: number; pages: { path: string; count: number }[] };
    today: { takings_pence: number; orders: number; last_hour_pence: number };
    selling: { title: string; tickets: number; pence: number }[];
    latest: { reference: string; name: string; pence: number; at: string }[];
    test: boolean;
}

/** Right now: visitors on the site, today's sales and what's selling in the last hour, every 15 seconds. */
function LivePanel({ url, base }: { url: string; base: string }) {
    const [live, setLive] = useState<Live | null>(null);
    useEffect(() => {
        let stop = false;
        const load = async () => {
            if (document.visibilityState !== 'visible') {
                return;
            }
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (res.ok && !stop) {
                    setLive(await res.json());
                }
            } catch {
                // try again on the next tick
            }
        };
        load();
        const t = window.setInterval(load, 15_000);

        return () => {
            stop = true;
            window.clearInterval(t);
        };
    }, [url]);

    if (!live) {
        return null;
    }

    return (
        <section className="panel grid gap-4 p-[18px] md:grid-cols-[auto_1fr_1fr]" aria-live="polite">
            <div className="flex items-center gap-4 md:border-r md:pr-6">
                <span className="relative flex size-3">
                    <span className="absolute inline-flex size-full animate-ping rounded-full bg-[#4ade80] opacity-60" />
                    <span className="relative inline-flex size-3 rounded-full bg-[#4ade80]" />
                </span>
                <div>
                    <div className="font-display text-[34px] leading-9 font-bold tabular-nums">{live.presence.online.toLocaleString('en-GB')}</div>
                    <div className="text-muted-foreground text-[13px]">on your site now</div>
                </div>
            </div>
            <div className="grid content-start gap-1.5 text-[13px]">
                <div className="text-muted-foreground">
                    Last hour <b className="text-foreground tabular-nums">{formatPence(live.today.last_hour_pence, '£0')}</b> · today{' '}
                    <b className="text-foreground tabular-nums">{formatPence(live.today.takings_pence, '£0')}</b> from{' '}
                    {live.today.orders.toLocaleString('en-GB')} {live.today.orders === 1 ? 'order' : 'orders'}
                    {live.test ? ' (test orders)' : ''}
                </div>
                {live.selling.length > 0 ? (
                    <ul className="grid gap-1">
                        {live.selling.map((s) => (
                            <li key={s.title} className="flex justify-between gap-3">
                                <span className="truncate">{s.title}</span>
                                <span className="text-muted-foreground tabular-nums">
                                    {s.tickets.toLocaleString('en-GB')} tickets · {formatPence(s.pence)}
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-subtle">No sales in the last hour.</p>
                )}
            </div>
            <div className="grid content-start gap-1.5 text-[13px]">
                <div className="text-muted-foreground">Where they are</div>
                {live.presence.pages.length > 0 ? (
                    <ul className="grid gap-1">
                        {live.presence.pages.map((p) => (
                            <li key={p.path} className="flex justify-between gap-3">
                                <span className="truncate font-mono text-xs">{p.path}</span>
                                <span className="text-muted-foreground tabular-nums">{p.count}</span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-subtle">Nobody browsing right now.</p>
                )}
                {live.latest[0] && (
                    <Link href={`${base}/orders/${live.latest[0].reference}`} className="text-subtle mt-1 text-xs hover:underline">
                        Latest order: {live.latest[0].name} · {formatPence(live.latest[0].pence)} · {formatDateTime(live.latest[0].at)}
                    </Link>
                )}
            </div>
        </section>
    );
}
