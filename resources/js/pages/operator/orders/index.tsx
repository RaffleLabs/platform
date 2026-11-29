import { Pagination, type Paginated } from '@/components/pagination';
import { SearchBox } from '@/components/search-box';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

export interface OrderRow {
    id: number;
    reference: string;
    status: 'pending' | 'fulfilled' | 'failed' | 'cancelled' | 'paid';
    total_pence: number;
    created_at: string;
    lines_count: number;
    customer: { id: number; name: string; email: string } | null;
}

export const orderStatusLabels: Record<OrderRow['status'], string> = {
    pending: 'Awaiting payment',
    paid: 'Paid',
    fulfilled: 'Complete',
    failed: 'Payment failed',
    cancelled: 'Cancelled',
};

export function OrderStatus({ status }: { status: OrderRow['status'] }) {
    return <Badge variant={status === 'fulfilled' ? 'default' : 'secondary'}>{orderStatusLabels[status]}</Badge>;
}

export default function OrdersIndex({ orders, filters }: { orders: Paginated<OrderRow>; filters: { q: string; status: string } }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const tabs = [
        ['', 'All'],
        ['fulfilled', 'Complete'],
        ['pending', 'Awaiting payment'],
        ['failed', 'Failed'],
        ['cancelled', 'Cancelled'],
    ];
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Orders', href: `${base}/orders` },
            ]}
        >
            <Head title="Orders" />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">Orders</h1>
                    <SearchBox
                        url={`${base}/orders`}
                        value={filters.q}
                        placeholder="Reference, email or surname"
                        extra={{ status: filters.status }}
                    />
                </div>
                <nav className="flex flex-wrap gap-2" aria-label="Filter orders">
                    {tabs.map(([value, label]) => (
                        <Link
                            key={value}
                            href={`${base}/orders${value ? `?status=${value}` : ''}`}
                            className={cn(
                                'rounded-full border px-3 py-1 text-sm',
                                filters.status === value ? 'bg-foreground text-background border-foreground' : 'hover:bg-muted',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="p-3 font-medium">Order</th>
                                <th className="p-3 font-medium">Customer</th>
                                <th className="p-3 font-medium">Placed</th>
                                <th className="p-3 font-medium">Status</th>
                                <th className="p-3 text-right font-medium">Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.data.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground p-8 text-center">
                                        No orders yet.
                                    </td>
                                </tr>
                            )}
                            {orders.data.map((o) => (
                                <tr key={o.id} className="hover:bg-muted/40 border-t">
                                    <td className="p-3 font-mono">
                                        <Link href={`${base}/orders/${o.reference}`} className="hover:underline">
                                            {o.reference}
                                        </Link>
                                    </td>
                                    <td className="p-3">
                                        {o.customer ? (
                                            <Link href={`${base}/customers/${o.customer.id}`} className="hover:underline">
                                                {o.customer.name}
                                                <span className="text-muted-foreground block text-xs">{o.customer.email}</span>
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="p-3 whitespace-nowrap">{formatDateTime(o.created_at)}</td>
                                    <td className="p-3">
                                        <OrderStatus status={o.status} />
                                    </td>
                                    <td className="p-3 text-right tabular-nums">{formatPence(o.total_pence)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination links={orders.links} />
            </div>
        </AppLayout>
    );
}
