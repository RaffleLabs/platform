import { EmptyState, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Pagination, type Paginated } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, CalendarDays, ExternalLink, Mail, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';

type Booking = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    company: string | null;
    date: string;
    time: string;
    answers: [string, string][];
    notes: string | null;
    status: 'confirmed' | 'cancelled';
    cancelled_by: string | null;
    booked: string | null;
    can_cancel: boolean;
};

type Question = { id: string | null; label: string; type: 'text' | 'textarea' | 'select'; required: boolean; options: string[] };

type Settings = {
    enabled: boolean;
    title: string;
    host: string;
    duration: number;
    increment: number;
    buffer: number;
    notice_hours: number;
    days_ahead: number;
    max_per_day: number | null;
    location: string;
    meeting_url: string | null;
    hours: Record<string, [string, string][]>;
    blocked: string[];
    questions: Question[];
};

type Props = {
    show: 'upcoming' | 'past' | 'cancelled';
    counts: { upcoming: number; today: number };
    bookings: Paginated<Booking>;
    settings: Settings;
    days: Record<string, string>;
    questionTypes: Record<string, string>;
    bookingUrl: string;
};

const tabs = [
    ['bookings', 'Bookings'],
    ['availability', 'Availability'],
    ['questions', 'Questions'],
] as const;

export default function AdminDemos({ show, counts, bookings, settings, days, questionTypes, bookingUrl }: Props) {
    const [tab, setTab] = useState<(typeof tabs)[number][0]>('bookings');
    const form = useForm<Settings>(settings);
    const save = (e?: FormEvent) => {
        e?.preventDefault();
        form.put('/admin/demos/settings', { preserveScroll: true });
    };
    const errorsFor = (prefix: string) =>
        Object.entries(form.errors as Record<string, string>)
            .filter(([k]) => k.startsWith(prefix))
            .map(([, v]) => v);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'RaffleLabs', href: '/admin' },
                { title: 'Demo bookings', href: '/admin/demos' },
            ]}
        >
            <Head title="Demo bookings" />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-[26px] leading-8 font-bold">Demo bookings</h1>
                        <p className="text-muted-foreground text-sm">
                            {counts.today ? `${counts.today} today · ` : ''}
                            {counts.upcoming === 1 ? '1 upcoming demo' : `${counts.upcoming} upcoming demos`}
                            {!settings.enabled && ' · online booking is switched off'}
                        </p>
                    </div>
                    <a className="btn btn-sm" href={bookingUrl} target="_blank" rel="noopener">
                        <ExternalLink className="size-3.5" /> View booking page
                    </a>
                </div>

                <Flash />

                <div className="seg self-start" role="tablist" aria-label="Section">
                    {tabs.map(([v, l]) => (
                        <button
                            key={v}
                            type="button"
                            role="tab"
                            aria-selected={tab === v}
                            className={cn(tab === v && 'on')}
                            onClick={() => setTab(v)}
                        >
                            {l}
                        </button>
                    ))}
                </div>

                {tab === 'bookings' && <Bookings show={show} bookings={bookings} />}

                {tab === 'availability' && (
                    <form onSubmit={save} className="flex flex-col gap-5">
                        <Panel title="Booking page" sub="What people see before they pick a time.">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="flex items-center gap-2 text-sm sm:col-span-2">
                                    <input
                                        type="checkbox"
                                        className="size-4 accent-current"
                                        checked={form.data.enabled}
                                        onChange={(e) => form.setData('enabled', e.target.checked)}
                                    />
                                    Take bookings online (when off, the page shows the enquiry form instead)
                                </label>
                                <Field id="title" label="Meeting name" error={form.errors.title}>
                                    <Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                                </Field>
                                <Field id="host" label="Host name" error={form.errors.host}>
                                    <Input id="host" value={form.data.host} onChange={(e) => form.setData('host', e.target.value)} />
                                </Field>
                                <Field
                                    id="location"
                                    label="Where it happens"
                                    hint="Shown on the page and in the invite."
                                    error={form.errors.location}
                                >
                                    <Input id="location" value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
                                </Field>
                                <Field
                                    id="meeting_url"
                                    label="Meeting link (optional)"
                                    hint="A fixed Google Meet or Zoom link, sent in the confirmation."
                                    error={form.errors.meeting_url}
                                >
                                    <Input
                                        id="meeting_url"
                                        placeholder="https://meet.google.com/…"
                                        value={form.data.meeting_url ?? ''}
                                        onChange={(e) => form.setData('meeting_url', e.target.value || null)}
                                    />
                                </Field>
                            </div>
                        </Panel>

                        <Panel title="Timing" sub="How long demos last and how far ahead people can book.">
                            <div className="grid gap-4 sm:grid-cols-3">
                                <Select
                                    id="duration"
                                    label="Length"
                                    value={form.data.duration}
                                    options={[15, 20, 30, 45, 60, 90]}
                                    unit="minutes"
                                    onChange={(v) => form.setData('duration', v)}
                                    error={form.errors.duration}
                                />
                                <Select
                                    id="increment"
                                    label="Start times every"
                                    value={form.data.increment}
                                    options={[15, 20, 30, 60]}
                                    unit="minutes"
                                    onChange={(v) => form.setData('increment', v)}
                                    error={form.errors.increment}
                                />
                                <Num
                                    id="buffer"
                                    label="Gap between demos"
                                    unit="minutes"
                                    value={form.data.buffer}
                                    onChange={(v) => form.setData('buffer', v ?? 0)}
                                    error={form.errors.buffer}
                                />
                                <Num
                                    id="notice_hours"
                                    label="Minimum notice"
                                    unit="hours"
                                    value={form.data.notice_hours}
                                    onChange={(v) => form.setData('notice_hours', v ?? 0)}
                                    error={form.errors.notice_hours}
                                />
                                <Num
                                    id="days_ahead"
                                    label="Bookable up to"
                                    unit="days ahead"
                                    value={form.data.days_ahead}
                                    onChange={(v) => form.setData('days_ahead', v ?? 30)}
                                    error={form.errors.days_ahead}
                                />
                                <Num
                                    id="max_per_day"
                                    label="Most demos in a day"
                                    unit="(blank = no limit)"
                                    value={form.data.max_per_day}
                                    onChange={(v) => form.setData('max_per_day', v)}
                                    error={form.errors.max_per_day}
                                />
                            </div>
                        </Panel>

                        <Panel title="Weekly hours" sub="UK time. Add more than one range for a break, for example 9:00 to 12:00 and 13:00 to 17:00.">
                            <div className="flex flex-col divide-y divide-white/5">
                                {Object.entries(days).map(([key, label]) => {
                                    const ranges = form.data.hours[key] ?? [];
                                    const setRanges = (next: [string, string][]) => form.setData('hours', { ...form.data.hours, [key]: next });
                                    return (
                                        <div key={key} className="flex flex-wrap items-start gap-4 py-3">
                                            <label className="flex w-36 items-center gap-2 pt-2 text-sm font-medium">
                                                <input
                                                    type="checkbox"
                                                    className="size-4 accent-current"
                                                    checked={ranges.length > 0}
                                                    onChange={(e) => setRanges(e.target.checked ? [['09:00', '17:00']] : [])}
                                                />
                                                {label}
                                            </label>
                                            <div className="flex flex-1 flex-col gap-2">
                                                {ranges.length === 0 && <p className="text-muted-foreground pt-2 text-sm">Unavailable</p>}
                                                {ranges.map(([from, to], i) => (
                                                    <div key={i} className="flex items-center gap-2">
                                                        <Input
                                                            type="time"
                                                            step={900}
                                                            aria-label={`${label} from`}
                                                            className="w-32"
                                                            value={from}
                                                            onChange={(e) => setRanges(ranges.map((r, j) => (j === i ? [e.target.value, r[1]] : r)))}
                                                        />
                                                        <span className="text-muted-foreground text-sm">to</span>
                                                        <Input
                                                            type="time"
                                                            step={900}
                                                            aria-label={`${label} to`}
                                                            className="w-32"
                                                            value={to}
                                                            onChange={(e) => setRanges(ranges.map((r, j) => (j === i ? [r[0], e.target.value] : r)))}
                                                        />
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label="Remove these hours"
                                                            onClick={() => setRanges(ranges.filter((_, j) => j !== i))}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </div>
                                                ))}
                                                {errorsFor(`hours.${key}`).map((m) => (
                                                    <InputError key={m} message={m} />
                                                ))}
                                            </div>
                                            {ranges.length > 0 && ranges.length < 6 && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => setRanges([...ranges, ['13:00', '17:00']])}
                                                >
                                                    <Plus className="size-3.5" /> Add hours
                                                </Button>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </Panel>

                        <Panel title="Days off" sub="Holidays and days you can’t take demos. Existing bookings on these days aren’t cancelled.">
                            <BlockedDates value={form.data.blocked} onChange={(v) => form.setData('blocked', v)} />
                            {errorsFor('blocked').map((m) => (
                                <InputError key={m} message={m} />
                            ))}
                        </Panel>

                        <SaveBar processing={form.processing} dirty={form.isDirty} />
                    </form>
                )}

                {tab === 'questions' && (
                    <form onSubmit={save} className="flex flex-col gap-5">
                        <Panel
                            title="Questions before the demo"
                            sub="Name, email, phone and business name are always asked. Add up to 10 more questions."
                        >
                            <div className="flex flex-col gap-4">
                                {form.data.questions.map((q, i) => {
                                    const set = (patch: Partial<Question>) =>
                                        form.setData(
                                            'questions',
                                            form.data.questions.map((x, j) => (j === i ? { ...x, ...patch } : x)),
                                        );
                                    const move = (to: number) => {
                                        const next = [...form.data.questions];
                                        [next[i], next[to]] = [next[to], next[i]];
                                        form.setData('questions', next);
                                    };
                                    return (
                                        <div key={i} className="rounded-xl border border-white/10 p-4">
                                            <div className="grid gap-3 sm:grid-cols-[1fr_180px]">
                                                <Field
                                                    id={`q${i}`}
                                                    label={`Question ${i + 1}`}
                                                    error={(form.errors as Record<string, string>)[`questions.${i}.label`]}
                                                >
                                                    <Input id={`q${i}`} value={q.label} onChange={(e) => set({ label: e.target.value })} />
                                                </Field>
                                                <Field id={`qt${i}`} label="Answer type">
                                                    <select
                                                        id={`qt${i}`}
                                                        className="field h-9"
                                                        value={q.type}
                                                        onChange={(e) =>
                                                            set({
                                                                type: e.target.value as Question['type'],
                                                                options: e.target.value === 'select' && q.options.length === 0 ? ['', ''] : q.options,
                                                            })
                                                        }
                                                    >
                                                        {Object.entries(questionTypes).map(([k, v]) => (
                                                            <option key={k} value={k}>
                                                                {v}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </Field>
                                            </div>
                                            {q.type === 'select' && (
                                                <div className="mt-3 grid gap-1.5">
                                                    <Label htmlFor={`qo${i}`}>Choices</Label>
                                                    <textarea
                                                        id={`qo${i}`}
                                                        rows={Math.max(3, q.options.length)}
                                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                                        value={q.options.join('\n')}
                                                        onChange={(e) => set({ options: e.target.value.split('\n') })}
                                                    />
                                                    <p className="text-muted-foreground text-xs">One per line.</p>
                                                    <InputError message={(form.errors as Record<string, string>)[`questions.${i}.options`]} />
                                                </div>
                                            )}
                                            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                                                <label className="flex items-center gap-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        className="size-4 accent-current"
                                                        checked={q.required}
                                                        onChange={(e) => set({ required: e.target.checked })}
                                                    />
                                                    Must be answered
                                                </label>
                                                <div className="flex gap-1">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Move up"
                                                        disabled={i === 0}
                                                        onClick={() => move(i - 1)}
                                                    >
                                                        <ArrowUp className="size-4" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Move down"
                                                        disabled={i === form.data.questions.length - 1}
                                                        onClick={() => move(i + 1)}
                                                    >
                                                        <ArrowDown className="size-4" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Remove question"
                                                        onClick={() =>
                                                            form.setData(
                                                                'questions',
                                                                form.data.questions.filter((_, j) => j !== i),
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                                {form.data.questions.length < 10 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="self-start"
                                        onClick={() =>
                                            form.setData('questions', [
                                                ...form.data.questions,
                                                { id: null, label: '', type: 'text', required: false, options: [] },
                                            ])
                                        }
                                    >
                                        <Plus className="size-4" /> Add a question
                                    </Button>
                                )}
                            </div>
                        </Panel>
                        <SaveBar processing={form.processing} dirty={form.isDirty} />
                    </form>
                )}
            </div>
        </AppLayout>
    );
}

function Bookings({ show, bookings }: { show: Props['show']; bookings: Paginated<Booking> }) {
    return (
        <div className="flex flex-col gap-4">
            <div className="seg self-start" role="tablist" aria-label="Show">
                {(
                    [
                        ['upcoming', 'Upcoming'],
                        ['past', 'Past'],
                        ['cancelled', 'Cancelled'],
                    ] as const
                ).map(([v, l]) => (
                    <button
                        key={v}
                        type="button"
                        role="tab"
                        aria-selected={show === v}
                        className={cn(show === v && 'on')}
                        onClick={() => router.get('/admin/demos', { show: v === 'upcoming' ? undefined : v }, { preserveState: true })}
                    >
                        {l}
                    </button>
                ))}
            </div>
            {bookings.data.length === 0 ? (
                <div className="panel">
                    <EmptyState
                        icon={<CalendarDays className="size-5" />}
                        title={show === 'upcoming' ? 'No demos booked yet' : show === 'past' ? 'No past demos' : 'Nothing cancelled'}
                        body="Demos booked on rafflelabs.co.uk/book-a-demo/ appear here."
                    />
                </div>
            ) : (
                <>
                    {bookings.data.map((b) => (
                        <BookingCard key={b.id} b={b} />
                    ))}
                    <Pagination links={bookings.links} />
                </>
            )}
        </div>
    );
}

function BookingCard({ b }: { b: Booking }) {
    const [notes, setNotes] = useState(b.notes ?? '');
    const [confirming, setConfirming] = useState(false);
    const saveNotes = () => notes !== (b.notes ?? '') && router.put(`/admin/demos/${b.id}`, { notes }, { preserveScroll: true });
    return (
        <article className={cn('panel p-4 md:p-5', b.status === 'cancelled' && 'opacity-70')}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 gap-3">
                    <span className="bg-primary/10 text-accent-ink grid size-9 flex-none place-items-center rounded-full text-[13px] font-bold">
                        {b.name.charAt(0).toUpperCase()}
                    </span>
                    <div className="flex min-w-0 flex-col gap-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-medium">{b.name}</span>
                            {b.company && <Badge variant="secondary">{b.company}</Badge>}
                            {b.status === 'cancelled' && <Badge variant="outline">Cancelled by {b.cancelled_by === 'admin' ? 'us' : 'them'}</Badge>}
                        </div>
                        <div className="text-sm font-medium">
                            {b.date}, {b.time}
                        </div>
                        <div className="text-muted-foreground text-sm">
                            <a className="underline" href={`mailto:${b.email}`}>
                                {b.email}
                            </a>
                            {b.phone && <> · {b.phone}</>}
                        </div>
                    </div>
                </div>
                <div className="flex items-center gap-2">
                    <span className="text-muted-foreground text-xs">Booked {b.booked}</span>
                    <a className="btn btn-sm" href={`mailto:${b.email}?subject=${encodeURIComponent('Your RaffleLabs demo')}`}>
                        <Mail className="size-3.5" /> Email
                    </a>
                    {b.can_cancel &&
                        (confirming ? (
                            <Button
                                size="sm"
                                variant="destructive"
                                onClick={() => router.put(`/admin/demos/${b.id}`, { cancel: true }, { preserveScroll: true })}
                            >
                                Yes, cancel and email them
                            </Button>
                        ) : (
                            <Button size="sm" variant="outline" onClick={() => setConfirming(true)}>
                                Cancel
                            </Button>
                        ))}
                </div>
            </div>
            {b.answers.length > 0 && (
                <dl className="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                    {b.answers.map(([q, a]) => (
                        <div key={q}>
                            <dt className="text-muted-foreground text-xs">{q}</dt>
                            <dd className="whitespace-pre-line">{a}</dd>
                        </div>
                    ))}
                </dl>
            )}
            <div className="mt-4 grid gap-1.5">
                <Label htmlFor={`notes-${b.id}`} className="text-muted-foreground text-xs">
                    Your notes (only you see these)
                </Label>
                <textarea
                    id={`notes-${b.id}`}
                    rows={2}
                    className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    onBlur={saveNotes}
                />
            </div>
        </article>
    );
}

function BlockedDates({ value, onChange }: { value: string[]; onChange: (v: string[]) => void }) {
    const [date, setDate] = useState('');
    const fmt = (d: string) =>
        new Date(`${d}T12:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-end gap-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="blocked-date">Add a day off</Label>
                    <Input id="blocked-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} className="w-44" />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={!date || value.includes(date)}
                    onClick={() => {
                        onChange([...value, date].sort());
                        setDate('');
                    }}
                >
                    <Plus className="size-4" /> Add
                </Button>
            </div>
            {value.length === 0 ? (
                <p className="text-muted-foreground text-sm">No days off set.</p>
            ) : (
                <ul className="flex flex-wrap gap-2">
                    {value.map((d) => (
                        <li key={d} className="flex items-center gap-1 rounded-full border border-white/10 py-1 pr-1 pl-3 text-sm">
                            {fmt(d)}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-6"
                                aria-label={`Remove ${fmt(d)}`}
                                onClick={() => onChange(value.filter((x) => x !== d))}
                            >
                                <Trash2 className="size-3.5" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Field({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string; children: React.ReactNode }) {
    return (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Num({
    id,
    label,
    unit,
    value,
    onChange,
    error,
}: {
    id: string;
    label: string;
    unit: string;
    value: number | null;
    onChange: (v: number | null) => void;
    error?: string;
}) {
    return (
        <Field id={id} label={label} hint={unit} error={error}>
            <Input
                id={id}
                type="number"
                min={0}
                inputMode="numeric"
                value={value ?? ''}
                onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))}
            />
        </Field>
    );
}

function Select({
    id,
    label,
    value,
    options,
    unit,
    onChange,
    error,
}: {
    id: string;
    label: string;
    value: number;
    options: number[];
    unit: string;
    onChange: (v: number) => void;
    error?: string;
}) {
    return (
        <Field id={id} label={label} error={error}>
            <select id={id} className="field h-9" value={value} onChange={(e) => onChange(Number(e.target.value))}>
                {options.map((o) => (
                    <option key={o} value={o}>
                        {o} {unit}
                    </option>
                ))}
            </select>
        </Field>
    );
}

function SaveBar({ processing, dirty }: { processing: boolean; dirty: boolean }) {
    return (
        <div className="flex items-center justify-end gap-3">
            {dirty && <span className="text-muted-foreground text-sm">Unsaved changes</span>}
            <Button type="submit" disabled={processing}>
                {processing ? 'Saving…' : 'Save'}
            </Button>
        </div>
    );
}
