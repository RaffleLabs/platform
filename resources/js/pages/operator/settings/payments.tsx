import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    provider: 'test' | 'cashflows';
    cashflows: { configuration_id: string; environment: 'integration' | 'production'; has_api_key: boolean };
    webhookUrl: string;
}

export default function PaymentSettings({ provider, cashflows, webhookUrl }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ provider, configuration_id: cashflows.configuration_id, api_key: '', environment: cashflows.environment });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/settings/payments`, { preserveScroll: true, onSuccess: () => form.setData('api_key', '') });
    };
    const option = (value: 'test' | 'cashflows', title: string, body: string) => (
        <label
            className={cn(
                'grid cursor-pointer gap-1 rounded-xl border p-4',
                form.data.provider === value && 'border-foreground ring-foreground/10 ring-4',
            )}
        >
            <span className="flex items-center gap-2 font-medium">
                <input
                    type="radio"
                    name="provider"
                    value={value}
                    checked={form.data.provider === value}
                    onChange={() => form.setData('provider', value)}
                />
                {title}
            </span>
            <span className="text-muted-foreground text-sm">{body}</span>
        </label>
    );
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Payments', href: `${base}/settings/payments` },
            ]}
        >
            <Head title="Payments" />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Payments</h1>
                    <p className="text-muted-foreground text-sm">How customers pay on your site.</p>
                </div>
                <SettingsTabs />
                <Flash />
                <div className="grid gap-3 sm:grid-cols-2">
                    {option('test', 'Test checkout', 'Try your site end to end. Customers see a test payment page and no money is taken.')}
                    {option('cashflows', 'Cashflows', 'Take real card payments into your own Cashflows account (Apple Pay and Google Pay included).')}
                </div>
                {form.data.provider === 'cashflows' && (
                    <section className="panel grid gap-4 p-5">
                        <p className="text-muted-foreground text-sm">Find these in the Cashflows Portal under Configuration → API Data.</p>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="configuration_id">Configuration ID</Label>
                            <Input
                                id="configuration_id"
                                value={form.data.configuration_id}
                                onChange={(e) => form.setData('configuration_id', e.target.value)}
                            />
                            <InputError message={form.errors.configuration_id} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="api_key">API key</Label>
                            <Input
                                id="api_key"
                                type="password"
                                autoComplete="off"
                                placeholder={cashflows.has_api_key ? 'Saved. Enter a new key to replace it.' : ''}
                                value={form.data.api_key}
                                onChange={(e) => form.setData('api_key', e.target.value)}
                            />
                            <InputError message={form.errors.api_key} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="environment">Account</Label>
                            <select
                                id="environment"
                                className="field h-9 w-auto pr-8 text-[13px]"
                                value={form.data.environment}
                                onChange={(e) => form.setData('environment', e.target.value as Props['cashflows']['environment'])}
                            >
                                <option value="integration">Cashflows test account (integration)</option>
                                <option value="production">Live: take real payments</option>
                            </select>
                        </div>
                        <div className="bg-muted rounded-lg p-3 text-sm">
                            <p className="font-medium">Payment notifications</p>
                            <p className="text-muted-foreground">Ask Cashflows to send payment status notifications to:</p>
                            <p className="mt-1 font-mono text-xs break-all">{webhookUrl}</p>
                        </div>
                    </section>
                )}
                <Button className="self-start" disabled={form.processing}>
                    Save
                </Button>
            </form>
        </AppLayout>
    );
}
