import { StatusBadge } from '@/components/status-badge';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

export default function Dashboard({ operators = [] }: { operators?: (Operator & { pivot?: { role: string } })[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-6">
                <h1 className="text-2xl font-semibold">Your sites</h1>
                {operators.length === 0 ? (
                    <div className="bg-card text-muted-foreground rounded-xl border p-8 text-center text-sm">
                        You don’t have a competition site yet. Site setup arrives in the next build stage.
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {operators.map((o) => (
                            <div key={o.id} className="bg-card grid gap-2 rounded-xl border p-5">
                                <div className="flex items-center justify-between">
                                    <span className="font-semibold">{o.name}</span>
                                    <StatusBadge status={o.status} />
                                </div>
                                <div className="text-muted-foreground text-sm capitalize">{o.pivot?.role ?? 'member'}</div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
