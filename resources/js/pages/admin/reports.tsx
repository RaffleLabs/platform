import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';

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
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="font-display text-[26px] leading-8 font-bold">Platform sales and fees</h1>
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
                    {[
                        ['Sales through RaffleLabs', formatPence(totals.sales_pence)],
                        ['Orders', formatNumber(totals.orders)],
                        ['Per-order fees', formatPence(totals.fees_pence)],
                        ['Live sites', formatNumber(totals.live_operators)],
                    ].map(([l, v]) => (
                        <div key={l} className="panel p-4">
                            <div className="text-muted-foreground text-sm">{l}</div>
                            <div className="mt-1 text-2xl font-semibold tabular-nums">{v}</div>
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
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td>
                                        <Link href={`/admin/operators/${r.slug}`} className="font-medium hover:underline">
                                            {r.name}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs capitalize">{r.status}</span>
                                    </td>
                                    <td>{r.plan ?? (r.billing_model === 'done_for_you' ? 'Done for you' : '—')}</td>
                                    <td className="text-right tabular-nums">{formatNumber(r.orders)}</td>
                                    <td className="text-right tabular-nums">{formatPence(r.sales_pence)}</td>
                                    <td className="text-right tabular-nums">{formatPence(r.fees_pence)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
