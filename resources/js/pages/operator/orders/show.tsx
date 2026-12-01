import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { OrderStatus, type OrderRow } from './index';

interface OrderDetail extends OrderRow {
    subtotal_pence: number;
    credit_applied_pence: number;
    gateway: string | null;
    gateway_reference: string | null;
    failure_reason: string | null;
    card: { funding: string | null; last4: string | null } | null;
    refund_status: 'refunded' | 'due' | null;
    paid_at: string | null;
    lines: {
        id: number;
        competition: { id: number; title: string; verity_ref: string } | null;
        quantity: number;
        total_pence: number;
        status: 'pending' | 'entered' | 'refused';
        owner_tag: string | null;
        refused_reason: string | null;
    }[];
}

const gatewayLabels: Record<string, string> = { test: 'Test checkout', cashflows: 'Cashflows', dna: 'DNA Payments', credit: 'Site credit' };
const fundingLabels: Record<string, string> = { credit: 'Credit card', debit: 'Debit card', prepaid: 'Prepaid card', charge: 'Charge card' };

export default function OrderShow({ order }: { order: OrderDetail }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Orders', href: `${base}/orders` },
                { title: order.reference, href: `${base}/orders/${order.reference}` },
            ]}
        >
            <Head title={`Order ${order.reference}`} />
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="font-display font-mono text-[24px] leading-8 font-bold">{order.reference}</h1>
                    <OrderStatus status={order.status} />
                </div>
                <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                    <section className="panel">
                        <h2 className="border-b p-4 font-semibold">Tickets</h2>
                        <ul>
                            {order.lines.map((l) => (
                                <li key={l.id} className="flex flex-wrap items-start justify-between gap-4 border-t p-4 text-sm first:border-t-0">
                                    <div>
                                        {l.competition ? (
                                            <Link href={`${base}/competitions/${l.competition.id}`} className="font-medium hover:underline">
                                                {l.competition.title}
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                        <div className="text-muted-foreground mt-1 flex flex-wrap items-center gap-2 text-xs">
                                            <span>
                                                {l.quantity} {l.quantity === 1 ? 'ticket' : 'tickets'}
                                            </span>
                                            {l.status === 'entered' ? (
                                                <>
                                                    <span className="pill pill-green">Entered</span>
                                                    {l.owner_tag && <span className="font-mono">Entry code {l.owner_tag}</span>}
                                                </>
                                            ) : l.status === 'refused' ? (
                                                <span className="pill pill-red">Not entered: {l.refused_reason} (refunded as credit)</span>
                                            ) : (
                                                <span className="pill pill-amber">Not entered yet</span>
                                            )}
                                        </div>
                                    </div>
                                    <span className="tabular-nums">{formatPence(l.total_pence)}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                    <aside className="panel grid content-start gap-2 p-5 text-sm">
                        {order.customer && (
                            <Link href={`${base}/customers/${order.customer.id}`} className="font-medium hover:underline">
                                {order.customer.name}
                                <span className="text-muted-foreground block font-normal">{order.customer.email}</span>
                            </Link>
                        )}
                        <div className="mt-2 flex justify-between">
                            <span className="text-muted-foreground">Placed</span>
                            <span>{formatDateTime(order.created_at)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Tickets</span>
                            <span>{formatPence(order.subtotal_pence)}</span>
                        </div>
                        {order.credit_applied_pence > 0 && (
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Site credit</span>
                                <span>−{formatPence(order.credit_applied_pence)}</span>
                            </div>
                        )}
                        <div className="flex justify-between font-semibold">
                            <span>Paid</span>
                            <span>{formatPence(order.total_pence)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Payment</span>
                            <span>{order.gateway ? (gatewayLabels[order.gateway] ?? order.gateway) : '—'}</span>
                        </div>
                        {order.gateway_reference && (
                            <div className="text-muted-foreground font-mono text-xs break-all">{order.gateway_reference}</div>
                        )}
                        {order.card && (
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Card</span>
                                <span>
                                    {order.card.funding ? fundingLabels[order.card.funding] : 'Card type unknown'}
                                    {order.card.last4 ? ` ending ${order.card.last4}` : ''}
                                </span>
                            </div>
                        )}
                        {order.failure_reason && <p className="text-destructive">{order.failure_reason}</p>}
                        {order.refund_status === 'due' && (
                            <p className="rounded-lg border border-amber-500/40 bg-amber-500/10 p-2 text-sm">
                                Refund needed: we couldn’t refund this payment automatically. Please refund it from your payment provider’s portal.
                            </p>
                        )}
                        {order.refund_status === 'refunded' && <p className="text-muted-foreground text-sm">Refunded to the customer’s card.</p>}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
