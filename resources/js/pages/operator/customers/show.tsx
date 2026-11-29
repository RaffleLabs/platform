import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { OrderStatus, type OrderRow } from '../orders/index';

interface Props {
    customer: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        date_of_birth: string | null;
        credit_pence: number;
        marketing_opt_in: boolean;
        created_at: string;
        last_login_at: string | null;
        owner_ref: string;
    };
    orders: OrderRow[];
    credit: { id: number; amount_pence: number; reason: string; note: string | null; balance_after_pence: number; created_at: string }[];
}

const reasons: Record<string, string> = { instant_win: 'Instant win', order: 'Spent on order', refund: 'Refund', adjustment: 'Adjustment' };

export default function CustomerShow({ customer: c, orders, credit }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ direction: 'add', amount: '', note: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/customers/${c.id}/credit`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Customers', href: `${base}/customers` },
                { title: c.name, href: `${base}/customers/${c.id}` },
            ]}
        >
            <Head title={c.name} />
            <div className="flex flex-col gap-6 p-6">
                <div>
                    <h1 className="text-2xl font-semibold">{c.name}</h1>
                    <p className="text-muted-foreground text-sm">
                        {c.email}
                        {c.phone ? ` · ${c.phone}` : ''} · born {c.date_of_birth} · joined {formatDateTime(c.created_at)}
                    </p>
                </div>
                <Flash />
                <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                    <div className="grid content-start gap-6">
                        <section className="bg-card rounded-xl border">
                            <h2 className="border-b p-4 font-semibold">Orders</h2>
                            {orders.length === 0 ? (
                                <p className="text-muted-foreground p-4 text-sm">No orders.</p>
                            ) : (
                                <ul>
                                    {orders.map((o) => (
                                        <li key={o.id} className="flex items-center justify-between gap-4 border-t p-4 text-sm first:border-t-0">
                                            <Link href={`${base}/orders/${o.reference}`} className="font-mono hover:underline">
                                                {o.reference}
                                            </Link>
                                            <span className="text-muted-foreground">{formatDateTime(o.created_at)}</span>
                                            <OrderStatus status={o.status} />
                                            <span className="tabular-nums">{formatPence(o.total_pence)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <section className="bg-card rounded-xl border">
                            <h2 className="border-b p-4 font-semibold">Credit history</h2>
                            {credit.length === 0 ? (
                                <p className="text-muted-foreground p-4 text-sm">No credit yet.</p>
                            ) : (
                                <ul>
                                    {credit.map((t) => (
                                        <li key={t.id} className="grid grid-cols-[1fr_auto_auto] gap-4 border-t p-4 text-sm first:border-t-0">
                                            <span>
                                                {reasons[t.reason] ?? t.reason}
                                                {t.note && <span className="text-muted-foreground"> · {t.note}</span>}
                                                <span className="text-muted-foreground block text-xs">{formatDateTime(t.created_at)}</span>
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {t.amount_pence > 0 ? '+' : '−'}
                                                {formatPence(Math.abs(t.amount_pence))}
                                            </span>
                                            <span className="text-muted-foreground tabular-nums">{formatPence(t.balance_after_pence)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                    <aside className="grid content-start gap-6">
                        <section className="bg-card grid gap-1 rounded-xl border p-5">
                            <span className="text-muted-foreground text-sm">Site credit</span>
                            <span className="text-3xl font-semibold tabular-nums">{formatPence(c.credit_pence)}</span>
                        </section>
                        {site.canPublish && (
                            <form onSubmit={submit} className="bg-card grid gap-3 rounded-xl border p-5">
                                <h2 className="font-semibold">Adjust credit</h2>
                                <select
                                    aria-label="Add or remove"
                                    className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                                    value={form.data.direction}
                                    onChange={(e) => form.setData('direction', e.target.value)}
                                >
                                    <option value="add">Add credit</option>
                                    <option value="remove">Remove credit</option>
                                </select>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="amount">Amount (£)</Label>
                                    <Input
                                        id="amount"
                                        inputMode="decimal"
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                    <InputError message={form.errors.amount} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="note">Note (the customer sees this)</Label>
                                    <Input
                                        id="note"
                                        value={form.data.note}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                        placeholder="Goodwill gesture"
                                    />
                                    <InputError message={form.errors.note} />
                                </div>
                                <Button disabled={form.processing}>Save</Button>
                            </form>
                        )}
                        <p className="text-muted-foreground text-xs">
                            Draw records show this customer as <span className="font-mono">{c.owner_ref}</span> (hashed in public records).
                            {c.marketing_opt_in ? ' Opted in to marketing.' : ' Not opted in to marketing.'}
                        </p>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
