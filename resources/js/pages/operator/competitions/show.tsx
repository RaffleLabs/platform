import { CompetitionStatusBadge } from '@/components/competition-status';
import { CountUp } from '@/components/dash/charts';
import { Field } from '@/components/dash/fields';
import { Page, Panel } from '@/components/dash/page';
import { Thumb } from '@/components/dash/thumb';
import { Flash } from '@/components/flash';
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
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type CompetitionDetail, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Check, Copy, CopyPlus, Download, ExternalLink, Eye, EyeOff, Pencil, Play, Radio, ShieldCheck, Trash2, Trophy, Zap } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

interface LiveStatus {
    status: string;
    seconds_to_round: number | null;
    drawn: boolean;
    winners: { position: number; ticket: number; owner_ref: string; prize: string }[];
}

interface PostalSummary {
    count: number;
    recent: { id: number; name: string; postcode: string; ticket_number: number | null; received_on: string; has_account: boolean }[];
}

interface Props {
    resultPost: { caption: string; image: string } | null;
    competition: CompetitionDetail;
    stats: { turnover_pence: number; orders: number; entrants: number };
    liveScreenUrl: string | null;
    postal: PostalSummary;
}

/**
 * Free postal entries (prize draw code 2.4): type in each envelope that arrived in time and it goes into the
 * same draw as paid tickets, through Verity. Someone with an account (matched by email) is entered under it.
 */
function PostalPanel({ url, postal, open }: { url: string; postal: PostalSummary; open: boolean }) {
    const form = useForm({
        first_name: '',
        last_name: '',
        email: '',
        postcode: '',
        received_on: new Date().toISOString().slice(0, 10),
        checked: false as boolean,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${url}/postal-entries`, {
            preserveScroll: true,
            onSuccess: () => form.reset('first_name', 'last_name', 'email', 'postcode', 'checked'),
        });
    };
    return (
        <Panel title="Free postal entries" sub={`${postal.count.toLocaleString('en-GB')} entered`}>
            {open ? (
                <form onSubmit={submit} className="grid gap-3">
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="First name" htmlFor="pe-first" error={form.errors.first_name}>
                            <input
                                id="pe-first"
                                className="field"
                                value={form.data.first_name}
                                onChange={(e) => form.setData('first_name', e.target.value)}
                            />
                        </Field>
                        <Field label="Last name" htmlFor="pe-last" error={form.errors.last_name}>
                            <input
                                id="pe-last"
                                className="field"
                                value={form.data.last_name}
                                onChange={(e) => form.setData('last_name', e.target.value)}
                            />
                        </Field>
                    </div>
                    <Field
                        label="Email (optional)"
                        htmlFor="pe-email"
                        hint="If they have an account, the entry goes on it."
                        error={form.errors.email}
                    >
                        <input
                            id="pe-email"
                            type="email"
                            className="field"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                        />
                    </Field>
                    <div className="grid grid-cols-2 gap-3">
                        <Field label="Postcode" htmlFor="pe-postcode" error={form.errors.postcode}>
                            <input
                                id="pe-postcode"
                                className="field"
                                value={form.data.postcode}
                                onChange={(e) => form.setData('postcode', e.target.value)}
                            />
                        </Field>
                        <Field label="Received" htmlFor="pe-received" error={form.errors.received_on}>
                            <input
                                id="pe-received"
                                type="date"
                                className="field"
                                value={form.data.received_on}
                                onChange={(e) => form.setData('received_on', e.target.value)}
                            />
                        </Field>
                    </div>
                    <label className="flex items-start gap-2 text-[13px]">
                        <input
                            type="checkbox"
                            className="mt-0.5"
                            checked={form.data.checked}
                            onChange={(e) => form.setData('checked', e.target.checked)}
                        />
                        <span>It’s complete, legible and arrived before the competition closed.</span>
                    </label>
                    {(form.errors.checked || (form.errors as Record<string, string>).competition) && (
                        <p className="text-destructive text-[13px]">{form.errors.checked ?? (form.errors as Record<string, string>).competition}</p>
                    )}
                    <button className="btn self-start" disabled={form.processing}>
                        Add to the draw
                    </button>
                </form>
            ) : (
                <p className="text-muted-foreground text-[13px]">Entries have closed, so no more postal entries can be added.</p>
            )}
            {postal.recent.length > 0 && (
                <ul className="mt-4 grid gap-2 border-t pt-3 text-[13px]">
                    {postal.recent.map((p) => (
                        <li key={p.id} className="flex justify-between gap-3">
                            <span>
                                {p.name}{' '}
                                <span className="text-muted-foreground">
                                    · {p.postcode}
                                    {p.has_account ? ' · has an account' : ''}
                                </span>
                            </span>
                            <span className="text-muted-foreground font-mono">#{p.ticket_number}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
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
                <button type="button" className="btn">
                    {trigger}
                </button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle className="font-display text-lg">{title}</DialogTitle>
                        <DialogDescription className="text-muted-foreground text-[13px]">{description}</DialogDescription>
                    </DialogHeader>
                    {withDate && (
                        <Field label="New closing time (UK)" htmlFor="new-closes-at" error={form.errors.closes_at}>
                            <input
                                id="new-closes-at"
                                type="datetime-local"
                                className="field [color-scheme:dark]"
                                value={form.data.closes_at}
                                onChange={(e) => form.setData('closes_at', e.target.value)}
                            />
                        </Field>
                    )}
                    <Field
                        label="Public reason"
                        htmlFor="reason"
                        error={form.errors.reason}
                        hint="Shown on the verification page. At least 15 characters."
                    >
                        <textarea
                            id="reason"
                            rows={3}
                            className="field"
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                        />
                    </Field>
                    {(form.errors as Record<string, string>).competition && (
                        <div role="alert" className="rounded-[10px] border border-red-500/30 bg-red-500/10 px-3 py-2 text-[13px] text-red-200">
                            {(form.errors as Record<string, string>).competition}
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <button type="button" className="btn btn-ghost">
                                Cancel
                            </button>
                        </DialogClose>
                        <button className="btn btn-primary" disabled={form.processing}>
                            {trigger}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Cancel before the draw: sales stop at once and everyone is refunded in the background (to their card, or as
 * site credit), then the competition is voided in Verity with the public reason.
 */
function CancelDialog({ action }: { action: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '', method: 'original' as 'original' | 'credit', confirm: false as boolean });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(action, { preserveScroll: true, onSuccess: () => setOpen(false) });
    };
    const errors = form.errors as Record<string, string>;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <button type="button" className="btn btn-ghost text-[#f87171] hover:text-[#fca5a5]">
                    <Ban className="size-[15px]" /> Cancel and refund
                </button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle className="font-display text-lg">Cancel this competition</DialogTitle>
                        <DialogDescription className="text-muted-foreground text-[13px]">
                            Sales stop straight away, every entry is withdrawn and everyone who entered gets their money back and an email. There is
                            no draw. The prize draw code doesn’t allow cancelling because of low ticket sales: use this only when the competition
                            can’t go ahead.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        label="Public reason"
                        htmlFor="cancel-reason"
                        error={errors.reason}
                        hint="Shown on the site, the verification page and the refund emails."
                    >
                        <textarea
                            id="cancel-reason"
                            rows={3}
                            className="field"
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                        />
                    </Field>
                    <fieldset className="grid gap-2 text-[13px]">
                        <legend className="mb-1 font-medium">Refund to</legend>
                        <label className="flex items-start gap-2">
                            <input type="radio" checked={form.data.method === 'original'} onChange={() => form.setData('method', 'original')} />
                            <span>
                                Their card <span className="text-subtle">(anything paid with site credit goes back as site credit)</span>
                            </span>
                        </label>
                        <label className="flex items-start gap-2">
                            <input type="radio" checked={form.data.method === 'credit'} onChange={() => form.setData('method', 'credit')} />
                            <span>Site credit</span>
                        </label>
                    </fieldset>
                    <label className="flex items-start gap-2 text-[13px]">
                        <input type="checkbox" checked={form.data.confirm} onChange={(e) => form.setData('confirm', e.target.checked)} />
                        <span>I understand this can’t be undone.</span>
                    </label>
                    {(errors.confirm || errors.competition) && (
                        <div role="alert" className="rounded-[10px] border border-red-500/30 bg-red-500/10 px-3 py-2 text-[13px] text-red-200">
                            {errors.competition ?? errors.confirm}
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <button type="button" className="btn btn-ghost">
                                Keep it running
                            </button>
                        </DialogClose>
                        <button className="btn btn-primary" disabled={form.processing}>
                            Cancel and refund everyone
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CancellationPanel({ cancellation }: { cancellation: NonNullable<CompetitionDetail['cancellation']> }) {
    const r = cancellation.report;
    useEffect(() => {
        if (r?.state !== 'refunding') {
            return;
        }
        const t = window.setInterval(() => router.reload({ only: ['competition'] }), 4000);

        return () => window.clearInterval(t);
    }, [r?.state]);

    return (
        <Panel title="Cancelled" sub={formatDateTime(cancellation.at)}>
            <div className="grid gap-2 text-[13px]">
                <p>{cancellation.reason}</p>
                {r && (
                    <>
                        <p className="text-muted-foreground">
                            {r.state === 'refunding'
                                ? 'Refunding everyone now…'
                                : r.state === 'done'
                                  ? 'Everyone has been refunded and emailed, and the draw record shows it as cancelled.'
                                  : 'Some refunds need your attention:'}
                        </p>
                        <p>
                            {r.refunded_lines.toLocaleString('en-GB')} {r.refunded_lines === 1 ? 'entry' : 'entries'} refunded:{' '}
                            {formatPence(r.to_card_pence, '£0')} to cards, {formatPence(r.to_credit_pence, '£0')} as site credit.
                        </p>
                        {r.fell_back > 0 && (
                            <p className="text-amber-300">
                                {r.fell_back} card {r.fell_back === 1 ? 'refund was' : 'refunds were'} refused by the payment provider, so{' '}
                                {r.fell_back === 1 ? 'it was' : 'they were'} given as site credit instead.
                            </p>
                        )}
                        {r.problems.length > 0 && (
                            <ul className="list-disc pl-5 text-red-300">
                                {r.problems.map((p) => (
                                    <li key={p}>{p}</li>
                                ))}
                            </ul>
                        )}
                    </>
                )}
            </div>
        </Panel>
    );
}

/** Live draw console (DrawControl): close, wait for the drand round, reveal. */
function DrawConsole({
    c,
    statusUrl,
    startUrl,
    screenUrl,
    entries,
}: {
    c: CompetitionDetail;
    statusUrl: string;
    startUrl: string;
    screenUrl: string | null;
    entries: number;
}) {
    const closed = c.status === 'closed';
    const drawn = c.status === 'drawn';
    const [live, setLive] = useState<LiveStatus | null>(null);
    const [starting, setStarting] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!closed) {
            return;
        }
        let stop = false;
        let timer = 0;
        const poll = async () => {
            try {
                const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                if (res.ok && !stop) {
                    const s: LiveStatus = await res.json();
                    setLive(s);
                    if (s.drawn) {
                        window.setTimeout(() => router.reload({ only: ['competition'] }), 2600);

                        return;
                    }
                }
            } catch {
                // keep polling
            }
            if (!stop) {
                timer = window.setTimeout(poll, 2000);
            }
        };
        poll();

        return () => {
            stop = true;
            window.clearTimeout(timer);
        };
    }, [closed, statusUrl]);

    const winning = live?.drawn ? live.winners[0]?.ticket : drawn ? c.winners.find((w) => w.kind === 'end')?.ticket_number : undefined;
    const step = drawn || live?.drawn ? 3 : closed ? 2 : 0;
    const seconds = live?.seconds_to_round ?? null;

    return (
        <section
            className={cn(
                'panel overflow-hidden',
                (closed || step === 3) && 'border-[rgba(180,240,60,.35)] shadow-[0_0_0_1px_rgba(180,240,60,.12),0_20px_60px_rgba(180,240,60,.06)]',
            )}
            aria-live="polite"
        >
            <div className="panel-head">
                <div className="flex items-center gap-3">
                    <Thumb url={c.image_url} title={c.title} className="h-11 w-16" />
                    <div>
                        <span className={cn('pill', closed ? 'pill-red pill-live' : step === 3 ? 'pill-green' : 'pill-grey')}>
                            {closed ? 'On air' : step === 3 ? 'Drawn' : 'Live draw'}
                        </span>
                        <h2 className="font-display mt-1 text-lg leading-6 font-bold">{c.title}</h2>
                    </div>
                </div>
                <div className="text-right">
                    <div className="text-subtle text-xs">Entries</div>
                    <div className="font-display text-[22px] leading-7 font-bold tabular-nums">{entries.toLocaleString('en-GB')}</div>
                </div>
            </div>
            <div className="grid md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <ol className="border-border flex flex-col gap-4 p-[18px] md:border-r">
                    <Step
                        n={1}
                        state={step >= 2 ? 'done' : 'todo'}
                        title="Entries closed & sealed"
                        sub={step >= 2 ? 'No more entries · fingerprint saved' : 'Closes the moment you press start'}
                    />
                    <Step
                        n={2}
                        state={step === 3 ? 'done' : step === 2 ? 'now' : 'todo'}
                        title="Random number published"
                        sub={
                            step === 3
                                ? `drand round ${c.beacon_round?.toLocaleString('en-GB') ?? ''}`
                                : step === 2
                                  ? seconds !== null
                                      ? `drand round · in ${seconds}s`
                                      : 'Waiting for the drand round'
                                  : 'The next public drand round'
                        }
                    />
                    <Step n={3} state={step === 3 ? 'done' : 'todo'} title="Winner revealed" sub="The reel stops on the drawn ticket" />
                    {step === 2 && (
                        <div>
                            <div className="meter">
                                <span
                                    className="!animate-none transition-[width] duration-1000"
                                    style={{ width: `${seconds === null ? 8 : Math.max(5, Math.min(100, 100 - (seconds / 65) * 100))}%` }}
                                />
                            </div>
                            <p className="text-subtle mt-2 text-xs">
                                {seconds !== null && seconds > 0 ? `Waiting for drand · about ${seconds} seconds` : 'Drawing…'}
                            </p>
                        </div>
                    )}
                </ol>
                <Reel spinning={closed && !live?.drawn} winner={winning} max={Math.max(c.max_tickets, 10)} />
            </div>
            <div className="border-border flex flex-wrap items-center gap-3 border-t p-[18px]">
                {step === 0 &&
                    (confirming ? (
                        <>
                            <button
                                type="button"
                                className="btn btn-primary h-11 px-5 text-[15px]"
                                disabled={starting}
                                onClick={() => {
                                    setStarting(true);
                                    router.post(startUrl, {}, { preserveScroll: true, onFinish: () => setStarting(false) });
                                }}
                            >
                                <Play className="size-4" /> Close entries and draw
                            </button>
                            <button type="button" className="btn h-11" onClick={() => setConfirming(false)}>
                                Not yet
                            </button>
                        </>
                    ) : (
                        <button type="button" className="btn btn-primary h-11 px-5 text-[15px]" onClick={() => setConfirming(true)}>
                            <Radio className="size-4" /> Start live draw
                        </button>
                    ))}
                {screenUrl && (
                    <button
                        type="button"
                        className="btn h-11"
                        onClick={() => {
                            navigator.clipboard?.writeText(screenUrl);
                            setCopied(true);
                            window.setTimeout(() => setCopied(false), 1800);
                        }}
                    >
                        {copied ? <Check className="size-4 text-[#4ade80]" /> : <Copy className="size-4" />}{' '}
                        {copied ? 'Copied' : 'Copy stream screen link'}
                    </button>
                )}
                <p className="text-subtle max-w-sm flex-1 text-xs leading-4">
                    {confirming && step === 0
                        ? 'Entries close straight away and can’t reopen. The winner comes from the next drand round, about a minute later.'
                        : 'You can’t pick or change the winner. Verity draws from a number nobody knew before the close.'}
                </p>
            </div>
        </section>
    );
}

function Step({ n, state, title, sub }: { n: number; state: 'done' | 'now' | 'todo'; title: string; sub: string }) {
    return (
        <li className="flex items-start gap-3">
            <span
                className={cn(
                    'grid size-7 flex-none place-items-center rounded-full border-2 text-xs font-bold transition-all duration-500',
                    state === 'done'
                        ? 'border-primary bg-primary text-primary-foreground'
                        : state === 'now'
                          ? 'border-primary text-primary live-dot'
                          : 'text-subtle border-foreground/15',
                )}
            >
                {state === 'done' ? <Check className="size-4" strokeWidth={3} /> : n}
            </span>
            <div>
                <div className={cn('text-[14px] font-semibold', state === 'todo' && 'text-muted-foreground')}>{title}</div>
                <div className="text-subtle text-xs">{sub}</div>
            </div>
        </li>
    );
}

/** Ticket numbers flick past while waiting, then settle on the winner. */
function Reel({ spinning, winner, max }: { spinning: boolean; winner?: number; max: number }) {
    const pad = String(max).length;
    const fmt = (n: number) => `#${String(n).padStart(pad, '0')}`;
    const rand = () => 1 + Math.floor(Math.random() * max);
    const [nums, setNums] = useState<number[]>(() => [rand(), rand(), rand(), rand(), rand()]);
    const settled = useRef(false);

    useEffect(() => {
        if (!spinning) {
            return;
        }
        const t = window.setInterval(() => setNums((ns) => [...ns.slice(1), rand()]), 90);

        return () => window.clearInterval(t);
    }, [spinning]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (winner !== undefined && !settled.current) {
            settled.current = true;
            setNums((ns) => [ns[0]!, ns[1]!, winner, ns[3]!, ns[4]!]);
        }
    }, [winner]);

    const show = winner !== undefined || spinning;

    return (
        <div className="relative flex min-h-[260px] flex-col items-center justify-center gap-2 overflow-hidden p-[18px] [mask-image:linear-gradient(transparent,black_22%,black_78%,transparent)]">
            {show ? (
                nums.map((n, i) =>
                    i === 2 ? (
                        <div
                            key={`c-${winner ?? 'spin'}`}
                            className={cn(
                                'grid h-[58px] w-full max-w-[280px] place-items-center rounded-xl font-mono text-[30px] font-bold tabular-nums transition-all duration-500',
                                winner !== undefined
                                    ? 'bg-primary text-primary-foreground scale-100 shadow-[0_0_60px_rgba(180,240,60,.35)]'
                                    : 'border-foreground/10 bg-foreground/[.04] text-foreground border',
                            )}
                        >
                            {fmt(winner ?? n)}
                        </div>
                    ) : (
                        <div
                            key={i}
                            className={cn(
                                'font-mono text-xl tabular-nums',
                                Math.abs(i - 2) === 1 ? 'text-white/35' : 'text-white/15',
                                spinning && 'blur-[0.4px]',
                            )}
                        >
                            {fmt(n)}
                        </div>
                    ),
                )
            ) : (
                <div className="text-center">
                    <Trophy className="text-primary mx-auto size-7" />
                    <p className="mt-3 text-[13px] font-semibold">Ready when you are</p>
                    <p className="text-subtle mt-1 text-xs">Go live on your stream, then press start.</p>
                </div>
            )}
        </div>
    );
}

function ResultPostPanel({ post, verifyUrl }: { post: { caption: string; image: string }; verifyUrl: string | null }) {
    const [copied, setCopied] = useState(false);

    return (
        <Panel title="Results post" sub="Ready to share on Facebook, Instagram or TikTok">
            <div className="grid gap-3 text-[13px]">
                <img src={post.image} alt="Winner announcement" className="w-full rounded-lg border" loading="lazy" />
                <textarea readOnly rows={7} className="field font-mono text-xs" value={post.caption} />
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        className="btn"
                        onClick={() => {
                            navigator.clipboard?.writeText(post.caption);
                            setCopied(true);
                            window.setTimeout(() => setCopied(false), 1500);
                        }}
                    >
                        {copied ? <Check className="size-[15px]" /> : <Copy className="size-[15px]" />} Copy caption
                    </button>
                    <a href={post.image} download className="btn">
                        <Download className="size-[15px]" /> Download image
                    </a>
                    {verifyUrl && (
                        <a
                            href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(verifyUrl)}`}
                            target="_blank"
                            rel="noreferrer"
                            className="btn btn-ghost"
                        >
                            Share to Facebook
                        </a>
                    )}
                </div>
            </div>
        </Panel>
    );
}

export default function CompetitionShow({ competition: c, stats, liveScreenUrl, postal, resultPost }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const url = `${base}/competitions/${c.id}`;
    const published = c.status !== 'draft';
    const onSale = ['live', 'sold_out', 'scheduled'].includes(c.status);
    const endPrizes = c.prizes.filter((p) => p.kind === 'end');
    const instantPrizes = c.prizes.filter((p) => p.kind === 'instant');
    const pct = c.max_tickets > 0 ? Math.round((c.sold / c.max_tickets) * 100) : 0;
    const prizeCost = c.prizes.reduce((s, p) => s + p.value_pence * p.quantity, 0);
    const [publishing, setPublishing] = useState(false);
    const [copied, setCopied] = useState(false);
    const showConsole = published && site.canPublish && c.draw_mode === 'live' && ['live', 'sold_out', 'closed', 'drawn'].includes(c.status);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Competitions', href: `${base}/competitions` },
                { title: c.title || 'Draft', href: url },
            ]}
        >
            <Head title={c.title || 'Draft'} />
            <Page>
                {/* Banner */}
                <div className="panel relative overflow-hidden">
                    <div className="absolute inset-0">
                        {c.image_url ? (
                            <img src={c.image_url} alt="" className="size-full scale-110 object-cover opacity-35 blur-2xl" />
                        ) : (
                            <Thumb url={null} title={c.title || 'Draft'} className="size-full rounded-none opacity-60" />
                        )}
                        <div className="from-card via-card/85 to-card/40 absolute inset-0 bg-gradient-to-r" />
                    </div>
                    <div className="relative flex flex-wrap items-end justify-between gap-5 p-6">
                        <div className="flex min-w-0 items-center gap-5">
                            <Thumb
                                url={c.image_url}
                                title={c.title || 'Draft'}
                                className="hidden size-24 rounded-xl shadow-[0_10px_40px_rgba(0,0,0,.5)] sm:block"
                            />
                            <div className="min-w-0">
                                <div className="mb-2 flex flex-wrap items-center gap-2">
                                    <CompetitionStatusBadge status={c.status} />
                                    {c.ref && (
                                        <button
                                            type="button"
                                            className="text-subtle hover:text-foreground inline-flex items-center gap-1 font-mono text-xs transition-colors"
                                            onClick={() => {
                                                navigator.clipboard?.writeText(c.ref!);
                                                setCopied(true);
                                                window.setTimeout(() => setCopied(false), 1500);
                                            }}
                                            title="Copy Verity reference"
                                        >
                                            {c.ref} {copied ? <Check className="size-3 text-[#4ade80]" /> : <Copy className="size-3" />}
                                        </button>
                                    )}
                                </div>
                                <h1 className="font-display text-[28px] leading-8 font-bold">{c.title || 'Untitled draft'}</h1>
                                {c.subtitle && <p className="text-muted-foreground mt-1">{c.subtitle}</p>}
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {c.site_url && (
                                <a href={c.site_url} target="_blank" rel="noreferrer" className="btn">
                                    <ExternalLink className="size-[15px]" /> View on site
                                </a>
                            )}
                            {(!published || site.canPublish) && (
                                <Link href={`${url}/edit`} className="btn">
                                    <Pencil className="size-[15px]" /> Edit
                                </Link>
                            )}
                            <button
                                type="button"
                                className="btn"
                                onClick={() => router.post(`${url}/duplicate`)}
                                title="Make a new draft with the same prizes, pricing and length"
                            >
                                <CopyPlus className="size-[15px]" /> Run again
                            </button>
                            {published && site.canPublish && (
                                <a href={`${url}/entries.csv`} className="btn" title="Every ticket with who holds it, as a spreadsheet">
                                    <Download className="size-[15px]" /> Entry list
                                </a>
                            )}
                            {!published && site.canPublish && (
                                <button
                                    type="button"
                                    className="btn btn-primary"
                                    disabled={publishing}
                                    onClick={() => {
                                        if (confirm('Publish now? The price, tickets, closing time and prizes are then locked in the draw record.')) {
                                            setPublishing(true);
                                            router.post(`${url}/publish`, {}, { preserveScroll: true, onFinish: () => setPublishing(false) });
                                        }
                                    }}
                                >
                                    Publish
                                </button>
                            )}
                        </div>
                    </div>
                </div>
                <Flash />

                {/* KPIs */}
                <div className="stagger grid grid-cols-2 gap-4 xl:grid-cols-4">
                    <div className="panel col-span-2 p-[18px]">
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground text-[13px]">Sold</span>
                            <span className="text-subtle text-xs tabular-nums">
                                {c.sold.toLocaleString('en-GB')} / {c.max_tickets.toLocaleString('en-GB')}
                            </span>
                        </div>
                        <div className="font-display mt-2 text-[28px] leading-9 font-bold tabular-nums">
                            <CountUp value={pct} format={(n) => `${n}%`} />
                        </div>
                        <div className="meter mt-3 h-2">
                            <span style={{ width: `${pct}%` }} />
                        </div>
                    </div>
                    <div className="panel p-[18px]">
                        <span className="text-muted-foreground text-[13px]">Turnover</span>
                        <div className="font-display mt-2 text-[28px] leading-9 font-bold tabular-nums">
                            <CountUp value={stats.turnover_pence} format={(n) => formatPence(n, '£0')} />
                        </div>
                        <div className="text-subtle mt-1 text-xs">
                            {stats.orders.toLocaleString('en-GB')} orders · {stats.entrants.toLocaleString('en-GB')} entrants
                        </div>
                    </div>
                    <div className="panel p-[18px]">
                        <span className="text-muted-foreground text-[13px]">
                            {c.status === 'drawn' ? 'Drawn' : c.status === 'scheduled' ? 'Opens' : 'Closes'}
                        </span>
                        <div className="mt-2.5 text-[15px] leading-6 font-semibold">
                            {formatDateTime(c.status === 'drawn' ? c.drawn_at : c.status === 'scheduled' ? c.opens_at : c.closes_at) || '—'}
                        </div>
                        <div className="text-subtle mt-1 text-xs">
                            {formatPence(c.ticket_price_pence, '—')} a ticket · {c.draw_mode === 'live' ? 'live draw' : 'auto draw'}
                        </div>
                    </div>
                </div>

                {showConsole && (
                    <DrawConsole c={c} statusUrl={`${url}/live-status`} startUrl={`${url}/live-draw`} screenUrl={liveScreenUrl} entries={c.sold} />
                )}

                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
                    <div className="flex min-w-0 flex-col gap-4">
                        <Panel
                            title="Prizes"
                            sub={
                                prizeCost
                                    ? `${formatPence(prizeCost)} in prizes${c.cash_alternative_pence ? ` · ${formatPence(c.cash_alternative_pence)} cash alternative` : ''}`
                                    : undefined
                            }
                            flush
                        >
                            {c.prizes.length === 0 ? (
                                <p className="text-muted-foreground p-[18px] text-[13px]">No prizes yet.</p>
                            ) : (
                                <table className="tbl">
                                    <thead>
                                        <tr>
                                            <th className="pl-[18px]">Prize</th>
                                            <th>Type</th>
                                            <th className="text-right">Qty</th>
                                            <th className="pr-[18px] text-right">Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {[...endPrizes, ...instantPrizes].map((p, i) => (
                                            <tr key={p.id}>
                                                <td className="pl-[18px]">
                                                    <span className="flex items-center gap-2.5">
                                                        {p.kind === 'end' ? (
                                                            <span className="grid size-6 place-items-center rounded-md bg-[rgba(251,191,36,.1)] text-[11px] font-bold text-[#fbbf24]">
                                                                {i + 1}
                                                            </span>
                                                        ) : (
                                                            <Zap className="text-primary size-4" />
                                                        )}
                                                        <span className="font-medium">{p.name}</span>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span className={cn('pill', p.kind === 'end' ? 'pill-amber' : 'pill-lime')}>
                                                        {p.kind === 'end' ? 'End prize' : 'Instant win'}
                                                    </span>
                                                </td>
                                                <td className="text-right tabular-nums">{p.quantity}</td>
                                                <td className="pr-[18px] text-right font-semibold tabular-nums">{formatPence(p.value_pence, '—')}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </Panel>

                        <Panel
                            title="Winners"
                            sub={c.winners.length ? `${c.winners.length} so far` : undefined}
                            flush
                            actions={
                                <Link href={`${base}/winners`} className="btn btn-sm">
                                    All winners
                                </Link>
                            }
                        >
                            {c.winners.length === 0 ? (
                                <div className="flex flex-col items-center px-6 py-10 text-center">
                                    <Trophy className="text-subtle size-5" />
                                    <p className="text-muted-foreground mt-2 text-[13px]">
                                        No winners yet. Instant wins appear the moment they’re played.
                                    </p>
                                </div>
                            ) : (
                                <table className="tbl">
                                    <thead>
                                        <tr>
                                            <th className="pl-[18px]">Ticket</th>
                                            <th>Prize</th>
                                            <th>Winner</th>
                                            <th className="pr-[18px]">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {c.winners.map((w) => (
                                            <tr key={w.id}>
                                                <td className="pl-[18px] font-mono text-xs">#{w.ticket_number}</td>
                                                <td>
                                                    {w.prize_name}
                                                    <span className="text-subtle block text-xs">
                                                        {w.kind === 'instant' ? 'Instant win' : `Prize ${w.position}`}
                                                    </span>
                                                </td>
                                                <td className="text-muted-foreground">
                                                    {w.customer ? (
                                                        <Link href={`${base}/customers/${w.customer.id}`} className="text-foreground hover:underline">
                                                            {w.customer.name || w.customer.email}
                                                        </Link>
                                                    ) : (
                                                        'Postal or guest'
                                                    )}
                                                    <span className="text-subtle block text-xs">
                                                        Shown as {w.public_name ?? w.display_name ?? '—'}
                                                    </span>
                                                </td>
                                                <td className="pr-[18px]">
                                                    <span
                                                        className={cn(
                                                            'pill',
                                                            {
                                                                unclaimed: 'pill-amber',
                                                                claimed: 'pill-blue',
                                                                paid: 'pill-green',
                                                                forfeited: 'pill-grey',
                                                            }[w.claim_status] ?? 'pill-grey',
                                                        )}
                                                    >
                                                        {{ unclaimed: 'Unclaimed', claimed: 'Claimed', paid: 'Paid', forfeited: 'Forfeited' }[
                                                            w.claim_status
                                                        ] ?? w.claim_status}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </Panel>
                    </div>

                    <aside className="flex flex-col gap-4">
                        {published && (
                            <Panel
                                title={
                                    <span className="flex items-center gap-2">
                                        <ShieldCheck className="size-4 text-[#4ade80]" /> Verified draw
                                    </span>
                                }
                                sub="Fixed when you published"
                            >
                                <p className="text-muted-foreground text-[13px] leading-5">
                                    Anyone can check this draw on the verification page: the seed was committed before any ticket sold.
                                </p>
                                <dl className="mt-3 grid gap-2.5">
                                    <div>
                                        <dt className="text-subtle text-xs">Seed commitment</dt>
                                        <dd className="mt-0.5 rounded-lg bg-black/30 px-2.5 py-2 font-mono text-[11px] leading-4 break-all text-white/80">
                                            {c.commitment}
                                        </dd>
                                    </div>
                                    {c.beacon_round && (
                                        <div className="flex justify-between text-[13px]">
                                            <dt className="text-muted-foreground">drand round</dt>
                                            <dd className="font-mono">{c.beacon_round}</dd>
                                        </div>
                                    )}
                                </dl>
                                {c.verify_url && (
                                    <a
                                        href={c.verify_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-accent-ink mt-3 inline-flex items-center gap-1 text-[13px] font-semibold hover:underline"
                                    >
                                        Open verification page <ExternalLink className="size-3.5" />
                                    </a>
                                )}
                            </Panel>
                        )}
                        {c.cancellation && <CancellationPanel cancellation={c.cancellation} />}
                        {resultPost && <ResultPostPanel post={resultPost} verifyUrl={c.verify_url} />}
                        {published && site.canPublish && <PostalPanel url={url} postal={postal} open={['live', 'sold_out'].includes(c.status)} />}
                        <Panel title="Details">
                            <dl className="grid gap-2.5 text-[13px]">
                                {[
                                    [
                                        'Ticket numbers',
                                        { random: 'Random', sequential: 'Sequential', chosen: 'Picked by entrants' }[c.ticket_allocation],
                                    ],
                                    ['Limit per person', c.max_per_person ? c.max_per_person.toLocaleString('en-GB') : 'None'],
                                    ['Draw', c.draw_mode === 'live' ? 'Live on stream' : 'Automatic'],
                                    ...(c.opens_at ? [['On sale from', formatDateTime(c.opens_at)]] : []),
                                    ...(c.published_at ? [['Published', formatDateTime(c.published_at)]] : []),
                                ].map(([k, v]) => (
                                    <div key={k} className="flex justify-between gap-4">
                                        <dt className="text-muted-foreground">{k}</dt>
                                        <dd className="text-right font-medium">{v}</dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>
                        <div className="flex flex-wrap gap-2">
                            {onSale && site.canPublish && (
                                <>
                                    <ReasonDialog
                                        trigger="Close early"
                                        title="Close entries now"
                                        description="The draw then runs on the next drand round. Your reason is shown on the public verification page. The prize draw code doesn’t allow closing or cancelling a draw because of low ticket sales."
                                        action={`${url}/close`}
                                    />
                                    <ReasonDialog
                                        trigger="Extend"
                                        title="Move the closing time later"
                                        description="Closing times can only move later. Your reason is shown on the public verification page. The prize draw code doesn’t allow moving a draw date because of low ticket sales."
                                        action={`${url}/extend`}
                                        withDate
                                    />
                                </>
                            )}
                            {c.cancellable && site.canPublish && <CancelDialog action={`${url}/cancel`} />}
                            {site.canPublish && (
                                <button
                                    type="button"
                                    className="btn btn-ghost"
                                    onClick={() => router.post(`${url}/archive`, {}, { preserveScroll: true })}
                                >
                                    {c.archived ? <Eye className="size-[15px]" /> : <EyeOff className="size-[15px]" />}{' '}
                                    {c.archived ? 'Show on site' : 'Hide from site'}
                                </button>
                            )}
                            {!published && (
                                <button
                                    type="button"
                                    className="btn btn-ghost text-[#f87171] hover:text-[#fca5a5]"
                                    onClick={() => {
                                        if (confirm('Delete this draft?')) {
                                            router.delete(url);
                                        }
                                    }}
                                >
                                    <Trash2 className="size-[15px]" /> Delete draft
                                </button>
                            )}
                        </div>
                    </aside>
                </div>
            </Page>
        </AppLayout>
    );
}
