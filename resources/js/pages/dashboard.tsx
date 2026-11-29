import { StatusBadge } from '@/components/status-badge';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

export default function Dashboard({ operators = [] }: { operators?: (Operator & { pivot?: { role: string } })[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-6">
                <h1 className="text-2xl font-semibold">Your sites</h1>
                {operators.length === 0 ? (
                    <div className="bg-card text-muted-foreground rounded-xl border p-8 text-center text-sm">
                        You don’t have a competition site yet. We’ll let you know as soon as it’s ready.
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {operators.map((o) => (
                            <Link
                                key={o.id}
                                href={`/sites/${o.slug}`}
                                className="bg-card hover:border-foreground/20 grid gap-2 rounded-xl border p-5 transition-colors"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="font-semibold">{o.name}</span>
                                    <StatusBadge status={o.status} />
                                </div>
                                <div className="text-muted-foreground text-sm capitalize">{o.pivot?.role ?? 'member'}</div>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
