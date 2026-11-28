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
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">Platform sales and fees</h1>
                    <div className="flex gap-2">
                        <select
                            aria-label="Month"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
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
                        <div key={l} className="bg-card rounded-xl border p-4">
                            <div className="text-muted-foreground text-sm">{l}</div>
                            <div className="mt-1 text-2xl font-semibold tabular-nums">{v}</div>
                        </div>
                    ))}
                </div>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="p-3 font-medium">Operator</th>
                                <th className="p-3 font-medium">Plan</th>
                                <th className="p-3 text-right font-medium">Orders</th>
                                <th className="p-3 text-right font-medium">Sales</th>
                                <th className="p-3 text-right font-medium">Fees</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="p-3">
                                        <Link href={`/admin/operators/${r.slug}`} className="font-medium hover:underline">
                                            {r.name}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs capitalize">{r.status}</span>
                                    </td>
                                    <td className="p-3">{r.plan ?? (r.billing_model === 'done_for_you' ? 'Done for you' : '—')}</td>
                                    <td className="p-3 text-right tabular-nums">{formatNumber(r.orders)}</td>
                                    <td className="p-3 text-right tabular-nums">{formatPence(r.sales_pence)}</td>
                                    <td className="p-3 text-right tabular-nums">{formatPence(r.fees_pence)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
