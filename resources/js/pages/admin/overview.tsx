import { StatusBadge } from '@/components/status-badge';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'RaffleLabs', href: '/admin' }];

interface Props {
    counts: { operators: number; live: number; onboarding: number; monthly: number; done_for_you: number };
    recent: Operator[];
}

export default function Overview({ counts, recent }: Props) {
    const tiles = [
        ['Operators', counts.operators],
        ['Live', counts.live],
        ['Onboarding', counts.onboarding],
        ['Pay monthly', counts.monthly],
        ['Done for you', counts.done_for_you],
    ] as const;
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="RaffleLabs overview" />
            <div className="flex flex-col gap-6 p-6">
                <h1 className="text-2xl font-semibold">Overview</h1>
                <div className="grid grid-cols-2 gap-4 md:grid-cols-5">
                    {tiles.map(([label, n]) => (
                        <div key={label} className="bg-card rounded-xl border p-4">
                            <div className="text-muted-foreground text-sm">{label}</div>
                            <div className="mt-1 text-3xl font-semibold tabular-nums">{n}</div>
                        </div>
                    ))}
                </div>
                <section className="bg-card rounded-xl border">
                    <div className="flex items-center justify-between border-b p-4">
                        <h2 className="font-semibold">Newest operators</h2>
                        <Link href={route('admin.operators.index')} className="text-sm underline-offset-4 hover:underline">
                            All operators
                        </Link>
                    </div>
                    <ul>
                        {recent.length === 0 && <li className="text-muted-foreground p-4 text-sm">No operators yet.</li>}
                        {recent.map((o) => (
                            <li key={o.id} className="flex items-center justify-between border-t p-4 first:border-t-0">
                                <Link href={route('admin.operators.show', o.slug)} className="font-medium hover:underline">
                                    {o.name}
                                </Link>
                                <StatusBadge status={o.status} />
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
