import { BarChart } from '@/components/bar-chart';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

interface Props {
    days: number;
    totals: {
        sales_pence: number;
        card_pence: number;
        orders: number;
        average_pence: number;
        discounts_pence: number;
        credit_pence: number;
        new_customers: number;
    };
    byDay: { date: string; sales_pence: number; orders: number }[];
    top: { id: number; title: string; tickets: number; sales_pence: number }[];
}

export default function Reports({ days, totals, byDay, top }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const tiles = [
        ['Sales', formatPence(totals.sales_pence)],
        ['Orders', formatNumber(totals.orders)],
        ['Average order', formatPence(totals.average_pence)],
        ['New customers', formatNumber(totals.new_customers)],
        ['Paid by card', formatPence(totals.card_pence)],
        ['Paid with credit', formatPence(totals.credit_pence)],
        ['Discount codes', formatPence(totals.discounts_pence)],
    ];
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Reports', href: `${base}/reports` },
            ]}
        >
            <Head title="Reports" />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">Reports</h1>
                    <nav className="flex gap-2" aria-label="Period">
                        {[7, 30, 90].map((d) => (
                            <Link
                                key={d}
                                href={`${base}/reports?days=${d}`}
                                className={cn(
                                    'rounded-full border px-3 py-1 text-sm',
                                    days === d ? 'bg-foreground text-background border-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {d} days
                            </Link>
                        ))}
                    </nav>
                </div>
                <div className="grid grid-cols-2 gap-4 md:grid-cols-4 xl:grid-cols-7">
                    {tiles.map(([label, value]) => (
                        <div key={label} className="bg-card rounded-xl border p-4">
                            <div className="text-muted-foreground text-sm">{label}</div>
                            <div className="mt-1 text-2xl font-semibold tabular-nums">{value}</div>
                        </div>
                    ))}
                </div>
                <section className="bg-card rounded-xl border p-5">
                    <h2 className="mb-4 font-semibold">Sales by day</h2>
                    <BarChart data={byDay} label={`Sales by day for the last ${days} days`} />
                </section>
                <section className="bg-card rounded-xl border">
                    <h2 className="border-b p-4 font-semibold">Best-selling competitions</h2>
                    {top.length === 0 ? (
                        <p className="text-muted-foreground p-4 text-sm">No sales in this period.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr>
                                    <th className="p-3 font-medium">Competition</th>
                                    <th className="p-3 text-right font-medium">Tickets</th>
                                    <th className="p-3 text-right font-medium">Sales</th>
                                </tr>
                            </thead>
                            <tbody>
                                {top.map((t) => (
                                    <tr key={t.id} className="border-t">
                                        <td className="p-3">
                                            <Link href={`${base}/competitions/${t.id}`} className="hover:underline">
                                                {t.title}
                                            </Link>
                                        </td>
                                        <td className="p-3 text-right tabular-nums">{formatNumber(t.tickets)}</td>
                                        <td className="p-3 text-right tabular-nums">{formatPence(t.sales_pence)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
