import { Pagination, type Paginated } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';

type Enquiry = {
    id: number;
    type: string;
    type_label: string;
    name: string;
    email: string;
    phone: string | null;
    company: string | null;
    website: string | null;
    volume: string | null;
    message: string | null;
    page: string | null;
    received: string | null;
    handled: boolean;
};

type Filters = { type: string | null; show: 'open' | 'all' };

export default function AdminEnquiries({
    enquiries,
    types,
    filters,
    open,
}: {
    enquiries: Paginated<Enquiry>;
    types: Record<string, string>;
    filters: Filters;
    open: number;
}) {
    const filter = (next: Partial<Filters>) => {
        const merged = { ...filters, ...next };
        router.get('/admin/enquiries', { type: merged.type ?? undefined, show: merged.show === 'all' ? 'all' : undefined }, { preserveState: true });
    };
    const mark = (e: Enquiry) => router.put(`/admin/enquiries/${e.id}`, { handled: !e.handled }, { preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'RaffleLabs', href: '/admin' },
                { title: 'Enquiries', href: '/admin/enquiries' },
            ]}
        >
            <Head title="Enquiries" />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">Enquiries</h1>
                        <p className="text-muted-foreground text-sm">
                            Forms sent from rafflelabs.co.uk. {open === 1 ? '1 needs a reply.' : `${open} need a reply.`}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <select
                            aria-label="Form"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={filters.type ?? ''}
                            onChange={(e) => filter({ type: e.target.value || null })}
                        >
                            <option value="">All forms</option>
                            {Object.entries(types).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Show"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={filters.show}
                            onChange={(e) => filter({ show: e.target.value as Filters['show'] })}
                        >
                            <option value="open">Needs a reply</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                </div>

                {enquiries.data.length === 0 ? (
                    <div className="bg-card text-muted-foreground rounded-xl border p-8 text-center text-sm">No enquiries here.</div>
                ) : (
                    <div className="flex flex-col gap-3">
                        {enquiries.data.map((e) => (
                            <article key={e.id} className="bg-card rounded-xl border p-4">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="flex flex-col gap-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">{e.name}</span>
                                            <Badge variant="secondary">{e.type_label}</Badge>
                                            {e.handled && <Badge variant="outline">Replied</Badge>}
                                        </div>
                                        <div className="text-muted-foreground text-sm">
                                            <a className="underline" href={`mailto:${e.email}`}>
                                                {e.email}
                                            </a>
                                            {e.phone && <> · {e.phone}</>}
                                            {e.company && <> · {e.company}</>}
                                            {e.website && <> · {e.website}</>}
                                        </div>
                                        {e.volume && <div className="text-sm">Monthly volume: {e.volume}</div>}
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="text-muted-foreground text-xs">{e.received}</span>
                                        <Button size="sm" variant={e.handled ? 'outline' : 'default'} onClick={() => mark(e)}>
                                            {e.handled ? 'Reopen' : 'Mark replied'}
                                        </Button>
                                    </div>
                                </div>
                                {e.message && <p className="mt-3 text-sm whitespace-pre-line">{e.message}</p>}
                                {e.page && <p className="text-muted-foreground mt-2 text-xs">Sent from {e.page}</p>}
                            </article>
                        ))}
                    </div>
                )}
                <Pagination links={enquiries.links} />
            </div>
        </AppLayout>
    );
}
