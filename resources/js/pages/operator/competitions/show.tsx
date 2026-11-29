import { CompetitionStatusBadge } from '@/components/competition-status';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { SoldProgress } from '@/components/progress-bar';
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
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type CompetitionDetail, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, Pencil, Radio, ShieldCheck } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

interface LiveStatus {
    status: string;
    seconds_to_round: number | null;
    drawn: boolean;
    winners: { position: number; ticket: number; owner_ref: string; prize: string }[];
}

function ReasonDialog({
    trigger,
    title,
    description,
    action,
    withDate,
}: {
    trigger: string;
    title: string;
    description: string;
    action: string;
    withDate?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '', closes_at: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(action, { preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">{trigger}</Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    {withDate && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="new-closes-at">New closing time (UK)</Label>
                            <Input
                                id="new-closes-at"
                                type="datetime-local"
                                value={form.data.closes_at}
                                onChange={(e) => form.setData('closes_at', e.target.value)}
                            />
                            <InputError message={form.errors.closes_at} />
                        </div>
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor="reason">Public reason</Label>
                        <textarea
                            id="reason"
                            rows={3}
                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                        />
                        <InputError message={form.errors.reason} />
                    </div>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="ghost">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button disabled={form.processing}>{trigger}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function LiveDrawPanel({ statusUrl, startUrl, closed }: { statusUrl: string; startUrl: string; closed: boolean }) {
    const [live, setLive] = useState<LiveStatus | null>(null);
    const [starting, setStarting] = useState(false);
    useEffect(() => {
        if (!closed) return;
        let stop = false;
        const poll = async () => {
            const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
            if (!res.ok || stop) return;
            const s: LiveStatus = await res.json();
            setLive(s);
            if (s.drawn) {
                router.reload({ only: ['competition'] });
                return;
            }
            setTimeout(poll, 3000);
        };
        poll();
        return () => {
            stop = true;
        };
    }, [closed, statusUrl]);

    if (!closed) {
        return (
            <section className="bg-card grid gap-3 rounded-xl border p-5">
                <h2 className="flex items-center gap-2 font-semibold">
                    <Radio className="size-4 text-red-500" /> Live draw
                </h2>
                <p className="text-muted-foreground text-sm">
                    When you’re live on stream, press start. Entries close straight away and the winner comes from the next public drand round, about
                    a minute later.
                </p>
                <Button
                    className="justify-self-start"
                    disabled={starting}
                    onClick={() => {
                        if (!confirm('Close entries now and start the live draw?')) return;
                        setStarting(true);
                        router.post(startUrl, {}, { preserveScroll: true, onFinish: () => setStarting(false) });
                    }}
                >
                    Start live draw
                </Button>
            </section>
        );
    }
    return (
        <section className="bg-card grid gap-2 rounded-xl border p-5" aria-live="polite">
            <h2 className="flex items-center gap-2 font-semibold">
                <Radio className="size-4 animate-pulse text-red-500" /> Live draw
            </h2>
            {live?.drawn ? (
                <p className="text-sm">Drawn. Winning ticket: {live.winners.map((w) => `#${w.ticket}`).join(', ')}</p>
            ) : (
                <p className="text-sm tabular-nums">
                    {live?.seconds_to_round != null ? `Drawing in ${live.seconds_to_round}s…` : 'Waiting for the drand round…'}
                </p>
            )}
        </section>
    );
}

export default function CompetitionShow({ competition: c }: { competition: CompetitionDetail }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const url = `${base}/competitions/${c.id}`;
    const published = c.status !== 'draft';
    const onSale = ['live', 'sold_out', 'scheduled'].includes(c.status);
    const endPrizes = c.prizes.filter((p) => p.kind === 'end');
    const instantPrizes = c.prizes.filter((p) => p.kind === 'instant');

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Competitions', href: `${base}/competitions` },
                { title: c.title || 'Draft', href: url },
            ]}
        >
            <Head title={c.title || 'Draft'} />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-start gap-4">
                        {c.image_url && <img src={c.image_url} alt="" className="size-20 rounded-lg object-cover" />}
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-semibold">{c.title || 'Untitled draft'}</h1>
                                <CompetitionStatusBadge status={c.status} />
                            </div>
                            {c.subtitle && <p className="text-muted-foreground">{c.subtitle}</p>}
                            {c.ref && <p className="text-muted-foreground mt-1 font-mono text-xs">{c.ref}</p>}
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={`${url}/edit`}>
                                <Pencil /> Edit
                            </Link>
                        </Button>
                        {c.site_url && (
                            <Button variant="outline" asChild>
                                <a href={c.site_url} target="_blank" rel="noreferrer">
                                    <ExternalLink /> View
                                </a>
                            </Button>
                        )}
                        {!published && site.canPublish && (
                            <Button
                                onClick={() => {
                                    if (confirm('Publish now? The price, tickets, closing time and prizes are then locked in the draw record.')) {
                                        router.post(`${url}/publish`, {}, { preserveScroll: true });
                                    }
                                }}
                            >
                                Publish
                            </Button>
                        )}
                    </div>
                </div>
                <Flash />

                <div className="grid gap-4 md:grid-cols-4">
                    <div className="bg-card rounded-xl border p-4">
                        <div className="text-muted-foreground text-sm">Ticket price</div>
                        <div className="mt-1 text-2xl font-semibold">{formatPence(c.ticket_price_pence, '—')}</div>
                    </div>
                    <div className="bg-card rounded-xl border p-4 md:col-span-2">
                        <div className="text-muted-foreground mb-2 text-sm">Sales</div>
                        <SoldProgress sold={c.sold} max={c.max_tickets} />
                    </div>
                    <div className="bg-card rounded-xl border p-4">
                        <div className="text-muted-foreground text-sm">{c.status === 'drawn' ? 'Drawn' : 'Closes'}</div>
                        <div className="mt-1 font-semibold">{formatDateTime(c.status === 'drawn' ? c.drawn_at : c.closes_at)}</div>
                    </div>
                </div>

                {published && site.canPublish && c.draw_mode === 'live' && ['live', 'sold_out', 'closed'].includes(c.status) && (
                    <LiveDrawPanel statusUrl={`${url}/live-status`} startUrl={`${url}/live-draw`} closed={c.status === 'closed'} />
                )}

                <div className="grid gap-6 lg:grid-cols-[2fr_1fr]">
                    <div className="grid content-start gap-6">
                        <section className="bg-card rounded-xl border p-5">
                            <h2 className="mb-3 font-semibold">Prizes</h2>
                            {c.prizes.length === 0 && <p className="text-muted-foreground text-sm">No prizes yet.</p>}
                            {[
                                ['Drawn', endPrizes],
                                ['Instant wins', instantPrizes],
                            ].map(([label, list]) =>
                                (list as typeof c.prizes).length === 0 ? null : (
                                    <div key={label as string} className="mb-3 last:mb-0">
                                        <h3 className="text-muted-foreground mb-1 text-xs font-medium tracking-wide uppercase">{label as string}</h3>
                                        <ul className="grid gap-1 text-sm">
                                            {(list as typeof c.prizes).map((p) => (
                                                <li key={p.id} className="flex justify-between gap-4">
                                                    <span>
                                                        {p.quantity > 1 && (
                                                            <span className="text-muted-foreground tabular-nums">{p.quantity} × </span>
                                                        )}
                                                        {p.name}
                                                    </span>
                                                    <span className="tabular-nums">{formatPence(p.value_pence, '—')}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ),
                            )}
                        </section>

                        <section className="bg-card rounded-xl border">
                            <div className="flex items-center justify-between border-b p-4">
                                <h2 className="font-semibold">Winners</h2>
                                <Link href={`${base}/winners`} className="text-sm underline-offset-4 hover:underline">
                                    All winners
                                </Link>
                            </div>
                            {c.winners.length === 0 ? (
                                <p className="text-muted-foreground p-4 text-sm">No winners yet.</p>
                            ) : (
                                <ul>
                                    {c.winners.map((w) => (
                                        <li key={w.id} className="flex items-center justify-between gap-4 border-t p-4 text-sm first:border-t-0">
                                            <span>
                                                <span className="font-medium">Ticket #{w.ticket_number}</span> · {w.prize_name}
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {w.kind === 'instant' ? 'instant win' : `prize ${w.position}`}
                                                </span>
                                            </span>
                                            <span className="text-muted-foreground capitalize">{w.claim_status}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>

                    <aside className="grid content-start gap-6">
                        {published && (
                            <section className="bg-card grid gap-2 rounded-xl border p-5 text-sm">
                                <h2 className="flex items-center gap-2 font-semibold">
                                    <ShieldCheck className="size-4" /> Verified draw
                                </h2>
                                <p className="text-muted-foreground">Fixed when you published. Anyone can check the draw on the verification page.</p>
                                <dl className="grid gap-1">
                                    <dt className="text-muted-foreground text-xs">Seed commitment</dt>
                                    <dd className="font-mono text-xs break-all">{c.commitment}</dd>
                                    {c.beacon_round && (
                                        <>
                                            <dt className="text-muted-foreground mt-1 text-xs">drand round</dt>
                                            <dd className="font-mono text-xs">{c.beacon_round}</dd>
                                        </>
                                    )}
                                </dl>
                                {c.verify_url && (
                                    <a href={c.verify_url} target="_blank" rel="noreferrer" className="underline-offset-4 hover:underline">
                                        Verification page
                                    </a>
                                )}
                            </section>
                        )}
                        <section className="bg-card grid gap-2 rounded-xl border p-5 text-sm">
                            <h2 className="font-semibold">Details</h2>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Ticket numbers</span>
                                <span className="capitalize">{c.ticket_allocation}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Limit per person</span>
                                <span>{c.max_per_person ?? 'None'}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Draw</span>
                                <span>{c.draw_mode === 'live' ? 'Live on stream' : 'Automatic'}</span>
                            </div>
                            {c.cash_alternative_pence !== null && (
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Cash alternative</span>
                                    <span>{formatPence(c.cash_alternative_pence)}</span>
                                </div>
                            )}
                            {c.opens_at && (
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">On sale from</span>
                                    <span>{formatDateTime(c.opens_at)}</span>
                                </div>
                            )}
                        </section>
                        <section className="flex flex-wrap gap-2">
                            {onSale && site.canPublish && (
                                <>
                                    <ReasonDialog
                                        trigger="Close early"
                                        title="Close entries now"
                                        description="The draw then runs on the next drand round. Your reason is shown on the public verification page."
                                        action={`${url}/close`}
                                    />
                                    <ReasonDialog
                                        trigger="Extend"
                                        title="Move the closing time later"
                                        description="Closing times can only move later. Your reason is shown on the public verification page."
                                        action={`${url}/extend`}
                                        withDate
                                    />
                                </>
                            )}
                            <Button variant="ghost" onClick={() => router.post(`${url}/archive`, {}, { preserveScroll: true })}>
                                {c.archived ? 'Show on site' : 'Hide from site'}
                            </Button>
                            {!published && (
                                <Button
                                    variant="ghost"
                                    className="text-destructive"
                                    onClick={() => {
                                        if (confirm('Delete this draft?')) router.delete(url);
                                    }}
                                >
                                    Delete draft
                                </Button>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
