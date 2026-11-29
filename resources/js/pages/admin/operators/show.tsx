import { AreaChart, Sparkline } from '@/components/dash/charts';
import { Page, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import { StatusBadge } from '@/components/status-badge';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowDownRight,
    ArrowUpRight,
    Check,
    Copy,
    ExternalLink,
    Globe,
    LayoutDashboard,
    Loader2,
    Mail,
    Package,
    Receipt,
    ShieldCheck,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface Detail extends Operator {
    company_number: string | null;
    contact_email: string | null;
    legal_name?: string | null;
    created_at: string;
    domains: { id: number; host: string; is_primary: boolean; verified_at: string | null }[];
    users: { id: number; name: string; email: string; pivot: { role: string; created_at?: string } }[];
    addons: { id: number; name: string; pivot: { price_pence_at_purchase: number | null; created_at?: string } }[];
}
type Kpi = {
    key: string;
    label: string;
    value: number;
    money: boolean;
    note: string;
    trend: 'up' | 'down' | 'flat';
    change?: number | null;
    spark: number[];
};
interface Stats {
    kpis: Kpi[];
    series: { label: string; pence: number }[];
    recent: { reference: string; total_pence: number; fee_pence: number; charged_at: string }[];
}

const STATUSES: { value: Operator['status']; label: string; note: string }[] = [
    { value: 'onboarding', label: 'Onboarding', note: 'Still being set up.' },
    { value: 'live', label: 'Live', note: 'Open for business.' },
    { value: 'paused', label: 'Paused', note: 'The site is offline for now.' },
    { value: 'suspended', label: 'Suspended', note: 'The site is offline until you change this.' },
];

const when = (iso: string) =>
    new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/London' });
const day = (iso: string) =>
    new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Europe/London' });

function CopyText({ text }: { text: string }) {
    const [done, setDone] = useState(false);
    return (
        <button
            type="button"
            className="text-subtle hover:text-foreground grid size-6 place-items-center rounded"
            aria-label={`Copy ${text}`}
            onClick={() => {
                void navigator.clipboard?.writeText(text);
                setDone(true);
                window.setTimeout(() => setDone(false), 1400);
            }}
        >
            {done ? <Check className="size-3.5 text-[#4ade80]" /> : <Copy className="size-3.5" />}
        </button>
    );
}

function KpiCard({ k }: { k: Kpi }) {
    const Arrow = k.trend === 'down' ? ArrowDownRight : ArrowUpRight;
    return (
        <div className="panel flex flex-col gap-2 p-[18px]">
            <div className="flex items-start justify-between gap-3">
                <span className="text-muted-foreground text-[13px]">{k.label}</span>
                {k.spark.length > 1 && k.spark.some((v) => v > 0) && <Sparkline points={k.spark} tone={k.trend} className="h-6 w-20" />}
            </div>
            <span className="font-display text-[28px] leading-8 font-bold tabular-nums">
                {k.money ? formatPence(k.value) : k.value.toLocaleString('en-GB')}
            </span>
            <span
                className={cn(
                    'flex items-center gap-1 text-xs',
                    k.change != null ? (k.trend === 'down' ? 'text-[#f87171]' : 'text-[#4ade80]') : 'text-subtle',
                )}
            >
                {k.change != null && <Arrow className="size-3.5" />}
                {k.note}
            </span>
        </div>
    );
}

export default function OperatorShow({
    operator,
    freeHost,
    siteUrl,
    brand,
    stats,
    monthlyPence,
    plans,
}: {
    operator: Detail;
    freeHost: string;
    siteUrl: string;
    brand: { colour: string; logo: string | null };
    stats: Stats;
    monthlyPence: number | null;
    plans: { id: number; name: string }[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'RaffleLabs', href: '/admin' },
        { title: 'Operators', href: '/admin/operators' },
        { title: operator.name, href: `/admin/operators/${operator.slug}` },
    ];
    const form = useForm({ status: operator.status, billing_model: operator.billing_model ?? 'monthly', plan_id: operator.plan?.id ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(route('admin.operators.update', operator.slug), { preserveScroll: true });
    };
    const owner = operator.users.find((u) => u.pivot.role === 'owner');
    const hasSales = stats.series.some((p) => p.pence > 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={operator.name} />
            <Page>
                {/* ---------- Header ---------- */}
                <div className="panel relative overflow-hidden p-5 md:p-6">
                    <div
                        className="pointer-events-none absolute inset-0 opacity-60"
                        style={{ background: `radial-gradient(600px 220px at 0% 0%, ${brand.colour}33, transparent 70%)` }}
                    />
                    <div className="relative flex flex-wrap items-center gap-4">
                        <span
                            className="grid size-16 flex-none place-items-center overflow-hidden rounded-2xl border border-white/10 text-2xl font-bold text-white"
                            style={{ background: brand.logo ? '#0b0c0e' : brand.colour }}
                        >
                            {brand.logo ? <img src={brand.logo} alt="" className="max-h-12 max-w-12 object-contain" /> : operator.name.charAt(0)}
                        </span>
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2.5">
                                <h1 className="font-display text-[26px] leading-8 font-bold">{operator.name}</h1>
                                <StatusBadge status={operator.status} />
                            </div>
                            <div className="text-muted-foreground mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]">
                                <span className="flex items-center gap-1.5">
                                    <Globe className="size-3.5" />
                                    <a href={siteUrl} target="_blank" rel="noreferrer" className="hover:text-foreground">
                                        {new URL(siteUrl).host}
                                    </a>
                                </span>
                                <span className="flex items-center gap-1.5">
                                    <Package className="size-3.5" />
                                    {operator.billing_model === 'done_for_you'
                                        ? (operator.package?.name ?? 'Done for you')
                                        : (operator.plan?.name ?? 'No plan')}
                                    {monthlyPence != null && <span className="text-subtle">· {formatPence(monthlyPence)}/month</span>}
                                </span>
                                <span>Joined {day(operator.created_at)}</span>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <a href={siteUrl} target="_blank" rel="noreferrer" className="btn btn-sm">
                                <ExternalLink className="size-3.5" /> Visit site
                            </a>
                            <Link href={`/sites/${operator.slug}`} className="btn btn-sm btn-primary">
                                <LayoutDashboard className="size-3.5" /> Open site admin
                            </Link>
                        </div>
                    </div>
                </div>
                <Flash />

                {/* ---------- Numbers ---------- */}
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {stats.kpis.map((k) => (
                        <KpiCard key={k.key} k={k} />
                    ))}
                </div>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(300px,1fr)]">
                    <div className="grid gap-6">
                        <Panel title="Ticket sales" sub="Paid orders through this site, last 30 days">
                            {hasSales ? (
                                <AreaChart data={stats.series} height={200} />
                            ) : (
                                <div className="grid h-[200px] place-items-center text-center">
                                    <div>
                                        <p className="text-sm font-medium">No sales in the last 30 days</p>
                                        <p className="text-subtle mt-1 text-xs">Takings show here as soon as orders are paid.</p>
                                    </div>
                                </div>
                            )}
                        </Panel>

                        <Panel title="Latest orders" sub="What RaffleLabs charged on each" flush>
                            {stats.recent.length === 0 ? (
                                <p className="text-subtle px-[18px] py-6 text-sm">No paid orders yet.</p>
                            ) : (
                                <table className="tbl">
                                    <thead>
                                        <tr>
                                            <th>Order</th>
                                            <th>When</th>
                                            <th className="text-right">Total</th>
                                            <th className="text-right">Our fee</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {stats.recent.map((r) => (
                                            <tr key={r.reference}>
                                                <td className="font-mono text-[12.5px]">{r.reference}</td>
                                                <td className="text-muted-foreground">{when(r.charged_at)}</td>
                                                <td className="text-right tabular-nums">{formatPence(r.total_pence)}</td>
                                                <td className="text-right tabular-nums">{formatPence(r.fee_pence)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </Panel>

                        <Panel title="Team" sub={`${operator.users.length} ${operator.users.length === 1 ? 'person' : 'people'} with access`} flush>
                            <ul className="divide-y divide-white/[.05]">
                                {operator.users.map((u) => (
                                    <li key={u.id} className="flex items-center gap-3 px-[18px] py-3">
                                        <span className="grid size-8 flex-none place-items-center rounded-full bg-white/[.06] text-xs font-semibold">
                                            {u.name
                                                .split(' ')
                                                .map((p) => p.charAt(0))
                                                .slice(0, 2)
                                                .join('')}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-medium">{u.name}</span>
                                            <span className="text-subtle flex items-center gap-1 truncate text-xs">
                                                {u.email}
                                                <CopyText text={u.email} />
                                            </span>
                                        </span>
                                        <span className={cn('pill capitalize', u.pivot.role === 'owner' && 'text-accent-ink')}>{u.pivot.role}</span>
                                    </li>
                                ))}
                                {operator.users.length === 0 && <li className="text-subtle px-[18px] py-6 text-sm">Nobody yet.</li>}
                            </ul>
                        </Panel>
                    </div>

                    {/* ---------- Side ---------- */}
                    <div className="grid gap-6">
                        <form onSubmit={submit}>
                            <Panel
                                title="Account"
                                actions={
                                    <button className="btn btn-sm btn-primary" disabled={form.processing || !form.isDirty}>
                                        {form.processing && <Loader2 className="size-3.5 animate-spin" />} Save
                                    </button>
                                }
                            >
                                <div className="grid gap-4">
                                    <fieldset className="grid gap-1.5">
                                        <legend className="mb-1.5 text-[13px] font-medium">Status</legend>
                                        {STATUSES.map((s) => (
                                            <label
                                                key={s.value}
                                                className={cn(
                                                    'flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5 transition-colors',
                                                    form.data.status === s.value
                                                        ? 'border-primary/50 bg-primary/[.05]'
                                                        : 'border-white/[.07] hover:border-white/15',
                                                    s.value === 'suspended' &&
                                                        form.data.status === s.value &&
                                                        'border-[#f87171]/50 bg-[#f87171]/[.06]',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name="status"
                                                    value={s.value}
                                                    checked={form.data.status === s.value}
                                                    onChange={() => form.setData('status', s.value)}
                                                    className="accent-primary mt-1"
                                                />
                                                <span>
                                                    <span className="block text-[13px] font-semibold">{s.label}</span>
                                                    <span className="text-subtle block text-xs">{s.note}</span>
                                                </span>
                                            </label>
                                        ))}
                                    </fieldset>
                                    <div className="grid gap-1.5">
                                        <label htmlFor="billing" className="text-[13px] font-medium">
                                            Billing
                                        </label>
                                        <select
                                            id="billing"
                                            className="field"
                                            value={form.data.billing_model}
                                            onChange={(e) => form.setData('billing_model', e.target.value as 'monthly' | 'done_for_you')}
                                        >
                                            <option value="monthly">Pay monthly</option>
                                            <option value="done_for_you">Done for you (paid upfront)</option>
                                        </select>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <label htmlFor="plan" className="text-[13px] font-medium">
                                            Plan
                                        </label>
                                        <select
                                            id="plan"
                                            className="field"
                                            value={form.data.plan_id}
                                            onChange={(e) => form.setData('plan_id', e.target.value === '' ? '' : Number(e.target.value))}
                                        >
                                            <option value="">No plan</option>
                                            {plans.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>
                            </Panel>
                        </form>

                        <Panel title="Addresses" sub="Where the storefront is served">
                            <ul className="grid gap-2">
                                <li className="flex items-center gap-2 rounded-lg border border-white/[.07] px-3 py-2">
                                    <Globe className="text-subtle size-4 flex-none" />
                                    <a
                                        href={`https://${freeHost}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="min-w-0 flex-1 truncate text-[13px] hover:underline"
                                    >
                                        {freeHost}
                                    </a>
                                    <span className="pill">Free</span>
                                </li>
                                {operator.domains.map((d) => (
                                    <li key={d.id} className="flex items-center gap-2 rounded-lg border border-white/[.07] px-3 py-2">
                                        <ShieldCheck className={cn('size-4 flex-none', d.verified_at ? 'text-[#4ade80]' : 'text-[#fbbf24]')} />
                                        <span className="min-w-0 flex-1 truncate text-[13px]">{d.host}</span>
                                        {d.is_primary && <span className="pill">Primary</span>}
                                        <span className={cn('pill', d.verified_at ? 'text-[#4ade80]' : 'text-[#fbbf24]')}>
                                            {d.verified_at ? 'Verified' : 'Waiting'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>

                        <Panel title="Business">
                            <dl className="grid gap-3 text-[13px]">
                                {[
                                    ['Owner', owner ? owner.name : '—'],
                                    ['Contact email', operator.contact_email ?? owner?.email ?? '—'],
                                    ['Company number', operator.company_number ?? '—'],
                                    ['Site ID', operator.slug],
                                ].map(([k, v]) => (
                                    <div key={k} className="flex items-center justify-between gap-3">
                                        <dt className="text-subtle">{k}</dt>
                                        <dd className="flex min-w-0 items-center gap-1 truncate text-right font-medium">
                                            {k === 'Contact email' && v !== '—' ? (
                                                <a href={`mailto:${v}`} className="flex items-center gap-1.5 truncate hover:underline">
                                                    <Mail className="size-3.5 flex-none" />
                                                    {v}
                                                </a>
                                            ) : (
                                                <span className={cn(k === 'Site ID' && 'font-mono text-xs')}>{v}</span>
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </Panel>

                        <Panel title="Add-ons bought" actions={<Receipt className="text-subtle size-4" />}>
                            {operator.addons.length === 0 ? (
                                <p className="text-subtle text-[13px]">None yet.</p>
                            ) : (
                                <ul className="grid gap-2.5">
                                    {operator.addons.map((a) => (
                                        <li key={a.id} className="flex items-center justify-between gap-3 text-[13px]">
                                            <span>{a.name}</span>
                                            <span className="font-medium tabular-nums">{formatPence(a.pivot.price_pence_at_purchase, 'Quoted')}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>
                </div>
            </Page>
        </AppLayout>
    );
}
