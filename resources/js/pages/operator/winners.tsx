import { Flash } from '@/components/flash';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData, type WinnerRow } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
}

const statuses = [
    ['', 'All'],
    ['unclaimed', 'To sort'],
    ['claimed', 'Claimed'],
    ['paid', 'Paid'],
    ['forfeited', 'Forfeited'],
] as const;

function WinnerRowForm({ w, base }: { w: WinnerRow; base: string }) {
    const form = useForm({
        claim_status: w.claim_status === 'forfeited' ? 'unclaimed' : w.claim_status,
        display_name: w.display_name ?? '',
        notes: w.notes ?? '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/winners/${w.id}`, { preserveScroll: true });
    };
    const forfeited = w.claim_status === 'forfeited';
    return (
        <tr className="border-t align-top">
            <td className="p-3">
                <div className="font-medium">{w.prize_name}</div>
                <div className="text-muted-foreground text-xs">
                    {w.competition ? (
                        <Link href={`${base}/competitions/${w.competition.id}`} className="hover:underline">
                            {w.competition.title}
                        </Link>
                    ) : null}{' '}
                    · {w.kind === 'instant' ? 'Instant win' : `Prize ${w.position}`} · {formatPence(w.prize_value_pence, '—')}
                </div>
            </td>
            <td className="p-3 tabular-nums">#{w.ticket_number}</td>
            <td className="text-muted-foreground p-3 text-xs">
                <div>{w.owner_ref}</div>
                <div>{formatDateTime(w.won_at)}</div>
            </td>
            <td className="p-3" colSpan={forfeited ? 2 : 1}>
                {forfeited ? (
                    <span className="text-muted-foreground">Forfeited</span>
                ) : (
                    <form onSubmit={submit} className="flex flex-wrap items-center gap-2">
                        <select
                            aria-label="Claim status"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={form.data.claim_status}
                            onChange={(e) => form.setData('claim_status', e.target.value as 'unclaimed' | 'claimed' | 'paid')}
                        >
                            <option value="unclaimed">To sort</option>
                            <option value="claimed">Claimed</option>
                            <option value="paid">Paid</option>
                        </select>
                        <Input
                            aria-label="Name shown on site"
                            placeholder="Name shown on site"
                            className="w-44"
                            value={form.data.display_name}
                            onChange={(e) => form.setData('display_name', e.target.value)}
                        />
                        <Button size="sm" variant="outline" disabled={form.processing || !form.isDirty}>
                            {form.recentlySuccessful ? 'Saved' : 'Save'}
                        </Button>
                    </form>
                )}
            </td>
        </tr>
    );
}

export default function Winners({ winners, filters }: { winners: Paginated<WinnerRow>; filters: { claim_status: string } }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Winners', href: `${base}/winners` },
            ]}
        >
            <Head title="Winners" />
            <div className="flex flex-col gap-6 p-6">
                <h1 className="text-2xl font-semibold">Winners</h1>
                <Flash />
                <nav className="flex flex-wrap gap-2" aria-label="Filter winners">
                    {statuses.map(([value, label]) => (
                        <Link
                            key={value}
                            href={`${base}/winners${value ? `?claim_status=${value}` : ''}`}
                            className={cn(
                                'rounded-full border px-3 py-1 text-sm',
                                filters.claim_status === value ? 'bg-foreground text-background border-foreground' : 'hover:bg-muted',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <div className="bg-card overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="text-muted-foreground text-left">
                            <tr>
                                <th className="p-3 font-medium">Prize</th>
                                <th className="p-3 font-medium">Ticket</th>
                                <th className="p-3 font-medium">Entrant</th>
                                <th className="p-3 font-medium">Claim</th>
                            </tr>
                        </thead>
                        <tbody>
                            {winners.data.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground p-8 text-center">
                                        No winners yet.
                                    </td>
                                </tr>
                            )}
                            {winners.data.map((w) => (
                                <WinnerRowForm key={w.id} w={w} base={base} />
                            ))}
                        </tbody>
                    </table>
                </div>
                {winners.links.length > 3 && (
                    <nav className="flex flex-wrap gap-1">
                        {winners.links.map((l, i) => (
                            <Link
                                key={i}
                                href={l.url ?? '#'}
                                preserveScroll
                                className={cn(
                                    'rounded-md border px-3 py-1 text-sm',
                                    l.active && 'bg-primary text-primary-foreground',
                                    !l.url && 'pointer-events-none opacity-50',
                                )}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ))}
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}
