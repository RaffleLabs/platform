import { Field } from '@/components/dash/fields';
import { Page, PageHeader, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Row {
    id: number;
    name: string;
    code: string;
    email: string | null;
    is_active: boolean;
    commission_type: 'percent' | 'fixed';
    commission_value: number;
    window_days: number;
    clicks: number;
    signups: number;
    orders: number;
    sales_pence: number;
    earned_pence: number;
    paid_pence: number;
}

export default function Affiliates({ affiliates, siteUrl }: { affiliates: Row[]; siteUrl: string }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const [copied, setCopied] = useState<number | null>(null);
    const form = useForm({ name: '', code: '', email: '', commission_type: 'percent', commission: '10', window_days: 30 });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/influencers`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const owed = (a: Row) => Math.max(0, a.earned_pence - a.paid_pence);

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Influencers', href: `${base}/influencers` },
            ]}
        >
            <Head title="Influencers" />
            <Page>
                <PageHeader
                    title="Influencers"
                    sub="Give each influencer or partner their own link. See the visits, sign-ups and sales they bring, and what you owe them."
                />
                <Flash />
                <Panel flush>
                    <div className="overflow-x-auto">
                        <table className="tbl w-full text-sm">
                            <thead>
                                <tr>
                                    <th>Influencer</th>
                                    <th className="text-right">Visits</th>
                                    <th className="text-right">Sign-ups</th>
                                    <th className="text-right">Orders</th>
                                    <th className="text-right">Sales</th>
                                    <th className="text-right">Earned</th>
                                    <th className="text-right">Owed</th>
                                    <th>
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {affiliates.length === 0 && (
                                    <tr>
                                        <td colSpan={8} className="text-muted-foreground p-6 text-center">
                                            No influencer links yet.
                                        </td>
                                    </tr>
                                )}
                                {affiliates.map((a) => (
                                    <tr key={a.id} className={a.is_active ? '' : 'opacity-60'}>
                                        <td>
                                            <div className="font-medium">{a.name}</div>
                                            <button
                                                type="button"
                                                className="text-subtle hover:text-foreground inline-flex items-center gap-1 font-mono text-xs"
                                                onClick={() => {
                                                    navigator.clipboard?.writeText(`${siteUrl}/?ref=${a.code}`);
                                                    setCopied(a.id);
                                                    window.setTimeout(() => setCopied(null), 1500);
                                                }}
                                            >
                                                ?ref={a.code} {copied === a.id ? <Check className="size-3" /> : <Copy className="size-3" />}
                                            </button>
                                            <div className="text-subtle text-xs">
                                                {a.commission_type === 'percent'
                                                    ? `${a.commission_value}% of sales`
                                                    : `${formatPence(a.commission_value)} an order`}
                                                {a.window_days > 0 ? ` · ${a.window_days} days after sign-up` : ''}
                                            </div>
                                        </td>
                                        <td className="text-right tabular-nums">{a.clicks.toLocaleString('en-GB')}</td>
                                        <td className="text-right tabular-nums">{a.signups.toLocaleString('en-GB')}</td>
                                        <td className="text-right tabular-nums">{a.orders.toLocaleString('en-GB')}</td>
                                        <td className="text-right tabular-nums">{formatPence(a.sales_pence, '£0')}</td>
                                        <td className="text-right tabular-nums">{formatPence(a.earned_pence, '£0')}</td>
                                        <td className="text-right font-semibold tabular-nums">{formatPence(owed(a), '£0')}</td>
                                        <td className="text-right whitespace-nowrap">
                                            {owed(a) > 0 && (
                                                <button
                                                    type="button"
                                                    className="btn btn-sm"
                                                    onClick={() =>
                                                        confirm(`Record a payment of ${formatPence(owed(a))} to ${a.name}?`) &&
                                                        router.post(
                                                            `${base}/influencers/${a.id}/payouts`,
                                                            { amount: (owed(a) / 100).toFixed(2) },
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Mark paid
                                                </button>
                                            )}{' '}
                                            <button
                                                type="button"
                                                className="btn btn-ghost btn-sm"
                                                onClick={() => router.post(`${base}/influencers/${a.id}/toggle`, {}, { preserveScroll: true })}
                                            >
                                                {a.is_active ? 'Turn off' : 'Turn on'}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Panel>
                <Panel title="New influencer link">
                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-3">
                        <Field label="Name" htmlFor="aff-name" error={form.errors.name}>
                            <input id="aff-name" className="field" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        </Field>
                        <Field
                            label="Code (in their link)"
                            htmlFor="aff-code"
                            error={form.errors.code}
                            hint={`${siteUrl}/?ref=${form.data.code || 'CODE'}`}
                        >
                            <input
                                id="aff-code"
                                className="field font-mono uppercase"
                                value={form.data.code}
                                onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                placeholder="JAMES"
                            />
                        </Field>
                        <Field label="Email (optional)" htmlFor="aff-email" error={form.errors.email}>
                            <input
                                id="aff-email"
                                type="email"
                                className="field"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                            />
                        </Field>
                        <Field label="Commission" htmlFor="aff-commission" error={form.errors.commission}>
                            <div className="flex gap-2">
                                <select
                                    aria-label="Commission type"
                                    className="field"
                                    value={form.data.commission_type}
                                    onChange={(e) => form.setData('commission_type', e.target.value)}
                                >
                                    <option value="percent">% of sales</option>
                                    <option value="fixed">£ per order</option>
                                </select>
                                <input
                                    id="aff-commission"
                                    className="field"
                                    inputMode="decimal"
                                    value={form.data.commission}
                                    onChange={(e) => form.setData('commission', e.target.value)}
                                />
                            </div>
                        </Field>
                        <Field
                            label="Count orders for (days after sign-up)"
                            htmlFor="aff-window"
                            error={form.errors.window_days}
                            hint="Customers who sign up through the link keep earning them commission for this long. 0: only the visit itself."
                        >
                            <input
                                id="aff-window"
                                type="number"
                                min={0}
                                max={365}
                                className="field"
                                value={form.data.window_days}
                                onChange={(e) => form.setData('window_days', Number(e.target.value))}
                            />
                        </Field>
                        <div className="flex items-end">
                            <button className="btn btn-primary" disabled={form.processing}>
                                Create link
                            </button>
                        </div>
                    </form>
                </Panel>
                <p className="text-muted-foreground text-xs">
                    Commission is worked out on what customers paid for tickets, after discount codes. Test-mode orders don’t count. Links work on any
                    page of your site, e.g. {siteUrl}/competitions/your-competition?ref=CODE.
                </p>
            </Page>
        </AppLayout>
    );
}
