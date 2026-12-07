import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { OrderStatus, type OrderRow } from './index';

interface OrderDetail extends OrderRow {
    subtotal_pence: number;
    credit_applied_pence: number;
    gateway: string | null;
    gateway_reference: string | null;
    failure_reason: string | null;
    card: { funding: string | null; last4: string | null } | null;
    refund_status: 'refunded' | 'due' | null;
    refunded_pence: number;
    refunded_card_pence: number;
    refunded_credit_pence: number;
    refundable: boolean;
    paid_at: string | null;
    lines: {
        id: number;
        competition: { id: number; title: string; verity_ref: string } | null;
        quantity: number;
        total_pence: number;
        status: 'pending' | 'entered' | 'refused' | 'withdrawn';
        owner_tag: string | null;
        refused_reason: string | null;
        refunded_at: string | null;
        refunded_pence: number;
        refund_note: string | null;
        refund_pence: number;
        competition_open: boolean;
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
                <Flash />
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
                                            {l.refunded_at ? (
                                                <>
                                                    <span className="pill pill-red">Refunded {formatPence(l.refunded_pence)}</span>
                                                    <span>{l.status === 'withdrawn' ? 'Tickets cancelled' : (l.refund_note ?? '')}</span>
                                                </>
                                            ) : l.status === 'entered' ? (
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
                        {order.refunded_pence > 0 ? (
                            <div className="flex justify-between text-[#f87171]">
                                <span>Refunded</span>
                                <span>
                                    {formatPence(order.refunded_pence)}
                                    <span className="text-muted-foreground block text-right text-xs">
                                        {[
                                            order.refunded_card_pence > 0 ? `${formatPence(order.refunded_card_pence)} to card` : null,
                                            order.refunded_credit_pence > 0 ? `${formatPence(order.refunded_credit_pence)} as credit` : null,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </span>
                                </span>
                            </div>
                        ) : (
                            order.refund_status === 'refunded' && <p className="text-muted-foreground text-sm">Refunded to the customer’s card.</p>
                        )}
                    </aside>
                </div>
                {order.refundable && site.canPublish && order.lines.some((l) => !l.refunded_at && l.status === 'entered') && (
                    <RefundPanel order={order} action={`${base}/orders/${order.reference}/refund`} />
                )}
            </div>
        </AppLayout>
    );
}

/** Refund some or all tickets: to the card (credit-paid parts back as credit) or all as site credit. */
function RefundPanel({ order, action }: { order: OrderDetail; action: string }) {
    const open = order.lines.filter((l) => !l.refunded_at && l.status === 'entered');
    const form = useForm({
        lines: open.map((l) => l.id),
        method: (order.gateway && order.gateway !== 'credit' ? 'original' : 'credit') as 'original' | 'credit',
        reason: '',
    });
    const total = open.filter((l) => form.data.lines.includes(l.id)).reduce((s, l) => s + l.refund_pence, 0);
    const errors = form.errors as Record<string, string>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (confirm(`Refund ${formatPence(total)}? This can’t be undone.`)) {
            form.post(action, { preserveScroll: true, onSuccess: () => form.reset('reason') });
        }
    };

    return (
        <form onSubmit={submit} className="panel grid max-w-2xl gap-4 p-5 text-sm">
            <div>
                <h2 className="font-semibold">Refund</h2>
                <p className="text-muted-foreground mt-1 text-[13px]">
                    While a competition is open, refunded tickets are cancelled and go back on sale. After it closes they stay in the draw, so the
                    refund is money only.
                </p>
            </div>
            <ul className="grid gap-2">
                {open.map((l) => (
                    <li key={l.id}>
                        <label className="flex items-center justify-between gap-3">
                            <span className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={form.data.lines.includes(l.id)}
                                    onChange={(e) =>
                                        form.setData(
                                            'lines',
                                            e.target.checked ? [...form.data.lines, l.id] : form.data.lines.filter((x) => x !== l.id),
                                        )
                                    }
                                />
                                {l.competition?.title ?? 'Tickets'} · {l.quantity} {l.quantity === 1 ? 'ticket' : 'tickets'}
                                {!l.competition_open && <span className="pill pill-grey">Closed: stays in draw</span>}
                            </span>
                            <span className="tabular-nums">{formatPence(l.refund_pence)}</span>
                        </label>
                    </li>
                ))}
            </ul>
            <fieldset className="grid gap-1.5 text-[13px]">
                <legend className="mb-1 font-medium">Refund to</legend>
                {order.gateway && order.gateway !== 'credit' && (
                    <label className="flex items-center gap-2">
                        <input type="radio" checked={form.data.method === 'original'} onChange={() => form.setData('method', 'original')} />
                        The way they paid (card{order.credit_applied_pence > 0 ? ', plus site credit for the part paid with credit' : ''})
                    </label>
                )}
                <label className="flex items-center gap-2">
                    <input type="radio" checked={form.data.method === 'credit'} onChange={() => form.setData('method', 'credit')} />
                    Site credit
                </label>
            </fieldset>
            <label className="grid gap-1 text-[13px]">
                <span className="font-medium">Reason (in the customer’s email)</span>
                <input
                    className="field"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    placeholder="e.g. Bought by mistake"
                />
                {errors.reason && <span className="text-xs text-[#f87171]">{errors.reason}</span>}
            </label>
            {errors.refund && (
                <div role="alert" className="rounded-[10px] border border-red-500/30 bg-red-500/10 px-3 py-2 text-[13px] text-red-200">
                    {errors.refund}
                </div>
            )}
            <div>
                <button className="btn btn-primary" disabled={form.processing || total === 0}>
                    Refund {formatPence(total, '£0')}
                </button>
            </div>
        </form>
    );
}
