import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatPence } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';

type Provider = 'test' | 'cashflows' | 'dna';

interface Props {
    provider: Provider;
    settings: {
        environment: 'integration' | 'production';
        checkout: 'embedded' | 'hosted';
        card_rules: boolean;
        configuration_id: string;
        has_api_key: boolean;
        client_id: string;
        terminal_id: string;
        has_client_secret: boolean;
    };
    webhookUrl: string;
    dnaCallbackUrl: string;
    creditLimit: number;
}

export default function PaymentSettings({ provider, settings, webhookUrl, dnaCallbackUrl, creditLimit }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({
        provider,
        environment: settings.environment,
        checkout: settings.checkout,
        card_rules: settings.card_rules,
        configuration_id: settings.configuration_id,
        api_key: '',
        client_id: settings.client_id,
        terminal_id: settings.terminal_id,
        client_secret: '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/settings/payments`, {
            preserveScroll: true,
            onSuccess: () => {
                form.setData('api_key', '');
                form.setData('client_secret', '');
            },
        });
    };
    const option = (value: Provider, title: string, body: string) => (
        <label
            className={cn(
                'grid cursor-pointer content-start gap-1 rounded-xl border p-4',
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
    const field = (id: keyof typeof form.data, label: string, input: ReactNode) => (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {input}
            <InputError message={form.errors[id]} />
        </div>
    );
    const text = (id: 'configuration_id' | 'client_id' | 'terminal_id') => (
        <Input id={id} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} />
    );
    const secret = (id: 'api_key' | 'client_secret', saved: boolean) => (
        <Input
            id={id}
            type="password"
            autoComplete="off"
            placeholder={saved ? 'Saved. Enter a new one to replace it.' : ''}
            value={form.data[id]}
            onChange={(e) => form.setData(id, e.target.value)}
        />
    );
    const environment = (name: string) =>
        field(
            'environment',
            'Account',
            <select
                id="environment"
                className="field h-9 w-auto pr-8 text-[13px]"
                value={form.data.environment}
                onChange={(e) => form.setData('environment', e.target.value as Props['settings']['environment'])}
            >
                <option value="integration">{name} test account</option>
                <option value="production">Live: take real payments</option>
            </select>,
        );
    const url = (title: string, body: string, value: string) => (
        <div className="bg-muted rounded-lg p-3 text-sm">
            <p className="font-medium">{title}</p>
            <p className="text-muted-foreground">{body}</p>
            <p className="mt-1 font-mono text-xs break-all">{value}</p>
        </div>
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
                <div className="grid gap-3 sm:grid-cols-3">
                    {option('test', 'Test checkout', 'Try your site end to end. No money is taken.')}
                    {option('cashflows', 'Cashflows', 'Real card payments into your own Cashflows account, with Apple Pay and Google Pay.')}
                    {option('dna', 'DNA Payments', 'Real card payments into your own DNA Payments account.')}
                </div>

                {form.data.provider === 'cashflows' && (
                    <section className="panel grid gap-4 p-5">
                        <p className="text-muted-foreground text-sm">Find these in the Cashflows Portal under Configuration → API Data.</p>
                        {field('configuration_id', 'Configuration ID', text('configuration_id'))}
                        {field('api_key', 'API key', secret('api_key', settings.has_api_key))}
                        {environment('Cashflows')}
                        {field(
                            'checkout',
                            'Payment page',
                            <select
                                id="checkout"
                                className="field h-9 w-auto pr-8 text-[13px]"
                                value={form.data.checkout}
                                onChange={(e) => form.setData('checkout', e.target.value as Props['settings']['checkout'])}
                            >
                                <option value="embedded">On your site (recommended)</option>
                                <option value="hosted">Cashflows’ payment page</option>
                            </select>,
                        )}
                        {form.data.card_rules && (
                            <p className="text-muted-foreground text-sm">
                                For the credit card rules, turn <b>Auto Capture</b> off in the Cashflows Portal (Configuration → Payment Methods →
                                Card). We then check each card before taking the money, so a refused credit card is never charged.
                            </p>
                        )}
                        {url('Payment notifications', 'Ask Cashflows to send payment status notifications to:', webhookUrl)}
                    </section>
                )}

                {form.data.provider === 'dna' && (
                    <section className="panel grid gap-4 p-5">
                        <p className="text-muted-foreground text-sm">DNA Payments sends you these when your account is set up.</p>
                        {field('client_id', 'Client ID', text('client_id'))}
                        {field('client_secret', 'Client secret', secret('client_secret', settings.has_client_secret))}
                        {field('terminal_id', 'Terminal ID', text('terminal_id'))}
                        {environment('DNA')}
                        {url('Payment results', 'Customers pay in DNA’s window on your site. DNA sends each result to:', dnaCallbackUrl)}
                    </section>
                )}

                <section className="panel grid gap-2 p-5">
                    <label className="flex items-start gap-3">
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={form.data.card_rules}
                            onChange={(e) => form.setData('card_rules', e.target.checked)}
                        />
                        <span className="grid gap-1">
                            <span className="font-medium">Follow the credit card rules in the prize draw code</span>
                            <span className="text-muted-foreground text-sm">
                                No credit cards on competitions with instant wins, and no more than {formatPence(creditLimit)} a month by credit card
                                per customer, as the government’s Voluntary Code of Good Practice for Prize Draw Operators asks. A refused card is
                                cancelled before any money is taken.
                            </span>
                        </span>
                    </label>
                </section>

                <Button className="self-start" disabled={form.processing}>
                    Save
                </Button>
            </form>
        </AppLayout>
    );
}
