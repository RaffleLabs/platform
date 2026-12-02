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
    wellbeing: Wellbeing;
}

interface Wellbeing {
    signals: { key: string; label: string; detail: string }[];
    status: 'ok' | 'break' | 'closed' | 'restricted';
    break_until: string | null;
    closed_at: string | null;
    restricted_at: string | null;
    restriction_reason: string | null;
    monthly_limit_pence: number | null;
    spent_this_month_pence: number;
    notes: { id: number; kind: string; body: string; created_at: string; by: string | null }[];
}

const noteKinds: Record<string, string> = {
    note: 'Note',
    restricted: 'Entries paused',
    lifted: 'Entries allowed',
    closed: 'Account closed',
    break: 'Break',
};

/**
 * Responsible play for one customer (DCMS Voluntary Code 1.6 and 1.7): the signs of possible harm worked out
 * by App\Customers\HarmSignals, their limit and breaks, a way to pause their entries, and a private log of every
 * check and conversation.
 */
function WellbeingPanel({ w, base, id, canAct }: { w: Wellbeing; base: string; id: number; canAct: boolean }) {
    const action = useForm({ reason: '' });
    const note = useForm({ body: '' });
    const restricted = w.status === 'restricted';
    const status: Record<Wellbeing['status'], string> = {
        ok: 'Can enter',
        break: `On a break until ${w.break_until ? formatDateTime(w.break_until) : ''}`,
        closed: `Closed their account ${w.closed_at ? formatDateTime(w.closed_at) : ''}`,
        restricted: `Entries paused ${w.restricted_at ? formatDateTime(w.restricted_at) : ''}`,
    };
    return (
        <section className="panel">
            <h2 className="border-b p-4 font-semibold">Wellbeing</h2>
            <div className="grid gap-4 p-4 text-sm">
                <p>
                    <span className="font-medium">{status[w.status]}</span>
                    {restricted && w.restriction_reason && <span className="text-muted-foreground"> · {w.restriction_reason}</span>}
                    <span className="text-muted-foreground block">
                        Spent {formatPence(w.spent_this_month_pence)} this month ·{' '}
                        {w.monthly_limit_pence === null ? 'no limit set' : `their limit is ${formatPence(w.monthly_limit_pence)}`}
                    </span>
                </p>
                {w.signals.length === 0 ? (
                    <p className="text-muted-foreground">No signs to check on right now.</p>
                ) : (
                    <ul className="grid gap-2">
                        {w.signals.map((s) => (
                            <li key={s.key} className="rounded-md border border-amber-500/40 bg-amber-500/10 p-3">
                                <span className="font-medium">{s.label}</span>
                                <span className="text-muted-foreground block">{s.detail}</span>
                            </li>
                        ))}
                    </ul>
                )}
                {canAct && w.status !== 'closed' && (
                    <form
                        className="grid gap-2"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            action.post(`${base}/customers/${id}/${restricted ? 'lift' : 'restrict'}`, {
                                preserveScroll: true,
                                onSuccess: () => action.reset(),
                            });
                        }}
                    >
                        <Label htmlFor="reason">{restricted ? 'Why entries can start again' : 'Pause their entries'}</Label>
                        <Input
                            id="reason"
                            value={action.data.reason}
                            onChange={(e) => action.setData('reason', e.target.value)}
                            placeholder={restricted ? 'Spoke on the phone and agreed a lower limit' : 'Spending rising fast; calling them first'}
                        />
                        <InputError message={action.errors.reason} />
                        <Button variant={restricted ? 'outline' : 'destructive'} disabled={action.processing} className="justify-self-start">
                            {restricted ? 'Allow entries again' : 'Pause entries'}
                        </Button>
                        {!restricted && (
                            <p className="text-muted-foreground text-xs">
                                They can still sign in and see their tickets and credit, but can’t enter until you allow it.
                            </p>
                        )}
                    </form>
                )}
                {canAct && (
                    <form
                        className="grid gap-2"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            note.post(`${base}/customers/${id}/notes`, { preserveScroll: true, onSuccess: () => note.reset() });
                        }}
                    >
                        <Label htmlFor="body">Add a private note</Label>
                        <textarea
                            id="body"
                            className="field min-h-20 py-2"
                            value={note.data.body}
                            onChange={(e) => note.setData('body', e.target.value)}
                            placeholder="Emailed to check in and pointed them to the support links. They set a £50 limit."
                        />
                        <InputError message={note.errors.body} />
                        <Button variant="outline" disabled={note.processing} className="justify-self-start">
                            Save note
                        </Button>
                    </form>
                )}
                {w.notes.length > 0 && (
                    <ul className="grid gap-2 border-t pt-3">
                        {w.notes.map((n) => (
                            <li key={n.id}>
                                <span className="font-medium">{noteKinds[n.kind] ?? n.kind}</span>
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {formatDateTime(n.created_at)}
                                    {n.by ? ` · ${n.by}` : ''}
                                </span>
                                <span className="block whitespace-pre-line">{n.body}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}

const reasons: Record<string, string> = { instant_win: 'Instant win', order: 'Spent on order', refund: 'Refund', adjustment: 'Adjustment' };

export default function CustomerShow({ customer: c, orders, credit, wellbeing }: Props) {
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
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">{c.name}</h1>
                    <p className="text-muted-foreground text-sm">
                        {c.email}
                        {c.phone ? ` · ${c.phone}` : ''} · born {c.date_of_birth} · joined {formatDateTime(c.created_at)}
                    </p>
                </div>
                <Flash />
                <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                    <div className="grid content-start gap-6">
                        <WellbeingPanel w={wellbeing} base={base} id={c.id} canAct={site.canPublish} />
                        <section className="panel">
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
                        <section className="panel">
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
                        <section className="panel grid gap-1 p-5">
                            <span className="text-muted-foreground text-sm">Site credit</span>
                            <span className="text-3xl font-semibold tabular-nums">{formatPence(c.credit_pence)}</span>
                        </section>
                        {site.canPublish && (
                            <form onSubmit={submit} className="panel grid gap-3 p-5">
                                <h2 className="font-semibold">Adjust credit</h2>
                                <select
                                    aria-label="Add or remove"
                                    className="field h-9 w-auto pr-8 text-[13px]"
                                    value={form.data.direction}
                                    onChange={(e) => form.setData('direction', e.target.value)}
                                >
                                    <option value="add">Add credit</option>
                                    <option value="remove">Remove credit</option>
                                </select>
                                <div className="grid content-start gap-1.5">
                                    <Label htmlFor="amount">Amount (£)</Label>
                                    <Input
                                        id="amount"
                                        inputMode="decimal"
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                    <InputError message={form.errors.amount} />
                                </div>
                                <div className="grid content-start gap-1.5">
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
