import { Pagination, type Paginated } from '@/components/pagination';
import { SearchBox } from '@/components/search-box';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface CustomerRow {
    id: number;
    name: string;
    email: string;
    credit_pence: number;
    orders_count: number;
    spent_pence: number;
    marketing_opt_in: boolean;
    created_at: string;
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
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">Customers</h1>
                    <div className="flex gap-2">
                        <SearchBox url={`${base}/customers`} value={filters.q} placeholder="Name or email" />
                        {site.canPublish && (
                            <Button variant="outline" asChild>
                                <a href={`${base}/customers-marketing.csv`}>
                                    <Download /> Marketing list
                                </a>
                            </Button>
                        )}
                    </div>
                </div>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="p-3 font-medium">Customer</th>
                                <th className="p-3 font-medium">Joined</th>
                                <th className="p-3 text-right font-medium">Orders</th>
                                <th className="p-3 text-right font-medium">Spent</th>
                                <th className="p-3 text-right font-medium">Credit</th>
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
                                    <td className="p-3">
                                        <Link href={`${base}/customers/${c.id}`} className="font-medium hover:underline">
                                            {c.name}
                                        </Link>
                                        <span className="text-muted-foreground block text-xs">{c.email}</span>
                                    </td>
                                    <td className="p-3">{formatDate(c.created_at)}</td>
                                    <td className="p-3 text-right tabular-nums">{c.orders_count}</td>
                                    <td className="p-3 text-right tabular-nums">{formatPence(c.spent_pence)}</td>
                                    <td className="p-3 text-right tabular-nums">{formatPence(c.credit_pence)}</td>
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
