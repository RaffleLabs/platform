import { Pagination, type Paginated } from '@/components/pagination';
import { SearchBox } from '@/components/search-box';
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
    const tone = { pending: 'pill-amber', paid: 'pill-blue', fulfilled: 'pill-green', failed: 'pill-red', cancelled: 'pill-grey' }[status];
    return <span className={`pill ${tone}`}>{orderStatusLabels[status]}</span>;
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
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="font-display text-[26px] leading-8 font-bold">Orders</h1>
                    <SearchBox
                        url={`${base}/orders`}
                        value={filters.q}
                        placeholder="Reference, email or surname"
                        extra={{ status: filters.status }}
                    />
                </div>
                <nav className="seg w-fit max-w-full overflow-x-auto" aria-label="Filter orders">
                    {tabs.map(([value, label]) => (
                        <Link
                            key={value}
                            href={`${base}/orders${value ? `?status=${value}` : ''}`}
                            className={cn('whitespace-nowrap', filters.status === value && 'on')}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <div className="panel overflow-x-auto">
                    <table className="tbl w-full">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Placed</th>
                                <th>Status</th>
                                <th className="text-right">Paid</th>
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
                                    <td className="font-mono">
                                        <Link href={`${base}/orders/${o.reference}`} className="hover:underline">
                                            {o.reference}
                                        </Link>
                                    </td>
                                    <td>
                                        {o.customer ? (
                                            <Link href={`${base}/customers/${o.customer.id}`} className="hover:underline">
                                                {o.customer.name}
                                                <span className="text-muted-foreground block text-xs">{o.customer.email}</span>
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="whitespace-nowrap">{formatDateTime(o.created_at)}</td>
                                    <td>
                                        <OrderStatus status={o.status} />
                                    </td>
                                    <td className="text-right tabular-nums">{formatPence(o.total_pence)}</td>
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
