import { EmptyState, Page, PageHeader } from '@/components/dash/page';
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
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Building2, ChevronRight, Search } from 'lucide-react';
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
                    <div className="grid content-start gap-1.5">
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
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="op-slug">Free web address</Label>
                        <Input id="op-slug" value={form.data.slug} onChange={(e) => form.setData('slug', slugify(e.target.value))} />
                        <p className="text-muted-foreground text-xs">{form.data.slug || 'name'}.rafflelabs.co.uk</p>
                        <InputError message={form.errors.slug} />
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid content-start gap-1.5">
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
                            <div className="grid content-start gap-1.5">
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
                            <div className="grid content-start gap-1.5">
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
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="op-owner">Owner’s name</Label>
                            <Input id="op-owner" value={form.data.owner_name} onChange={(e) => form.setData('owner_name', e.target.value)} />
                            <InputError message={form.errors.owner_name} />
                        </div>
                        <div className="grid content-start gap-1.5">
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

type Row = {
    id: number;
    name: string;
    slug: string;
    status: Operator['status'];
    billing_model: 'monthly' | 'done_for_you' | null;
    plan: string | null;
    package: string | null;
    users_count: number;
    colour: string;
    logo: string | null;
    host: string;
    sales_pence: number;
    created_at: string | null;
};

const TABS: { value: string | null; label: string }[] = [
    { value: null, label: 'All' },
    { value: 'live', label: 'Live' },
    { value: 'onboarding', label: 'Onboarding' },
    { value: 'paused', label: 'Paused' },
    { value: 'suspended', label: 'Suspended' },
];

const ago = (iso: string | null) => {
    if (!iso) return '—';
    const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000);
    if (days < 1) return 'Today';
    if (days < 2) return 'Yesterday';
    if (days < 31) return `${days} days ago`;
    return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Europe/London' });
};

export default function OperatorsIndex({
    operators,
    counts,
    filters,
    plans,
    packages,
}: {
    operators: Paginated<Row>;
    counts: Record<string, number>;
    filters: { q: string; status: string | null };
    plans: Option[];
    packages: Option[];
}) {
    const [q, setQ] = useState(filters.q ?? '');
    const go = (params: { q?: string; status?: string | null }) =>
        router.get(
            route('admin.operators.index'),
            Object.fromEntries(Object.entries({ q: filters.q, status: filters.status, ...params }).filter(([, v]) => v)),
            { preserveState: true, replace: true },
        );
    const search = (e: FormEvent) => {
        e.preventDefault();
        go({ q });
    };
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Operators" />
            <Page>
                <PageHeader
                    title="Operators"
                    sub={`${counts.all ?? 0} ${counts.all === 1 ? 'site' : 'sites'} on the platform · ${counts.live ?? 0} live`}
                    actions={<NewOperator plans={plans} packages={packages} />}
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="seg max-w-full overflow-x-auto" role="tablist" aria-label="Filter by status">
                        {TABS.map((t) => (
                            <button
                                key={t.label}
                                type="button"
                                role="tab"
                                aria-selected={filters.status === t.value}
                                className={cn(filters.status === t.value && 'on')}
                                onClick={() => go({ status: t.value })}
                            >
                                {t.label}
                                <span className="text-subtle ml-1 tabular-nums">{counts[t.value ?? 'all'] ?? 0}</span>
                            </button>
                        ))}
                    </div>
                    <form onSubmit={search} className="relative">
                        <Search className="text-subtle pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            aria-label="Search operators"
                            placeholder="Search name or address"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            className="w-72 max-w-full pl-9"
                        />
                    </form>
                </div>
                <div className="panel overflow-x-auto">
                    <table className="tbl w-full">
                        <thead>
                            <tr>
                                <th>Operator</th>
                                <th>Status</th>
                                <th>Plan</th>
                                <th className="text-right">Sales (30 days)</th>
                                <th className="text-right">Team</th>
                                <th>Joined</th>
                                <th className="w-10">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {operators.data.length === 0 && (
                                <tr>
                                    <td colSpan={7}>
                                        <EmptyState
                                            icon={<Building2 className="size-5" />}
                                            title="No operators found"
                                            body={filters.q ? `Nothing matches “${filters.q}”.` : 'No sites have this status.'}
                                        />
                                    </td>
                                </tr>
                            )}
                            {operators.data.map((o) => (
                                <tr key={o.id} className="group cursor-pointer" onClick={() => router.visit(route('admin.operators.show', o.slug))}>
                                    <td>
                                        <div className="flex items-center gap-3">
                                            <span
                                                className="border-foreground/10 grid size-9 flex-none place-items-center overflow-hidden rounded-xl border text-[13px] font-bold text-white"
                                                style={{ background: o.logo ? '#0b0c0e' : o.colour }}
                                            >
                                                {o.logo ? <img src={o.logo} alt="" className="max-h-7 max-w-7 object-contain" /> : o.name.charAt(0)}
                                            </span>
                                            <div className="min-w-0">
                                                <Link href={route('admin.operators.show', o.slug)} className="font-semibold group-hover:underline">
                                                    {o.name}
                                                </Link>
                                                <div className="text-subtle truncate text-xs">{o.host}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <StatusBadge status={o.status} />
                                    </td>
                                    <td>
                                        {(o.plan ?? o.package) ? (
                                            <span className="pill pill-grey">{o.plan ?? o.package}</span>
                                        ) : (
                                            <span className="text-subtle">{o.billing_model === 'done_for_you' ? 'Done for you' : 'No plan'}</span>
                                        )}
                                    </td>
                                    <td className={cn('text-right tabular-nums', o.sales_pence === 0 && 'text-subtle')}>
                                        {formatPence(o.sales_pence)}
                                    </td>
                                    <td className="text-right tabular-nums">{o.users_count}</td>
                                    <td className="text-muted-foreground whitespace-nowrap">{ago(o.created_at)}</td>
                                    <td>
                                        <ChevronRight className="text-subtle size-4 transition-transform group-hover:translate-x-0.5" />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {operators.links.length > 3 && (
                    <nav className="seg w-fit max-w-full overflow-x-auto" aria-label="Pages">
                        {operators.links.map((l, i) => (
                            <Link
                                key={i}
                                href={l.url ?? '#'}
                                preserveScroll
                                className={cn(l.active && 'on', !l.url && 'pointer-events-none opacity-50')}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ))}
                    </nav>
                )}
            </Page>
        </AppLayout>
    );
}
