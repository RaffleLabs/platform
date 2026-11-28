import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { type BreadcrumbItem, type Operator, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Detail extends Operator {
    company_number: string | null;
    contact_email: string | null;
    domains: { id: number; host: string; is_primary: boolean; verified_at: string | null }[];
    users: { id: number; name: string; email: string; pivot: { role: string } }[];
    addons: { id: number; name: string; pivot: { price_pence_at_purchase: number | null } }[];
}

const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';

export default function OperatorShow({ operator, freeHost, plans }: { operator: Detail; freeHost: string; plans: { id: number; name: string }[] }) {
    const { flash } = usePage<SharedData>().props;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'RaffleLabs', href: '/admin' },
        { title: 'Operators', href: '/admin/operators' },
        { title: operator.name, href: `/admin/operators/${operator.slug}` },
    ];
    const form = useForm({ status: operator.status, billing_model: operator.billing_model ?? 'monthly', plan_id: operator.plan?.id ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('admin.operators.update', operator.slug), { preserveScroll: true });
    };
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={operator.name} />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-2xl font-semibold">{operator.name}</h1>
                    <StatusBadge status={operator.status} />
                    <Button variant="outline" size="sm" className="ml-auto" asChild>
                        <Link href={`/sites/${operator.slug}`}>Open site admin</Link>
                    </Button>
                </div>
                {flash?.success && <div className="rounded-lg border border-green-500/30 bg-green-500/10 px-4 py-2 text-sm">{flash.success}</div>}
                <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                    <div className="grid gap-6">
                        <section className="bg-card grid gap-2 rounded-xl border p-5 text-sm">
                            <h2 className="mb-1 font-semibold">Site</h2>
                            <div>
                                Free address:{' '}
                                <a className="underline" href={`https://${freeHost}`} target="_blank" rel="noreferrer">
                                    {freeHost}
                                </a>
                            </div>
                            {operator.domains.map((d) => (
                                <div key={d.id}>
                                    {d.host} {d.is_primary && '(primary)'} — {d.verified_at ? 'verified' : 'not verified yet'}
                                </div>
                            ))}
                            <div>Company number: {operator.company_number ?? '—'}</div>
                            <div>Contact: {operator.contact_email ?? '—'}</div>
                        </section>
                        <section className="bg-card rounded-xl border p-5 text-sm">
                            <h2 className="mb-3 font-semibold">Team</h2>
                            <ul className="grid gap-2">
                                {operator.users.map((u) => (
                                    <li key={u.id} className="flex justify-between">
                                        <span>
                                            {u.name} <span className="text-muted-foreground">{u.email}</span>
                                        </span>
                                        <span className="capitalize">{u.pivot.role}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="bg-card rounded-xl border p-5 text-sm">
                            <h2 className="mb-3 font-semibold">Add-ons bought</h2>
                            {operator.addons.length === 0 && <p className="text-muted-foreground">None.</p>}
                            <ul className="grid gap-2">
                                {operator.addons.map((a) => (
                                    <li key={a.id} className="flex justify-between">
                                        <span>{a.name}</span>
                                        <span>{formatPence(a.pivot.price_pence_at_purchase, 'Quoted')}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </div>
                    <form onSubmit={submit} className="bg-card grid content-start gap-4 rounded-xl border p-5">
                        <h2 className="font-semibold">Account</h2>
                        <div className="grid gap-1.5">
                            <Label htmlFor="status">Status</Label>
                            <select
                                id="status"
                                className={selectClass}
                                value={form.data.status}
                                onChange={(e) => form.setData('status', e.target.value as Operator['status'])}
                            >
                                <option value="onboarding">Onboarding</option>
                                <option value="live">Live</option>
                                <option value="paused">Paused</option>
                                <option value="suspended">Suspended (site goes offline)</option>
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="billing">Billing</Label>
                            <select
                                id="billing"
                                className={selectClass}
                                value={form.data.billing_model}
                                onChange={(e) => form.setData('billing_model', e.target.value as 'monthly' | 'done_for_you')}
                            >
                                <option value="monthly">Pay monthly</option>
                                <option value="done_for_you">Done for you (paid upfront)</option>
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="plan">Plan</Label>
                            <select
                                id="plan"
                                className={selectClass}
                                value={form.data.plan_id}
                                onChange={(e) => form.setData('plan_id', e.target.value === '' ? '' : Number(e.target.value))}
                            >
                                <option value="">No plan</option>
                                {plans.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <Button disabled={form.processing || !form.isDirty}>Save</Button>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}
