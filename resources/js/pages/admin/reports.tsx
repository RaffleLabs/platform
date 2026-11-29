import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type Operator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Globe, PoundSterling, Receipt, ShoppingBag } from 'lucide-react';

interface Row {
    id: number;
    name: string;
    slug: string;
    status: string;
    billing_model: string;
    plan: string | null;
    orders: number;
    sales_pence: number;
    fees_pence: number;
}

export default function AdminReports({
    month,
    months,
    rows,
    totals,
}: {
    month: string;
    months: string[];
    rows: Row[];
    totals: { orders: number; sales_pence: number; fees_pence: number; live_operators: number };
}) {
    const sorted = [...rows].sort((a, b) => b.sales_pence - a.sales_pence || a.name.localeCompare(b.name));
    const label = (m: string) => new Date(`${m}-01T12:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'RaffleLabs', href: '/admin' },
                { title: 'Reports', href: '/admin/reports' },
            ]}
        >
            <Head title="Reports" />
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="font-display text-[26px] leading-8 font-bold">Platform sales and fees</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Every paid order across all sites in {label(month)}, and what RaffleLabs charged on it.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <select
                            aria-label="Month"
                            className="field h-9 w-auto pr-8 text-[13px]"
                            value={month}
                            onChange={(e) => router.get('/admin/reports', { month: e.target.value }, { preserveState: true })}
                        >
                            {months.map((m) => (
                                <option key={m} value={m}>
                                    {label(m)}
                                </option>
                            ))}
                        </select>
                        <Button variant="outline" asChild>
                            <a href={`/admin/reports/fees.csv?month=${month}`}>
                                <Download /> Fees CSV
                            </a>
                        </Button>
                    </div>
                </div>
                <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
                    {(
                        [
                            [PoundSterling, 'Sales through RaffleLabs', formatPence(totals.sales_pence)],
                            [ShoppingBag, 'Paid orders', formatNumber(totals.orders)],
                            [Receipt, 'Per-order fees', formatPence(totals.fees_pence)],
                            [Globe, 'Live sites', formatNumber(totals.live_operators)],
                        ] as const
                    ).map(([Icon, l, v]) => (
                        <div key={l} className="panel flex items-center gap-3.5 p-[18px]">
                            <span className="text-accent-ink grid size-10 flex-none place-items-center rounded-xl border border-white/[.06] bg-[rgba(180,240,60,.08)]">
                                <Icon className="size-[18px]" />
                            </span>
                            <span className="min-w-0">
                                <span className="text-muted-foreground block truncate text-[13px]">{l}</span>
                                <span className="font-display mt-0.5 block text-[24px] leading-7 font-bold tabular-nums">{v}</span>
                            </span>
                        </div>
                    ))}
                </div>
                <div className="panel overflow-x-auto">
                    <table className="tbl w-full">
                        <thead>
                            <tr>
                                <th>Operator</th>
                                <th>Plan</th>
                                <th className="text-right">Orders</th>
                                <th className="text-right">Sales</th>
                                <th className="text-right">Fees</th>
                                <th className="hidden w-40 md:table-cell">Share of sales</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sorted.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-subtle p-8 text-center">
                                        No operators yet.
                                    </td>
                                </tr>
                            )}
                            {sorted.map((r) => (
                                <tr key={r.id} className="group cursor-pointer" onClick={() => router.visit(`/admin/operators/${r.slug}`)}>
                                    <td>
                                        <div className="flex items-center gap-2.5">
                                            <StatusBadge status={r.status as Operator['status']} />
                                            <Link href={`/admin/operators/${r.slug}`} className="font-medium group-hover:underline">
                                                {r.name}
                                            </Link>
                                        </div>
                                    </td>
                                    <td>{r.plan ?? (r.billing_model === 'done_for_you' ? 'Done for you' : '—')}</td>
                                    <td className="text-right tabular-nums">{formatNumber(r.orders)}</td>
                                    <td className="text-right tabular-nums">{formatPence(r.sales_pence)}</td>
                                    <td className="text-right tabular-nums">{formatPence(r.fees_pence)}</td>
                                    <td className="hidden md:table-cell">
                                        <span className="block h-1.5 overflow-hidden rounded-full bg-white/[.06]">
                                            <span
                                                className="bg-primary block h-full rounded-full"
                                                style={{
                                                    width: `${totals.sales_pence > 0 ? Math.round((r.sales_pence / totals.sales_pence) * 100) : 0}%`,
                                                }}
                                            />
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
