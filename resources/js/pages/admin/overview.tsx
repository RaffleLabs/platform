import { AreaChart, CountUp, Sparkline } from '@/components/dash/charts';
import { EmptyState, Page, PageHeader, Panel } from '@/components/dash/page';
import { StatusBadge } from '@/components/status-badge';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Operator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Download, Plus, ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';

type Kpi = { key: string; label: string; value: number; money: boolean; note: string; trend: 'up' | 'down' | 'flat'; spark: number[] };
type Need = { tone: 'red' | 'amber' | 'blue'; title: string; detail: string; href: string; action: string };
type Top = {
    id: number;
    name: string;
    slug: string;
    colour: string;
    plan: string | null;
    status: Operator['status'];
    sales_pence: number;
    growth: number | null;
};
type Series = { label: string; pence: number }[];

interface Props {
    dashboard: {
        kpis: Kpi[];
        headline: { live: number; sales_30d: number };
        series: { d30: Series; m12: Series };
        needs: Need[];
        top: Top[];
    };
    firstName: string;
}

const RANGES = [
    { key: 'd30', label: '30d', sub: 'Ticket sales through the platform, last 30 days' },
    { key: 'm12', label: '12m', sub: 'Ticket sales through the platform, last 12 months' },
] as const;

const DOT = { red: 'bg-[#f87171]', amber: 'bg-[#fbbf24]', blue: 'bg-[#60a5fa]' } as const;

function greeting(): string {
    const h = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hour12: false, timeZone: 'Europe/London' }).format(new Date()));

    return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
}

export default function Overview({ dashboard, firstName }: Props) {
    const [range, setRange] = useState<(typeof RANGES)[number]['key']>('d30');
    const urgent = dashboard.needs.filter((n) => n.tone === 'red').length;

    useEffect(() => {
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['dashboard'] });
        }, 60_000);

        return () => window.clearInterval(timer);
    }, []);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'RaffleLabs', href: '/admin' },
                { title: 'Overview', href: '/admin' },
            ]}
        >
            <Head title="Platform overview" />
            <Page>
                <PageHeader
                    title={`${greeting()}, ${firstName}`}
                    sub={`${dashboard.headline.live} ${dashboard.headline.live === 1 ? 'operator' : 'operators'} live · ${formatPence(dashboard.headline.sales_30d)} through the platform in 30 days`}
                    actions={
                        <>
                            <a href="/admin/reports/fees.csv" className="btn">
                                <Download className="size-[15px]" /> Export
                            </a>
                            <Link href="/admin/operators" className="btn btn-primary">
                                <Plus className="size-[15px]" /> Add operator
                            </Link>
                        </>
                    }
                />

                <div className="stagger grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {dashboard.kpis.map((k) => (
                        <div key={k.key} className="panel panel-hover p-[18px] pb-4">
                            <div className="flex items-start justify-between gap-3">
                                <span className="text-muted-foreground text-[13px]">{k.label}</span>
                                {k.spark.length > 1 && <Sparkline points={k.spark} tone={k.trend} />}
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

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_420px]">
                    <Panel
                        title="Sales"
                        sub={RANGES.find((r) => r.key === range)!.sub}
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
                        <AreaChart key={range} data={dashboard.series[range]} height={260} />
                    </Panel>

                    <Panel
                        title="Needs attention"
                        sub={
                            dashboard.needs.length === 0
                                ? 'Nothing waiting'
                                : `${dashboard.needs.length} ${dashboard.needs.length === 1 ? 'item' : 'items'}`
                        }
                        actions={urgent > 0 ? <span className="pill pill-red">{urgent} urgent</span> : undefined}
                        flush
                    >
                        {dashboard.needs.length === 0 ? (
                            <EmptyState
                                icon={<ShieldCheck className="size-5" />}
                                title="All clear"
                                body="Enquiries, paused sites and slow set-ups show here."
                            />
                        ) : (
                            <ul className="stagger">
                                {dashboard.needs.map((n, i) => (
                                    <li key={i} className="border-border flex items-center gap-3 border-b px-[18px] py-3.5 last:border-0">
                                        <span className={cn('size-2 flex-none rounded-full', DOT[n.tone], n.tone === 'red' && 'live-dot')} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-[13px] font-semibold">{n.title}</span>
                                            <span className="text-subtle block truncate text-xs">{n.detail}</span>
                                        </span>
                                        <Link href={n.href} className="btn btn-sm">
                                            {n.action}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <Panel
                    title="Top operators"
                    sub="By ticket sales, last 30 days"
                    actions={
                        <Link href="/admin/operators" className="btn btn-sm">
                            All operators
                        </Link>
                    }
                    flush
                >
                    {dashboard.top.length === 0 ? (
                        <EmptyState title="No operators yet" body="Sites appear here once they sign up." />
                    ) : (
                        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Sales by site">
                            <table className="tbl">
                                <thead>
                                    <tr>
                                        <th>Operator</th>
                                        <th>Plan</th>
                                        <th className="text-right">Sales (30d)</th>
                                        <th className="text-right">Growth</th>
                                        <th>Status</th>
                                        <th>
                                            <span className="sr-only">Actions</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {dashboard.top.map((o) => (
                                        <tr key={o.id} className="group cursor-pointer" onClick={() => router.visit(`/admin/operators/${o.slug}`)}>
                                            <td>
                                                <div className="flex items-center gap-3">
                                                    <span
                                                        className="grid size-8 flex-none place-items-center rounded-lg text-[13px] font-bold text-white"
                                                        style={{ background: o.colour }}
                                                    >
                                                        {o.name.charAt(0)}
                                                    </span>
                                                    <div className="min-w-0">
                                                        <div className="font-semibold">{o.name}</div>
                                                        <div className="text-subtle font-mono text-xs">{o.slug}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                {o.plan ? <span className="pill pill-grey">{o.plan}</span> : <span className="text-subtle">—</span>}
                                            </td>
                                            <td className="text-right font-semibold tabular-nums">{formatPence(o.sales_pence)}</td>
                                            <td
                                                className={cn(
                                                    'text-right font-medium tabular-nums',
                                                    o.growth === null ? 'text-subtle' : o.growth >= 0 ? 'text-[#4ade80]' : 'text-[#f87171]',
                                                )}
                                            >
                                                {o.growth === null ? '—' : `${o.growth >= 0 ? '+' : '−'}${Math.abs(o.growth)}%`}
                                            </td>
                                            <td>
                                                <StatusBadge status={o.status} />
                                            </td>
                                            <td className="w-8">
                                                <ArrowRight className="text-subtle group-hover:text-foreground size-4 transition-transform group-hover:translate-x-0.5" />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Panel>
            </Page>
        </AppLayout>
    );
}
