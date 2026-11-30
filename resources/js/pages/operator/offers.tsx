import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Code {
    id: number;
    code: string;
    description: string | null;
    label: string;
    min_spend_pence: number;
    max_uses: number | null;
    uses: number;
    once_per_customer: boolean;
    is_active: boolean;
    competition: string | null;
    starts_at: string | null;
    ends_at: string | null;
    discounted_pence: number;
}

interface Props {
    codes: Code[];
    competitions: { id: number; title: string }[];
    referralReward: string;
}

export default function Offers({ codes, competitions, referralReward }: Props) {
    const { site, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const base = `/sites/${site!.slug}`;
    const form = useForm({
        code: '',
        description: '',
        type: 'percent',
        value: '',
        min_spend: '',
        max_uses: '',
        once_per_customer: true as boolean,
        competition_id: '',
        starts_at: '',
        ends_at: '',
    });
    const referral = useForm({ reward: referralReward });
    const create = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/offers/codes`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const select = 'border-input bg-background h-9 w-full rounded-md border px-2 text-sm';
    return (
        <AppLayout
            breadcrumbs={[
                { title: site!.name, href: base },
                { title: 'Promotions', href: `${base}/offers` },
            ]}
        >
            <Head title="Promotions" />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Promotions</h1>
                    <p className="text-muted-foreground text-sm">
                        Discount codes and refer a friend. Sale prices and multi-buy bundles are set on each competition.
                    </p>
                </div>
                <Flash />
                <InputError message={errors?.code} />
                <section className="panel overflow-x-auto">
                    <table className="tbl w-full">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Offer</th>
                                <th>Used</th>
                                <th>Given away</th>
                                <th className="p-3">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {codes.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="text-muted-foreground p-6 text-center">
                                        No codes yet.
                                    </td>
                                </tr>
                            )}
                            {codes.map((c) => (
                                <tr key={c.id} className="border-t align-top">
                                    <td>
                                        <span className="font-mono font-semibold">{c.code}</span>{' '}
                                        {!c.is_active && <Badge variant="secondary">Off</Badge>}
                                        {c.description && <span className="text-muted-foreground block text-xs">{c.description}</span>}
                                    </td>
                                    <td>
                                        {c.label}
                                        <span className="text-muted-foreground block text-xs">
                                            {[
                                                c.competition && `on ${c.competition}`,
                                                c.min_spend_pence > 0 && `min spend ${formatPence(c.min_spend_pence)}`,
                                                c.once_per_customer && 'once each',
                                                c.ends_at && `ends ${formatDate(c.ends_at)}`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </td>
                                    <td className="tabular-nums">
                                        {c.uses}
                                        {c.max_uses ? ` / ${c.max_uses}` : ''}
                                    </td>
                                    <td className="tabular-nums">{formatPence(c.discounted_pence)}</td>
                                    <td className="text-right whitespace-nowrap">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => router.post(`${base}/offers/codes/${c.id}/toggle`, {}, { preserveScroll: true })}
                                        >
                                            {c.is_active ? 'Turn off' : 'Turn on'}
                                        </Button>
                                        {c.uses === 0 && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    confirm(`Delete ${c.code}?`) &&
                                                    router.delete(`${base}/offers/codes/${c.id}`, { preserveScroll: true })
                                                }
                                            >
                                                Delete
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <form onSubmit={create} className="panel grid gap-4 p-5 md:grid-cols-3">
                    <h2 className="font-semibold md:col-span-3">New discount code</h2>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="code">Code</Label>
                        <Input
                            id="code"
                            className="font-mono uppercase"
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                            placeholder="WELCOME10"
                        />
                        <InputError message={form.errors.code} />
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="type">Discount</Label>
                        <div className="flex gap-2">
                            <select
                                id="type"
                                aria-label="Type"
                                className={select}
                                value={form.data.type}
                                onChange={(e) => form.setData('type', e.target.value)}
                            >
                                <option value="percent">% off</option>
                                <option value="fixed">£ off</option>
                            </select>
                            <Input
                                aria-label="Amount"
                                inputMode="decimal"
                                value={form.data.value}
                                onChange={(e) => form.setData('value', e.target.value)}
                                placeholder={form.data.type === 'percent' ? '10' : '5'}
                            />
                        </div>
                        <InputError message={form.errors.value} />
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="competition_id">Only for</Label>
                        <select
                            id="competition_id"
                            className={select}
                            value={form.data.competition_id}
                            onChange={(e) => form.setData('competition_id', e.target.value)}
                        >
                            <option value="">Any competition</option>
                            {competitions.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.title}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="min_spend">Minimum spend (£)</Label>
                        <Input
                            id="min_spend"
                            inputMode="decimal"
                            value={form.data.min_spend}
                            onChange={(e) => form.setData('min_spend', e.target.value)}
                        />
                        <InputError message={form.errors.min_spend} />
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="max_uses">Total uses</Label>
                        <Input
                            id="max_uses"
                            type="number"
                            min={1}
                            value={form.data.max_uses}
                            onChange={(e) => form.setData('max_uses', e.target.value)}
                            placeholder="Unlimited"
                        />
                    </div>
                    <div className="grid content-start gap-1.5">
                        <Label htmlFor="ends_at">Ends</Label>
                        <Input
                            id="ends_at"
                            type="datetime-local"
                            value={form.data.ends_at}
                            onChange={(e) => form.setData('ends_at', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-1.5 md:col-span-2">
                        <Label htmlFor="description">Note (just for you)</Label>
                        <Input
                            id="description"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            placeholder="Instagram giveaway, March"
                        />
                    </div>
                    <label className="flex items-center gap-2 self-end text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.once_per_customer}
                            onChange={(e) => form.setData('once_per_customer', e.target.checked)}
                        />
                        Once per customer
                    </label>
                    <Button className="justify-self-start" disabled={form.processing}>
                        Create code
                    </Button>
                </form>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        referral.put(`${base}/offers/referrals`, { preserveScroll: true });
                    }}
                    className="panel grid gap-3 p-5"
                >
                    <h2 className="font-semibold">Refer a friend</h2>
                    <p className="text-muted-foreground text-sm">
                        Customers get a link in their account. When a friend signs up with it and their first order completes, the customer gets this
                        much site credit. Leave blank to turn it off.
                    </p>
                    <div className="flex max-w-xs items-center gap-2">
                        <span className="text-muted-foreground">£</span>
                        <Input
                            aria-label="Reward"
                            inputMode="decimal"
                            value={referral.data.reward}
                            onChange={(e) => referral.setData('reward', e.target.value)}
                            placeholder="5"
                        />
                        <Button disabled={referral.processing || !referral.isDirty}>Save</Button>
                    </div>
                    <InputError message={referral.errors.reward} />
                </form>
            </div>
        </AppLayout>
    );
}
