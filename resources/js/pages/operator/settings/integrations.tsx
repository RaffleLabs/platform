import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    klaviyo: { connected: boolean; list: string };
    mailchimp: { connected: boolean; list: string };
    events: Record<string, string>;
    webhooks: {
        id: number;
        url: string;
        events: string[];
        is_active: boolean;
        last_success_at: string | null;
        last_failure_at: string | null;
        last_error: string | null;
    }[];
    newSecret: string | null;
}

const services = {
    klaviyo: {
        name: 'Klaviyo',
        key: 'Private API key',
        list: 'List ID',
        where: 'In Klaviyo: Settings → API keys → Create private key (with Lists, Profiles, Subscriptions and Events full access). The list ID is in the list’s settings.',
        extra: 'Customers are added, opted-in customers are subscribed, and every paid order is sent as a “Placed Order” event for your flows.',
    },
    mailchimp: {
        name: 'Mailchimp',
        key: 'API key',
        list: 'Audience ID',
        where: 'In Mailchimp: Profile → Extras → API keys. The audience ID is under Audience → Settings → Audience name and defaults.',
        extra: 'Opted-in customers are subscribed to your audience, and unsubscribed if they opt out, take a break or close their account.',
    },
} as const;

function Connect({ service, state, base }: { service: keyof typeof services; state: { connected: boolean; list: string }; base: string }) {
    const s = services[service];
    const form = useForm({ service, key: '', list: state.list });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/settings/integrations`, { preserveScroll: true, onSuccess: () => form.reset('key') });
    };

    return (
        <section className="panel grid gap-3 p-5">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold">{s.name}</h2>
                    <p className="text-muted-foreground text-sm">{s.extra}</p>
                </div>
                {state.connected && <span className="pill pill-green">Connected</span>}
            </div>
            {state.connected ? (
                <div className="flex items-center justify-between gap-3 text-sm">
                    <span className="text-muted-foreground">
                        {s.list}: <span className="font-mono">{state.list}</span>
                    </span>
                    <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={() =>
                            confirm(`Disconnect ${s.name}?`) &&
                            router.delete(`${base}/settings/integrations`, { data: { service }, preserveScroll: true })
                        }
                    >
                        Disconnect
                    </button>
                </div>
            ) : (
                <form onSubmit={submit} className="grid gap-3 md:grid-cols-[2fr_1fr_auto] md:items-end">
                    <label className="grid gap-1.5 text-sm">
                        <span className="font-medium">{s.key}</span>
                        <input
                            className="field font-mono"
                            type="password"
                            autoComplete="off"
                            value={form.data.key}
                            onChange={(e) => form.setData('key', e.target.value)}
                        />
                    </label>
                    <label className="grid gap-1.5 text-sm">
                        <span className="font-medium">{s.list}</span>
                        <input className="field font-mono" value={form.data.list} onChange={(e) => form.setData('list', e.target.value)} />
                    </label>
                    <button className="btn btn-primary" disabled={form.processing}>
                        Connect
                    </button>
                    {form.errors.key && <p className="text-xs text-[#f87171] md:col-span-3">{form.errors.key}</p>}
                    <p className="text-subtle text-xs md:col-span-3">{s.where}</p>
                </form>
            )}
        </section>
    );
}

export default function Integrations({ klaviyo, mailchimp, events, webhooks, newSecret }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const hook = useForm({ url: '', events: Object.keys(events) });
    const errors = hook.errors as Record<string, string>;
    const addHook = (e: FormEvent) => {
        e.preventDefault();
        hook.post(`${base}/settings/webhooks`, { preserveScroll: true, onSuccess: () => hook.reset('url') });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Integrations', href: `${base}/settings/integrations` },
            ]}
        >
            <Head title="Integrations" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Integrations</h1>
                    <p className="text-muted-foreground text-sm">Connect your email marketing tool, or send events to your own systems.</p>
                </div>
                <SettingsTabs />
                <Flash />
                <Connect service="klaviyo" state={klaviyo} base={base} />
                <Connect service="mailchimp" state={mailchimp} base={base} />

                <section className="panel grid gap-4 p-5">
                    <div>
                        <h2 className="font-semibold">Webhooks</h2>
                        <p className="text-muted-foreground text-sm">
                            We POST each event as JSON to your address, for Zapier, Make, a CRM or your own code. Every request carries an
                            X-RaffleLabs-Signature header: sha256= followed by the HMAC-SHA256 of the body with your signing secret.
                        </p>
                    </div>
                    {newSecret && (
                        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm">
                            Signing secret (shown once): <span className="font-mono break-all select-all">{newSecret}</span>
                        </div>
                    )}
                    {webhooks.length > 0 && (
                        <ul className="grid gap-2 text-sm">
                            {webhooks.map((w) => (
                                <li key={w.id} className="flex flex-wrap items-start justify-between gap-3 rounded-lg border p-3">
                                    <div className="min-w-0">
                                        <div className="truncate font-mono text-xs">{w.url}</div>
                                        <div className="text-subtle text-xs">{w.events.join(', ')}</div>
                                        <div className="text-xs">
                                            {w.last_failure_at && (!w.last_success_at || w.last_failure_at > w.last_success_at) ? (
                                                <span className="text-[#f87171]">
                                                    Failing since {formatDateTime(w.last_failure_at)}: {w.last_error}
                                                </span>
                                            ) : w.last_success_at ? (
                                                <span className="text-[#4ade80]">Last delivered {formatDateTime(w.last_success_at)}</span>
                                            ) : (
                                                <span className="text-subtle">Nothing sent yet</span>
                                            )}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        className="btn btn-ghost"
                                        onClick={() =>
                                            confirm('Remove this webhook?') &&
                                            router.delete(`${base}/settings/webhooks/${w.id}`, { preserveScroll: true })
                                        }
                                    >
                                        Remove
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <form onSubmit={addHook} className="grid gap-3">
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Address</span>
                            <input
                                className="field font-mono"
                                placeholder="https://hooks.zapier.com/…"
                                value={hook.data.url}
                                onChange={(e) => hook.setData('url', e.target.value)}
                            />
                            {errors.url && <span className="text-xs text-[#f87171]">{errors.url}</span>}
                        </label>
                        <fieldset className="grid gap-1.5 text-sm">
                            <legend className="mb-1 font-medium">Send</legend>
                            {Object.entries(events).map(([k, v]) => (
                                <label key={k} className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={hook.data.events.includes(k)}
                                        onChange={(e) =>
                                            hook.setData(
                                                'events',
                                                e.target.checked ? [...hook.data.events, k] : hook.data.events.filter((x) => x !== k),
                                            )
                                        }
                                    />
                                    <span className="font-mono text-xs">{k}</span> <span className="text-muted-foreground">{v}</span>
                                </label>
                            ))}
                        </fieldset>
                        <button className="btn self-start" disabled={hook.processing}>
                            Add webhook
                        </button>
                    </form>
                </section>
            </div>
        </AppLayout>
    );
}
