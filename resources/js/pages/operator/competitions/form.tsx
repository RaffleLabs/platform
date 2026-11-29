import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Lock, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';

type PrizeInput = {
    id?: number;
    kind: 'end' | 'instant';
    name: string;
    description: string;
    value: string;
    quantity: number | string;
};

interface CompetitionForm {
    id: number;
    published: boolean;
    status: string;
    title: string;
    subtitle: string | null;
    description: string | null;
    category_id: number | null;
    ticket_price: string;
    max_tickets: number | string;
    max_per_person: number | string;
    opens_at: string;
    closes_at: string;
    draw_mode: 'auto' | 'live';
    ticket_allocation: 'random' | 'sequential' | 'chosen';
    cash_alternative: string;
    is_featured: boolean;
    sale_price: string;
    sale_ends_at: string;
    bundles: { quantity: number | string; price: string }[];
    image_url: string | null;
    prizes: PrizeInput[];
}

interface Props {
    competition: CompetitionForm | null;
    categories: { id: number; name: string }[];
}

const fieldClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

function Field({ label, htmlFor, hint, error, children }: { label: string; htmlFor: string; hint?: string; error?: string; children: ReactNode }) {
    return (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <section className="bg-card grid gap-5 rounded-xl border p-5 md:grid-cols-[16rem_1fr]">
            <div>
                <h2 className="font-semibold">{title}</h2>
                {description && <p className="text-muted-foreground mt-1 text-sm">{description}</p>}
            </div>
            <div className="grid gap-4">{children}</div>
        </section>
    );
}

export default function CompetitionFormPage({ competition, categories }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const locked = competition?.published ?? false;
    const form = useForm({
        title: competition?.title ?? '',
        subtitle: competition?.subtitle ?? '',
        description: competition?.description ?? '',
        category_id: competition?.category_id ?? '',
        ticket_price: competition?.ticket_price ?? '',
        max_tickets: competition?.max_tickets ?? '',
        max_per_person: competition?.max_per_person ?? '',
        opens_at: competition?.opens_at ?? '',
        closes_at: competition?.closes_at ?? '',
        draw_mode: competition?.draw_mode ?? 'auto',
        ticket_allocation: competition?.ticket_allocation ?? 'random',
        cash_alternative: competition?.cash_alternative ?? '',
        is_featured: competition?.is_featured ?? false,
        sale_price: competition?.sale_price ?? '',
        sale_ends_at: competition?.sale_ends_at ?? '',
        bundles: competition?.bundles ?? ([] as { quantity: number | string; price: string }[]),
        image: null as File | null,
        prizes: competition?.prizes ?? ([{ kind: 'end', name: '', description: '', value: '', quantity: 1 }] as PrizeInput[]),
    });
    const { data, setData, errors } = form;
    const err = errors as Record<string, string | undefined>;

    const setPrize = (i: number, patch: Partial<PrizeInput>) =>
        setData(
            'prizes',
            data.prizes.map((p, j) => (j === i ? { ...p, ...patch } : p)),
        );
    const addPrize = (kind: PrizeInput['kind']) =>
        setData('prizes', [...data.prizes, { kind, name: '', description: '', value: '', quantity: kind === 'instant' ? 10 : 1 }]);
    const removePrize = (i: number) =>
        setData(
            'prizes',
            data.prizes.filter((_, j) => j !== i),
        );

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const url = competition ? `${base}/competitions/${competition.id}` : `${base}/competitions`;
        form.post(url, { forceFormData: true, preserveScroll: true });
    };

    const title = competition ? competition.title || 'Untitled draft' : 'New competition';
    const prizeGroups: { kind: PrizeInput['kind']; heading: string; hint: string }[] = [
        { kind: 'end', heading: 'Drawn prizes', hint: 'Won in the draw when the competition closes. A quantity of 2 means two winners.' },
        {
            kind: 'instant',
            heading: 'Instant wins',
            hint: 'Hidden among the ticket numbers when you publish: a ticket either wins one or not, revealed as soon as it is bought.',
        },
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Competitions', href: `${base}/competitions` },
                { title, href: competition ? `${base}/competitions/${competition.id}` : `${base}/competitions/create` },
            ]}
        >
            <Head title={title} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-2xl font-semibold">{competition ? 'Edit competition' : 'New competition'}</h1>
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href={competition ? `${base}/competitions/${competition.id}` : `${base}/competitions`}>Cancel</Link>
                        </Button>
                        <Button disabled={form.processing}>{competition ? 'Save' : 'Save draft'}</Button>
                    </div>
                </div>
                <Flash />
                {locked && (
                    <div className="bg-muted flex items-start gap-3 rounded-lg px-4 py-3 text-sm">
                        <Lock className="mt-0.5 size-4 shrink-0" />
                        <p>
                            This competition is published, so its title, price, tickets, timing and prizes are locked in the draw record. You can
                            still change how it looks on your site.
                        </p>
                    </div>
                )}

                <Section title="The competition" description="What entrants see first.">
                    <Field label="Title" htmlFor="title" error={err.title}>
                        <Input
                            id="title"
                            value={data.title}
                            disabled={locked}
                            onChange={(e) => setData('title', e.target.value)}
                            placeholder="Win an Audi RS3 or £40,000 cash"
                        />
                    </Field>
                    <Field label="Subtitle" htmlFor="subtitle" error={err.subtitle}>
                        <Input
                            id="subtitle"
                            value={data.subtitle ?? ''}
                            onChange={(e) => setData('subtitle', e.target.value)}
                            placeholder="Cash alternative available"
                        />
                    </Field>
                    <Field label="Description" htmlFor="description" error={err.description}>
                        <textarea
                            id="description"
                            rows={6}
                            className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                            value={data.description ?? ''}
                            onChange={(e) => setData('description', e.target.value)}
                        />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Category" htmlFor="category" error={err.category_id}>
                            <select
                                id="category"
                                className={fieldClass}
                                value={data.category_id ?? ''}
                                onChange={(e) => setData('category_id', e.target.value === '' ? '' : Number(e.target.value))}
                            >
                                <option value="">None</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Main photo" htmlFor="image" hint="JPG, PNG or WebP, up to 5 MB." error={err.image}>
                            <Input id="image" type="file" accept="image/*" onChange={(e) => setData('image', e.target.files?.[0] ?? null)} />
                        </Field>
                    </div>
                    {competition?.image_url && <img src={competition.image_url} alt="" className="h-32 w-48 rounded-lg object-cover" />}
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={data.is_featured}
                            onChange={(e) => setData('is_featured', e.target.checked)}
                        />
                        Feature on the home page
                    </label>
                </Section>

                <Section title="Tickets" description="These become the published terms and can’t change after publishing.">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Ticket price" htmlFor="ticket_price" error={err.ticket_price}>
                            <div className="relative">
                                <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">£</span>
                                <Input
                                    id="ticket_price"
                                    inputMode="decimal"
                                    className="pl-7"
                                    value={data.ticket_price}
                                    disabled={locked}
                                    onChange={(e) => setData('ticket_price', e.target.value)}
                                    placeholder="2.49"
                                />
                            </div>
                        </Field>
                        <Field label="Tickets for sale" htmlFor="max_tickets" error={err.max_tickets}>
                            <Input
                                id="max_tickets"
                                type="number"
                                min={1}
                                value={data.max_tickets}
                                disabled={locked}
                                onChange={(e) => setData('max_tickets', e.target.value)}
                            />
                        </Field>
                        <Field label="Limit per person" htmlFor="max_per_person" hint="Blank for no limit." error={err.max_per_person}>
                            <Input
                                id="max_per_person"
                                type="number"
                                min={1}
                                value={data.max_per_person}
                                disabled={locked}
                                onChange={(e) => setData('max_per_person', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Ticket numbers" htmlFor="ticket_allocation" error={err.ticket_allocation}>
                            <select
                                id="ticket_allocation"
                                className={fieldClass}
                                value={data.ticket_allocation}
                                disabled={locked}
                                onChange={(e) => setData('ticket_allocation', e.target.value as CompetitionForm['ticket_allocation'])}
                            >
                                <option value="random">Random (needed for instant wins)</option>
                                <option value="sequential">In order sold</option>
                                <option value="chosen">Entrants pick their numbers</option>
                            </select>
                        </Field>
                        <Field
                            label="Cash alternative"
                            htmlFor="cash_alternative"
                            hint="Optional. Shown on the competition page."
                            error={err.cash_alternative}
                        >
                            <div className="relative">
                                <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">£</span>
                                <Input
                                    id="cash_alternative"
                                    inputMode="decimal"
                                    className="pl-7"
                                    value={data.cash_alternative}
                                    onChange={(e) => setData('cash_alternative', e.target.value)}
                                />
                            </div>
                        </Field>
                    </div>
                </Section>

                <Section
                    title="Offers"
                    description="Make tickets cheaper for a while, or reward bigger orders. You can change these at any time, even after publishing."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Sale price" htmlFor="sale_price" hint="Blank for no sale." error={err.sale_price}>
                            <div className="relative">
                                <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">£</span>
                                <Input
                                    id="sale_price"
                                    inputMode="decimal"
                                    className="pl-7"
                                    value={data.sale_price}
                                    onChange={(e) => setData('sale_price', e.target.value)}
                                />
                            </div>
                        </Field>
                        <Field label="Sale ends" htmlFor="sale_ends_at" hint="Blank to run until you remove it." error={err.sale_ends_at}>
                            <Input
                                id="sale_ends_at"
                                type="datetime-local"
                                value={data.sale_ends_at}
                                onChange={(e) => setData('sale_ends_at', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-2">
                        <Label>Multi-buy bundles</Label>
                        {data.bundles.map((b, i) => (
                            <div key={i} className="flex items-end gap-2">
                                <Field label="Tickets" htmlFor={`bundle-${i}-q`} error={err[`bundles.${i}.quantity`]}>
                                    <Input
                                        id={`bundle-${i}-q`}
                                        type="number"
                                        min={2}
                                        className="w-24"
                                        value={b.quantity}
                                        onChange={(e) =>
                                            setData(
                                                'bundles',
                                                data.bundles.map((x, j) => (j === i ? { ...x, quantity: e.target.value } : x)),
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="For" htmlFor={`bundle-${i}-p`} error={err[`bundles.${i}.price`]}>
                                    <div className="relative">
                                        <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">
                                            £
                                        </span>
                                        <Input
                                            id={`bundle-${i}-p`}
                                            inputMode="decimal"
                                            className="w-28 pl-7"
                                            value={b.price}
                                            onChange={(e) =>
                                                setData(
                                                    'bundles',
                                                    data.bundles.map((x, j) => (j === i ? { ...x, price: e.target.value } : x)),
                                                )
                                            }
                                        />
                                    </div>
                                </Field>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove bundle"
                                    onClick={() =>
                                        setData(
                                            'bundles',
                                            data.bundles.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="justify-self-start"
                            onClick={() => setData('bundles', [...data.bundles, { quantity: 10, price: '' }])}
                        >
                            <Plus /> Add a bundle
                        </Button>
                        <p className="text-muted-foreground text-xs">
                            For example 10 tickets for £8. Customers always get the cheapest mix of bundles and single tickets.
                        </p>
                    </div>
                </Section>

                <Section title="Timing and draw" description="UK time. The winner is drawn from a public drand round just after closing.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Goes on sale" htmlFor="opens_at" hint="Blank to go on sale as soon as you publish." error={err.opens_at}>
                            <Input
                                id="opens_at"
                                type="datetime-local"
                                value={data.opens_at}
                                disabled={locked}
                                onChange={(e) => setData('opens_at', e.target.value)}
                            />
                        </Field>
                        <Field label="Closes" htmlFor="closes_at" error={err.closes_at}>
                            <Input
                                id="closes_at"
                                type="datetime-local"
                                value={data.closes_at}
                                disabled={locked}
                                onChange={(e) => setData('closes_at', e.target.value)}
                            />
                        </Field>
                    </div>
                    <Field label="Draw" htmlFor="draw_mode" error={err.draw_mode}>
                        <select
                            id="draw_mode"
                            className={fieldClass}
                            value={data.draw_mode}
                            disabled={locked}
                            onChange={(e) => setData('draw_mode', e.target.value as CompetitionForm['draw_mode'])}
                        >
                            <option value="auto">Automatic at closing time</option>
                            <option value="live">Live on stream: you start it from this page</option>
                        </select>
                    </Field>
                </Section>

                <Section title="Prizes" description="Values are in pounds and appear on the verification record.">
                    <InputError message={err.prizes} />
                    {prizeGroups.map((g) =>
                        locked && !data.prizes.some((p) => p.kind === g.kind) ? null : (
                            <div key={g.kind} className="grid gap-3">
                                <div>
                                    <h3 className="text-sm font-medium">{g.heading}</h3>
                                    <p className="text-muted-foreground text-xs">{g.hint}</p>
                                </div>
                                {data.prizes.map((p, i) =>
                                    p.kind !== g.kind ? null : (
                                        <div key={i} className="grid grid-cols-[minmax(0,1fr)_8rem_6rem_auto] items-end gap-2">
                                            <Field label="Prize" htmlFor={`prize-${i}-name`} error={err[`prizes.${i}.name`]}>
                                                <Input
                                                    id={`prize-${i}-name`}
                                                    value={p.name}
                                                    disabled={locked}
                                                    onChange={(e) => setPrize(i, { name: e.target.value })}
                                                />
                                            </Field>
                                            <Field label="Value" htmlFor={`prize-${i}-value`} error={err[`prizes.${i}.value`]}>
                                                <div className="relative">
                                                    <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">
                                                        £
                                                    </span>
                                                    <Input
                                                        id={`prize-${i}-value`}
                                                        inputMode="decimal"
                                                        className="pl-7"
                                                        value={p.value}
                                                        disabled={locked}
                                                        onChange={(e) => setPrize(i, { value: e.target.value })}
                                                    />
                                                </div>
                                            </Field>
                                            <Field label="Quantity" htmlFor={`prize-${i}-qty`} error={err[`prizes.${i}.quantity`]}>
                                                <Input
                                                    id={`prize-${i}-qty`}
                                                    type="number"
                                                    min={1}
                                                    value={p.quantity}
                                                    disabled={locked}
                                                    onChange={(e) => setPrize(i, { quantity: e.target.value })}
                                                />
                                            </Field>
                                            {!locked && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Remove ${p.name || 'prize'}`}
                                                    onClick={() => removePrize(i)}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    ),
                                )}
                                {!locked && (
                                    <Button type="button" variant="outline" size="sm" className="justify-self-start" onClick={() => addPrize(g.kind)}>
                                        <Plus /> Add {g.kind === 'end' ? 'a drawn prize' : 'an instant win'}
                                    </Button>
                                )}
                            </div>
                        ),
                    )}
                </Section>
            </form>
        </AppLayout>
    );
}
