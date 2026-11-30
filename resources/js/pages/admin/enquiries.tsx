import { EmptyState } from '@/components/dash/page';
import { Pagination, type Paginated } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, router } from '@inertiajs/react';
import { Inbox, Mail } from 'lucide-react';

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
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-[26px] leading-8 font-bold">Enquiries</h1>
                        <p className="text-muted-foreground text-sm">
                            Forms sent from rafflelabs.co.uk. {open === 1 ? '1 needs a reply.' : `${open} need a reply.`}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <div className="seg" role="tablist" aria-label="Show">
                            {(
                                [
                                    ['open', `Needs a reply${open ? ` · ${open}` : ''}`],
                                    ['all', 'All'],
                                ] as const
                            ).map(([v, l]) => (
                                <button
                                    key={v}
                                    type="button"
                                    role="tab"
                                    aria-selected={filters.show === v}
                                    className={cn(filters.show === v && 'on')}
                                    onClick={() => filter({ show: v })}
                                >
                                    {l}
                                </button>
                            ))}
                        </div>
                        <select
                            aria-label="Form"
                            className="field h-9 w-auto pr-8 text-[13px]"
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
                    </div>
                </div>

                {enquiries.data.length === 0 ? (
                    <div className="panel">
                        <EmptyState
                            icon={<Inbox className="size-5" />}
                            title={filters.show === 'open' ? 'All caught up' : 'No enquiries yet'}
                            body={
                                filters.show === 'open'
                                    ? 'Every enquiry has a reply. New ones from rafflelabs.co.uk land here.'
                                    : 'Forms sent from rafflelabs.co.uk land here.'
                            }
                        />
                    </div>
                ) : (
                    <div className="flex flex-col gap-3">
                        {enquiries.data.map((e) => (
                            <article key={e.id} className={cn('panel p-4 md:p-5', e.handled && 'opacity-70')}>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="flex min-w-0 gap-3">
                                        <span className="bg-primary/10 text-accent-ink grid size-9 flex-none place-items-center rounded-full text-[13px] font-bold">
                                            {e.name.charAt(0).toUpperCase()}
                                        </span>
                                        <div className="flex min-w-0 flex-col gap-1">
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
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="text-muted-foreground text-xs">{e.received}</span>
                                        <a className="btn btn-sm" href={`mailto:${e.email}?subject=${encodeURIComponent('Your RaffleLabs enquiry')}`}>
                                            <Mail className="size-3.5" /> Reply
                                        </a>
                                        <Button size="sm" variant={e.handled ? 'outline' : 'default'} onClick={() => mark(e)}>
                                            {e.handled ? 'Reopen' : 'Mark replied'}
                                        </Button>
                                    </div>
                                </div>
                                {e.message && (
                                    <p className="border-border bg-foreground/[.02] mt-3 rounded-lg border p-3 text-sm whitespace-pre-line">
                                        {e.message}
                                    </p>
                                )}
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
