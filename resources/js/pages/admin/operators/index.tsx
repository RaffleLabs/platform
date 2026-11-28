import { StatusBadge } from '@/components/status-badge';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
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

export default function OperatorsIndex({ operators, filters }: { operators: Paginated<Operator>; filters: { q: string } }) {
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
                    <form onSubmit={search}>
                        <Input
                            aria-label="Search operators"
                            placeholder="Search name or slug"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            className="w-64"
                        />
                    </form>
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
                                        <Link href={route('admin.operators.show', o.id)} className="font-medium hover:underline">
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
