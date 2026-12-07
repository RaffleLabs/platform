import { hash } from '@/components/dash/thumb';
import { Pagination, type Paginated } from '@/components/pagination';
import { SearchBox } from '@/components/search-box';
import { initials } from '@/components/shell/nav';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Download, Upload } from 'lucide-react';

interface CustomerRow {
    id: number;
    name: string;
    email: string;
    credit_pence: number;
    orders_count: number;
    spent_pence: number;
    marketing_opt_in: boolean;
    created_at: string;
    /** How many signs of possible harm App\\Customers\\HarmSignals found (0 = none). */
    signals: number;
    /** On a break, closed or with entries paused. */
    blocked: boolean;
}

export default function CustomersIndex({ customers, filters }: { customers: Paginated<CustomerRow>; filters: { q: string } }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Customers', href: `${base}/customers` },
            ]}
        >
            <Head title="Customers" />
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="font-display text-[26px] leading-8 font-bold">Customers</h1>
                    <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                        <SearchBox url={`${base}/customers`} value={filters.q} placeholder="Name or email" />
                        {site.canPublish && (
                            <Button variant="outline" asChild>
                                <Link href={`${base}/customers/import`}>
                                    <Upload /> Import customers
                                </Link>
                            </Button>
                        )}
                        {site.canPublish && (
                            <Button variant="outline" asChild>
                                <a href={`${base}/customers-marketing.csv`}>
                                    <Download /> Marketing list
                                </a>
                            </Button>
                        )}
                    </div>
                </div>
                <div className="panel overflow-x-auto">
                    <table className="tbl w-full">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Joined</th>
                                <th className="text-right">Orders</th>
                                <th className="text-right">Spent</th>
                                <th className="text-right">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {customers.data.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground p-8 text-center">
                                        No customers yet.
                                    </td>
                                </tr>
                            )}
                            {customers.data.map((c) => (
                                <tr key={c.id} className="hover:bg-muted/40 border-t">
                                    <td>
                                        <div className="flex items-center gap-3">
                                            <span
                                                className="grid size-8 flex-none place-items-center rounded-full text-[11px] font-bold text-black"
                                                style={{ background: `hsl(${hash(c.email) % 360} 70% 72%)` }}
                                            >
                                                {initials(c.name)}
                                            </span>
                                            <div className="min-w-0">
                                                <Link href={`${base}/customers/${c.id}`} className="font-medium hover:underline">
                                                    {c.name}
                                                </Link>
                                                <span className="text-muted-foreground block text-xs">{c.email}</span>
                                                {(c.signals > 0 || c.blocked) && (
                                                    <span className="mt-1 flex flex-wrap gap-1 text-[11px] font-medium">
                                                        {c.signals > 0 && (
                                                            <span className="rounded bg-amber-500/15 px-1.5 py-0.5 text-amber-600 dark:text-amber-400">
                                                                Check wellbeing ({c.signals})
                                                            </span>
                                                        )}
                                                        {c.blocked && <span className="bg-muted rounded px-1.5 py-0.5">Can’t enter</span>}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </td>
                                    <td>{formatDate(c.created_at)}</td>
                                    <td className="text-right tabular-nums">{c.orders_count}</td>
                                    <td className="text-right tabular-nums">{formatPence(c.spent_pence)}</td>
                                    <td className="text-right tabular-nums">{formatPence(c.credit_pence)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination links={customers.links} />
            </div>
        </AppLayout>
    );
}
