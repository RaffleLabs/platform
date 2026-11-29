import InputError from '@/components/input-error';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'RaffleLabs', href: '/admin' },
    { title: 'Operators', href: '/admin/operators' },
];

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

type Option = { id: number; name: string };

function NewOperator({ plans, packages }: { plans: Option[]; packages: Option[] }) {
    const form = useForm({ name: '', slug: '', billing_model: 'monthly', plan_id: '', package_id: '', owner_name: '', owner_email: '' });
    const select = 'border-input bg-background h-9 w-full rounded-md border px-2 text-sm';
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('admin.operators.store'));
    };
    const slugify = (v: string) =>
        v
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .slice(0, 40);
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button>New operator</Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>New operator</DialogTitle>
                        <DialogDescription>Sets up their site and database, and emails the owner a link to choose a password.</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="op-name">Business name</Label>
                        <Input
                            id="op-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData((d) => ({
                                    ...d,
                                    name: e.target.value,
                                    slug: d.slug === slugify(d.name) ? slugify(e.target.value) : d.slug,
                                }))
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="op-slug">Free web address</Label>
                        <Input id="op-slug" value={form.data.slug} onChange={(e) => form.setData('slug', slugify(e.target.value))} />
                        <p className="text-muted-foreground text-xs">{form.data.slug || 'name'}.rafflelabs.co.uk</p>
                        <InputError message={form.errors.slug} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="op-billing">Billing</Label>
                            <select
                                id="op-billing"
                                className={select}
                                value={form.data.billing_model}
                                onChange={(e) => form.setData('billing_model', e.target.value)}
                            >
                                <option value="monthly">Pay monthly</option>
                                <option value="done_for_you">Done for you</option>
                            </select>
                        </div>
                        {form.data.billing_model === 'monthly' ? (
                            <div className="grid gap-1.5">
                                <Label htmlFor="op-plan">Plan</Label>
                                <select
                                    id="op-plan"
                                    className={select}
                                    value={form.data.plan_id}
                                    onChange={(e) => form.setData('plan_id', e.target.value)}
                                >
                                    <option value="">Choose later</option>
                                    {plans.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ) : (
                            <div className="grid gap-1.5">
                                <Label htmlFor="op-package">Package</Label>
                                <select
                                    id="op-package"
                                    className={select}
                                    value={form.data.package_id}
                                    onChange={(e) => form.setData('package_id', e.target.value)}
                                >
                                    <option value="">Choose later</option>
                                    {packages.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="op-owner">Owner’s name</Label>
                            <Input id="op-owner" value={form.data.owner_name} onChange={(e) => form.setData('owner_name', e.target.value)} />
                            <InputError message={form.errors.owner_name} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="op-email">Owner’s email</Label>
                            <Input
                                id="op-email"
                                type="email"
                                value={form.data.owner_email}
                                onChange={(e) => form.setData('owner_email', e.target.value)}
                            />
                            <InputError message={form.errors.owner_email} />
                        </div>
                    </div>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="ghost">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={form.processing}>Create</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function OperatorsIndex({
    operators,
    filters,
    plans,
    packages,
}: {
    operators: Paginated<Operator>;
    filters: { q: string };
    plans: Option[];
    packages: Option[];
}) {
    const [q, setQ] = useState(filters.q ?? '');
    const search = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('admin.operators.index'), { q }, { preserveState: true, replace: true });
    };
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Operators" />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">
                        Operators <span className="text-muted-foreground text-base font-normal">({operators.total})</span>
                    </h1>
                    <div className="flex gap-2">
                        <form onSubmit={search}>
                            <Input
                                aria-label="Search operators"
                                placeholder="Search name or slug"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                className="w-64"
                            />
                        </form>
                        <NewOperator plans={plans} packages={packages} />
                    </div>
                </div>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="p-3 font-medium">Operator</th>
                                <th className="p-3 font-medium">Status</th>
                                <th className="p-3 font-medium">Billing</th>
                                <th className="p-3 font-medium">Plan / package</th>
                                <th className="p-3 font-medium">Team</th>
                            </tr>
                        </thead>
                        <tbody>
                            {operators.data.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground p-6 text-center">
                                        No operators found.
                                    </td>
                                </tr>
                            )}
                            {operators.data.map((o) => (
                                <tr key={o.id} className="border-t">
                                    <td className="p-3">
                                        <Link href={route('admin.operators.show', o.slug)} className="font-medium hover:underline">
                                            {o.name}
                                        </Link>
                                        <div className="text-muted-foreground">{o.slug}</div>
                                    </td>
                                    <td className="p-3">
                                        <StatusBadge status={o.status} />
                                    </td>
                                    <td className="p-3">{o.billing_model === 'done_for_you' ? 'Done for you' : 'Pay monthly'}</td>
                                    <td className="p-3">{o.plan?.name ?? o.package?.name ?? '—'}</td>
                                    <td className="p-3 tabular-nums">{o.users_count ?? 0}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {operators.links.length > 3 && (
                    <nav className="flex flex-wrap gap-1">
                        {operators.links.map((l, i) => (
                            <Link
                                key={i}
                                href={l.url ?? '#'}
                                preserveScroll
                                className={`rounded-md border px-3 py-1 text-sm ${l.active ? 'bg-primary text-primary-foreground' : ''} ${l.url ? '' : 'pointer-events-none opacity-50'}`}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ))}
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}
