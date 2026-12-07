import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatPence, penceToInput } from '@/lib/money';
import { type Addon, type BreadcrumbItem, type Package, type Plan, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'RaffleLabs', href: '/admin' },
    { title: 'Plans & add-ons', href: '/admin/catalog' },
];

interface HistoryItem {
    id: number;
    action: string;
    created_at: string;
    user: { id: number; name: string } | null;
    changes: Record<string, { from: unknown; to: unknown }> | null;
}

interface Props {
    plans: Plan[];
    packages: Package[];
    addons: Addon[];
    settings: { prices_include_vat: boolean };
    history: HistoryItem[];
}

function Money({
    id,
    label,
    value,
    onChange,
    error,
    hint,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (v: string) => void;
    error?: string;
    hint?: string;
}) {
    return (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <div className="relative">
                <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">£</span>
                <Input id={id} inputMode="decimal" className="pl-7" value={value} placeholder="Not set" onChange={(e) => onChange(e.target.value)} />
            </div>
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function Active({ id, checked, onChange }: { id: string; checked: boolean; onChange: (v: boolean) => void }) {
    return (
        <label htmlFor={id} className="flex items-center gap-2 text-sm">
            <input id={id} type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} className="size-4 accent-current" />
            On sale
        </label>
    );
}

function Lines({ id, label, value, onChange }: { id: string; label: string; value: string[]; onChange: (v: string[]) => void }) {
    return (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <textarea
                id={id}
                rows={Math.max(3, value.length)}
                className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                value={value.join('\n')}
                onChange={(e) => onChange(e.target.value.split('\n'))}
            />
            <p className="text-muted-foreground text-xs">One per line.</p>
        </div>
    );
}

function PlanCard({ plan }: { plan: Plan }) {
    const form = useForm({
        name: plan.name,
        description: plan.description ?? '',
        is_active: plan.is_active,
        monthly_price: penceToInput(plan.monthly_price_pence),
        per_order_fee: penceToInput(plan.per_order_fee_pence),
        volume_threshold: plan.volume_threshold_orders ? String(plan.volume_threshold_orders) : '',
        volume_fee: penceToInput(plan.volume_fee_pence ?? null),
        features: plan.features ?? [],
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, features: d.features.filter((f) => f.trim() !== '') }));
        form.put(route('admin.catalog.plans.update', plan.id), { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="panel grid content-start gap-4 p-5">
            <div className="flex items-center justify-between">
                <Input
                    aria-label="Plan name"
                    className="max-w-48 font-semibold"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <Active id={`plan-${plan.id}-active`} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </div>
            <div className="grid grid-cols-2 gap-3">
                <Money
                    id={`plan-${plan.id}-monthly`}
                    label="Per month"
                    value={form.data.monthly_price}
                    onChange={(v) => form.setData('monthly_price', v)}
                    error={form.errors.monthly_price}
                />
                <Money
                    id={`plan-${plan.id}-fee`}
                    label="Per order"
                    value={form.data.per_order_fee}
                    onChange={(v) => form.setData('per_order_fee', v)}
                    error={form.errors.per_order_fee}
                    hint="e.g. 0.05 for 5p"
                />
                <div className="grid content-start gap-1.5">
                    <Label htmlFor={`plan-${plan.id}-volume-threshold`}>Volume rate after</Label>
                    <Input
                        id={`plan-${plan.id}-volume-threshold`}
                        type="number"
                        min={1}
                        placeholder="Orders a month"
                        value={form.data.volume_threshold}
                        onChange={(e) => form.setData('volume_threshold', e.target.value)}
                    />
                    <p className="text-muted-foreground text-xs">Orders in a month. Blank: one rate.</p>
                </div>
                <Money
                    id={`plan-${plan.id}-volume-fee`}
                    label="Then per order"
                    value={form.data.volume_fee}
                    onChange={(v) => form.setData('volume_fee', v)}
                    error={form.errors.volume_fee}
                    hint="e.g. 0.05"
                />
            </div>
            <Lines id={`plan-${plan.id}-features`} label="What’s included" value={form.data.features} onChange={(v) => form.setData('features', v)} />
            <Button disabled={form.processing || !form.isDirty}>{form.recentlySuccessful ? 'Saved' : 'Save plan'}</Button>
        </form>
    );
}

function PackageCard({ pkg }: { pkg: Package }) {
    const form = useForm({
        name: pkg.name,
        description: pkg.description ?? '',
        is_active: pkg.is_active,
        setup_price: penceToInput(pkg.setup_price_pence),
        was_price: penceToInput(pkg.was_price_pence),
        hosting_monthly: penceToInput(pkg.hosting_monthly_pence),
        per_order_fee: penceToInput(pkg.per_order_fee_pence),
        features: pkg.includes ?? [],
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, features: d.features.filter((f) => f.trim() !== '') }));
        form.put(route('admin.catalog.packages.update', pkg.id), { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="panel grid content-start gap-4 p-5">
            <div className="flex items-center justify-between">
                <Input
                    aria-label="Package name"
                    className="max-w-48 font-semibold"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <Active id={`pkg-${pkg.id}-active`} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </div>
            <div className="grid grid-cols-2 gap-3">
                <Money
                    id={`pkg-${pkg.id}-setup`}
                    label="Setup (upfront)"
                    value={form.data.setup_price}
                    onChange={(v) => form.setData('setup_price', v)}
                    error={form.errors.setup_price}
                    hint="Blank shows “Let’s talk”"
                />
                <Money
                    id={`pkg-${pkg.id}-was`}
                    label="Was (crossed out)"
                    value={form.data.was_price}
                    onChange={(v) => form.setData('was_price', v)}
                    error={form.errors.was_price}
                />
                <Money
                    id={`pkg-${pkg.id}-hosting`}
                    label="Hosting per month"
                    value={form.data.hosting_monthly}
                    onChange={(v) => form.setData('hosting_monthly', v)}
                    error={form.errors.hosting_monthly}
                />
                <Money
                    id={`pkg-${pkg.id}-fee`}
                    label="Per order"
                    value={form.data.per_order_fee}
                    onChange={(v) => form.setData('per_order_fee', v)}
                    error={form.errors.per_order_fee}
                />
            </div>
            <Lines id={`pkg-${pkg.id}-includes`} label="What’s included" value={form.data.features} onChange={(v) => form.setData('features', v)} />
            <Button disabled={form.processing || !form.isDirty}>{form.recentlySuccessful ? 'Saved' : 'Save package'}</Button>
        </form>
    );
}

function AddonRow({ addon }: { addon: Addon }) {
    const form = useForm({
        name: addon.name,
        description: addon.description ?? '',
        is_active: addon.is_active,
        price: penceToInput(addon.price_pence),
        billing: addon.billing,
        price_is_from: addon.price_is_from,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('admin.catalog.addons.update', addon.id), { preserveScroll: true });
    };
    return (
        <form
            onSubmit={submit}
            className="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto_auto_auto_auto] items-end gap-3 border-t py-3 first:border-t-0"
        >
            <div className="grid content-start gap-1.5">
                <Label htmlFor={`addon-${addon.id}-name`}>Add-on</Label>
                <Input id={`addon-${addon.id}-name`} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            </div>
            <Money
                id={`addon-${addon.id}-price`}
                label="Price"
                value={form.data.price}
                onChange={(v) => form.setData('price', v)}
                error={form.errors.price}
            />
            <div className="grid content-start gap-1.5">
                <Label htmlFor={`addon-${addon.id}-billing`}>Charged</Label>
                <select
                    id={`addon-${addon.id}-billing`}
                    className="field h-9 w-auto pr-8 text-[13px]"
                    value={form.data.billing}
                    onChange={(e) => form.setData('billing', e.target.value as Addon['billing'])}
                >
                    <option value="one_off">One-off</option>
                    <option value="monthly">Monthly</option>
                </select>
            </div>
            <label className="flex h-9 items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={form.data.price_is_from}
                    onChange={(e) => form.setData('price_is_from', e.target.checked)}
                    className="size-4"
                />
                “From”
            </label>
            <Active id={`addon-${addon.id}-active`} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            <Button size="sm" disabled={form.processing || !form.isDirty}>
                {form.recentlySuccessful ? 'Saved' : 'Save'}
            </Button>
        </form>
    );
}

function NewAddon() {
    const form = useForm({ key: '', name: '', description: '', is_active: true, price: '', billing: 'one_off' as Addon['billing'] });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('admin.catalog.addons.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <form onSubmit={submit} className="grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)_minmax(0,1fr)_auto] items-end gap-3 border-t pt-4">
            <div className="grid content-start gap-1.5">
                <Label htmlFor="new-addon-key">Code</Label>
                <Input id="new-addon-key" placeholder="sms_pack" value={form.data.key} onChange={(e) => form.setData('key', e.target.value)} />
                <InputError message={form.errors.key} />
            </div>
            <div className="grid content-start gap-1.5">
                <Label htmlFor="new-addon-name">Name</Label>
                <Input id="new-addon-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                <InputError message={form.errors.name} />
            </div>
            <Money id="new-addon-price" label="Price" value={form.data.price} onChange={(v) => form.setData('price', v)} error={form.errors.price} />
            <Button variant="outline" disabled={form.processing}>
                Add add-on
            </Button>
        </form>
    );
}

function VatSetting({ value }: { value: boolean }) {
    const form = useForm({ prices_include_vat: value });
    return (
        <label className="flex items-center gap-2 text-sm">
            <input
                type="checkbox"
                className="size-4"
                checked={form.data.prices_include_vat}
                onChange={(e) => {
                    form.setData('prices_include_vat', e.target.checked);
                    form.transform(() => ({ prices_include_vat: e.target.checked }));
                    form.put(route('admin.catalog.settings.update'), { preserveScroll: true });
                }}
            />
            Prices include VAT
        </label>
    );
}

export default function Catalog({ plans, packages, addons, settings, history }: Props) {
    const { flash } = usePage<SharedData>().props;
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Plans & add-ons" />
            <div className="mx-auto flex w-full flex-col gap-8 px-4 pt-7 pb-16 md:px-7">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="font-display text-[26px] leading-8 font-bold">Plans &amp; add-ons</h1>
                        <p className="text-muted-foreground text-sm">
                            Every price on RaffleLabs. Changes show on the pricing page, sign-up and billing straight away. Leave a price blank if it
                            isn’t decided yet.
                        </p>
                    </div>
                    <VatSetting value={settings.prices_include_vat} />
                </div>
                {flash?.success && <div className="rounded-lg border border-green-500/30 bg-green-500/10 px-4 py-2 text-sm">{flash.success}</div>}

                <section className="grid gap-3">
                    <h2 className="font-semibold">Pay-monthly plans</h2>
                    <div className="grid gap-4 lg:grid-cols-3">
                        {plans.map((p) => (
                            <PlanCard key={p.id} plan={p} />
                        ))}
                    </div>
                </section>

                <section className="grid gap-3">
                    <h2 className="font-semibold">Done-for-you builds (paid upfront)</h2>
                    <div className="grid gap-4 lg:grid-cols-3">
                        {packages.map((p) => (
                            <PackageCard key={p.id} pkg={p} />
                        ))}
                    </div>
                </section>

                <section className="panel grid gap-1 p-5">
                    <h2 className="mb-2 font-semibold">Add-ons</h2>
                    {addons.map((a) => (
                        <AddonRow key={a.id} addon={a} />
                    ))}
                    <NewAddon />
                </section>

                <section className="panel p-5">
                    <h2 className="mb-3 font-semibold">Recent price changes</h2>
                    {history.length === 0 && <p className="text-muted-foreground text-sm">No changes yet.</p>}
                    <ul className="grid gap-2 text-sm">
                        {history.map((h) => (
                            <li key={h.id} className="flex flex-wrap gap-x-3">
                                <span className="text-muted-foreground">{new Date(h.created_at).toLocaleString('en-GB')}</span>
                                <span className="font-medium">{h.user?.name ?? 'System'}</span>
                                <span>{h.action.replace('.updated', '')}</span>
                                <span className="text-muted-foreground">
                                    {Object.entries(h.changes ?? {})
                                        .filter(([k]) => k.endsWith('_pence'))
                                        .map(
                                            ([k, v]) =>
                                                `${k.replace('_pence', '').replaceAll('_', ' ')}: ${formatPence(v.from as number | null)} → ${formatPence(v.to as number | null)}`,
                                        )
                                        .join(' · ')}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
