import { CompetitionStatusBadge, competitionStatusLabels } from '@/components/competition-status';
import { Flash } from '@/components/flash';
import { SoldProgress } from '@/components/progress-bar';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type CompetitionRow, type CompetitionStatus, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ImageIcon, Plus, Star } from 'lucide-react';

interface Props {
    competitions: CompetitionRow[];
    filters: { status: string; archived: boolean };
}

const filterOrder: CompetitionStatus[] = ['live', 'scheduled', 'draft', 'closed', 'drawn'];

export default function CompetitionsIndex({ competitions, filters }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const tab = (label: string, query: string, active: boolean) => (
        <Link
            key={label}
            href={`${base}/competitions${query}`}
            preserveScroll
            className={cn('rounded-full border px-3 py-1 text-sm', active ? 'bg-foreground text-background border-foreground' : 'hover:bg-muted')}
        >
            {label}
        </Link>
    );
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Competitions', href: `${base}/competitions` },
            ]}
        >
            <Head title="Competitions" />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">Competitions</h1>
                    <Button asChild>
                        <Link href={`${base}/competitions/create`}>
                            <Plus /> New competition
                        </Link>
                    </Button>
                </div>
                <Flash />
                <nav className="flex flex-wrap gap-2" aria-label="Filter competitions">
                    {tab('All', '', filters.status === '' && !filters.archived)}
                    {filterOrder.map((s) => tab(competitionStatusLabels[s], `?status=${s}`, filters.status === s))}
                    {tab('Hidden', '?archived=1', filters.archived)}
                </nav>
                {competitions.length === 0 ? (
                    <div className="bg-card text-muted-foreground rounded-xl border p-10 text-center text-sm">
                        No competitions here yet.{' '}
                        <Link href={`${base}/competitions/create`} className="text-foreground underline">
                            Create one
                        </Link>
                        .
                    </div>
                ) : (
                    <div className="bg-card overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="text-muted-foreground text-left">
                                <tr>
                                    <th className="p-3 font-medium">Competition</th>
                                    <th className="p-3 font-medium">Status</th>
                                    <th className="p-3 font-medium">Ticket</th>
                                    <th className="w-48 p-3 font-medium">Sales</th>
                                    <th className="p-3 font-medium">Closes</th>
                                </tr>
                            </thead>
                            <tbody>
                                {competitions.map((c) => (
                                    <tr key={c.id} className="hover:bg-muted/40 border-t">
                                        <td className="p-3">
                                            <Link href={`${base}/competitions/${c.id}`} className="flex items-center gap-3">
                                                <span className="bg-muted flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md">
                                                    {c.image_url ? (
                                                        <img src={c.image_url} alt="" className="size-full object-cover" />
                                                    ) : (
                                                        <ImageIcon className="text-muted-foreground size-4" />
                                                    )}
                                                </span>
                                                <span className="min-w-0">
                                                    <span className="flex items-center gap-1 font-medium">
                                                        {c.is_featured && (
                                                            <Star className="size-3.5 fill-amber-400 text-amber-400" aria-label="Featured" />
                                                        )}
                                                        <span className="truncate">{c.title || 'Untitled draft'}</span>
                                                    </span>
                                                    <span className="text-muted-foreground text-xs">{c.ref ?? c.category ?? 'Not published'}</span>
                                                </span>
                                            </Link>
                                        </td>
                                        <td className="p-3">
                                            <CompetitionStatusBadge status={c.status} />
                                        </td>
                                        <td className="p-3 tabular-nums">
                                            {c.status === 'draft' && !c.ticket_price_pence ? '—' : formatPence(c.ticket_price_pence, '—')}
                                        </td>
                                        <td className="p-3">
                                            {c.status === 'draft' ? (
                                                <span className="text-muted-foreground">—</span>
                                            ) : (
                                                <SoldProgress sold={c.sold} max={c.max_tickets} />
                                            )}
                                        </td>
                                        <td className="p-3 whitespace-nowrap">{formatDateTime(c.closes_at)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
