import { Thumb } from '@/components/dash/thumb';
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

function WinnerRowForm({ w, base, canEdit }: { w: WinnerRow; base: string; canEdit: boolean }) {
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
        <tr className="align-top">
            <td>
                <div className="flex items-center gap-3">
                    <Thumb url={null} title={w.prize_name} className="size-9" />
                    <div className="min-w-0">
                        <div className="font-medium">{w.prize_name}</div>
                        <div className="text-muted-foreground text-xs">
                            {w.competition ? (
                                <Link href={`${base}/competitions/${w.competition.id}`} className="hover:underline">
                                    {w.competition.title}
                                </Link>
                            ) : null}{' '}
                            · {w.kind === 'instant' ? 'Instant win' : `Prize ${w.position}`} · {formatPence(w.prize_value_pence, '—')}
                        </div>
                    </div>
                </div>
            </td>
            <td className="font-mono tabular-nums">#{w.ticket_number}</td>
            <td className="text-muted-foreground text-xs">
                {w.customer ? (
                    <Link href={`${base}/customers/${w.customer.id}`} className="text-foreground block font-medium hover:underline">
                        {w.customer.name || w.customer.email}
                    </Link>
                ) : (
                    <div>
                        {w.postal ? (
                            <span className="text-foreground block font-medium">
                                {w.postal.name} <span className="text-muted-foreground font-normal">· postal entry, {w.postal.postcode}</span>
                            </span>
                        ) : (
                            'Postal or guest entry'
                        )}
                    </div>
                )}
                {w.customer && <div className="truncate">{w.customer.email}</div>}
                <div>{formatDateTime(w.won_at)}</div>
            </td>
            <td className="" colSpan={forfeited ? 2 : 1}>
                {forfeited ? (
                    <span className="text-muted-foreground">Forfeited</span>
                ) : !canEdit ? (
                    <span className="text-muted-foreground">{statuses.find(([k]) => k === w.claim_status)?.[1] ?? w.claim_status}</span>
                ) : (
                    <form onSubmit={submit} className="flex flex-wrap items-center gap-2">
                        <select
                            aria-label="Claim status"
                            className="field h-9 w-auto pr-8 text-[13px]"
                            value={form.data.claim_status}
                            onChange={(e) => form.setData('claim_status', e.target.value as 'unclaimed' | 'claimed' | 'paid')}
                        >
                            <option value="unclaimed">To sort</option>
                            <option value="claimed">Claimed</option>
                            <option value="paid">Paid</option>
                        </select>
                        <Input
                            aria-label="Name shown on site"
                            placeholder={w.public_name ? `Shown as “${w.public_name}”` : 'Name shown on site'}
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
            <div className="mx-auto flex w-full flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <h1 className="font-display text-[26px] leading-8 font-bold">Winners</h1>
                <Flash />
                <nav className="seg w-fit max-w-full overflow-x-auto" aria-label="Filter winners">
                    {statuses.map(([value, label]) => (
                        <Link
                            key={value}
                            href={`${base}/winners${value ? `?claim_status=${value}` : ''}`}
                            className={cn('whitespace-nowrap', filters.claim_status === value && 'on')}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                <div className="panel overflow-x-auto">
                    <table className="tbl w-full">
                        <thead>
                            <tr>
                                <th>Prize</th>
                                <th>Ticket</th>
                                <th>Entrant</th>
                                <th>Claim</th>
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
                                <WinnerRowForm key={w.id} w={w} base={base} canEdit={site.canPublish} />
                            ))}
                        </tbody>
                    </table>
                </div>
                {winners.links.length > 3 && (
                    <nav className="seg w-fit max-w-full overflow-x-auto" aria-label="Pages">
                        {winners.links.map((l, i) => (
                            <Link
                                key={i}
                                href={l.url ?? '#'}
                                preserveScroll
                                className={cn('whitespace-nowrap', l.active && 'on', !l.url && 'pointer-events-none opacity-40')}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ))}
                    </nav>
                )}
            </div>
        </AppLayout>
    );
}
