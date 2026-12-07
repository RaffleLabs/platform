import { Field } from '@/components/dash/fields';
import { Page, PageHeader, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Plan {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
    price_pence: number;
    credit_pence: number;
    members: number;
}

interface Member {
    id: number;
    plan: string;
    status: 'active' | 'past_due';
    cancelling: boolean;
    renews: string | null;
    customer: { id: number; name: string; email: string } | null;
}

interface Props {
    supported: boolean;
    siteUrl: string;
    plans: Plan[];
    monthly_pence: number;
    members: Member[];
}

export default function Members({ supported, siteUrl, plans, monthly_pence, members }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ name: '', description: '', price: '', credit: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/members/plans`, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Members’ club', href: `${base}/members` },
            ]}
        >
            <Head title="Members’ club" />
            <Page>
                <PageHeader
                    title="Members’ club"
                    sub="Customers pay monthly and get site credit every month. Steady income for you, more value for them."
                    actions={
                        plans.some((p) => p.is_active) ? (
                            <a href={`${siteUrl}/members`} target="_blank" rel="noreferrer" className="btn">
                                View on site
                            </a>
                        ) : undefined
                    }
                />
                <Flash />
                {!supported && (
                    <div className="rounded-[10px] border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-sm">
                        The members’ club takes monthly card payments, which needs Cashflows as your payment provider (or test mode). DNA Payments
                        support is coming.
                    </div>
                )}
                <div className="grid grid-cols-2 gap-4">
                    <div className="panel p-[18px]">
                        <div className="text-muted-foreground text-[13px]">Members</div>
                        <div className="font-display mt-2 text-[28px] font-bold tabular-nums">{members.length.toLocaleString('en-GB')}</div>
                    </div>
                    <div className="panel p-[18px]">
                        <div className="text-muted-foreground text-[13px]">Monthly income</div>
                        <div className="font-display mt-2 text-[28px] font-bold tabular-nums">{formatPence(monthly_pence, '£0')}</div>
                    </div>
                </div>
                <Panel title="Plans" flush>
                    <table className="tbl w-full text-sm">
                        <thead>
                            <tr>
                                <th>Plan</th>
                                <th className="text-right">Price</th>
                                <th className="text-right">Credit each month</th>
                                <th className="text-right">Members</th>
                                <th>
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {plans.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground p-6 text-center">
                                        No plans yet. Create one below.
                                    </td>
                                </tr>
                            )}
                            {plans.map((p) => (
                                <tr key={p.id} className={p.is_active ? '' : 'opacity-60'}>
                                    <td>
                                        <div className="font-medium">{p.name}</div>
                                        {p.description && <div className="text-subtle text-xs">{p.description}</div>}
                                    </td>
                                    <td className="text-right tabular-nums">{formatPence(p.price_pence)}</td>
                                    <td className="text-right tabular-nums">{formatPence(p.credit_pence)}</td>
                                    <td className="text-right tabular-nums">{p.members}</td>
                                    <td className="text-right">
                                        <button
                                            type="button"
                                            className="btn btn-ghost btn-sm"
                                            onClick={() => router.post(`${base}/members/plans/${p.id}/toggle`, {}, { preserveScroll: true })}
                                        >
                                            {p.is_active ? 'Close to new members' : 'Open again'}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Panel>
                <Panel title="New plan" sub="Price and credit can’t change once people join: make a new plan instead">
                    <form onSubmit={submit} className="grid gap-4 md:grid-cols-4">
                        <Field label="Name" htmlFor="mp-name" error={form.errors.name}>
                            <input
                                id="mp-name"
                                className="field"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="Gold club"
                            />
                        </Field>
                        <Field label="Price a month (£)" htmlFor="mp-price" error={form.errors.price}>
                            <input
                                id="mp-price"
                                className="field"
                                inputMode="decimal"
                                value={form.data.price}
                                onChange={(e) => form.setData('price', e.target.value)}
                                placeholder="20"
                            />
                        </Field>
                        <Field label="Credit each month (£)" htmlFor="mp-credit" error={form.errors.credit}>
                            <input
                                id="mp-credit"
                                className="field"
                                inputMode="decimal"
                                value={form.data.credit}
                                onChange={(e) => form.setData('credit', e.target.value)}
                                placeholder="25"
                            />
                        </Field>
                        <Field label="One line about it" htmlFor="mp-desc" error={form.errors.description}>
                            <input
                                id="mp-desc"
                                className="field"
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </Field>
                        <div>
                            <button className="btn btn-primary" disabled={form.processing}>
                                Create plan
                            </button>
                        </div>
                    </form>
                </Panel>
                {members.length > 0 && (
                    <Panel title="Members" flush>
                        <table className="tbl w-full text-sm">
                            <tbody>
                                {members.map((m) => (
                                    <tr key={m.id}>
                                        <td>
                                            {m.customer && (
                                                <Link href={`${base}/customers/${m.customer.id}`} className="font-medium hover:underline">
                                                    {m.customer.name}
                                                </Link>
                                            )}
                                            <div className="text-subtle text-xs">{m.customer?.email}</div>
                                        </td>
                                        <td>{m.plan}</td>
                                        <td>
                                            {m.status === 'past_due' ? (
                                                <span className="pill pill-amber">Payment failed</span>
                                            ) : m.cancelling ? (
                                                <span className="pill pill-grey">Ends {m.renews ? formatDate(m.renews) : ''}</span>
                                            ) : (
                                                <span className="pill pill-green">Renews {m.renews ? formatDate(m.renews) : ''}</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Panel>
                )}
            </Page>
        </AppLayout>
    );
}
