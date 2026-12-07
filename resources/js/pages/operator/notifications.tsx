import { Field } from '@/components/dash/fields';
import { Page, PageHeader, Panel } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    configured: boolean;
    subscribers: number;
    lastSent: string | null;
    siteUrl: string;
}

export default function Notifications({ configured, subscribers, lastSent, siteUrl }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ title: '', body: '', path: '/competitions' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (confirm(`Send this to ${subscribers.toLocaleString('en-GB')} devices now?`)) {
            form.post(`${base}/notifications`, { preserveScroll: true, onSuccess: () => form.reset('title', 'body') });
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Notifications', href: `${base}/notifications` },
            ]}
        >
            <Head title="Notifications" />
            <Page width="narrow">
                <PageHeader
                    title="Notifications"
                    sub="Your site installs like an app. Customers who turn on notifications get one on their phone when they win, when a draw happens, and when you send one here."
                />
                <Flash />
                <div className="grid grid-cols-2 gap-4">
                    <div className="panel p-[18px]">
                        <div className="text-muted-foreground text-[13px]">Devices with notifications on</div>
                        <div className="font-display mt-2 text-[28px] font-bold tabular-nums">{subscribers.toLocaleString('en-GB')}</div>
                    </div>
                    <div className="panel p-[18px]">
                        <div className="text-muted-foreground text-[13px]">Last sent</div>
                        <div className="mt-2 text-[15px] font-semibold">{lastSent ? formatDateTime(lastSent) : 'Not yet'}</div>
                    </div>
                </div>
                {!configured ? (
                    <Panel title="Not switched on yet">
                        <p className="text-muted-foreground text-[13px]">
                            Notifications are being set up for the platform. This page will work once they are.
                        </p>
                    </Panel>
                ) : (
                    <Panel title="Send a notification" sub="One every 3 hours at most, so people keep them on">
                        <form onSubmit={submit} className="grid gap-4">
                            <Field label="Title" htmlFor="push-title" error={form.errors.title}>
                                <input
                                    id="push-title"
                                    className="field"
                                    maxLength={60}
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    placeholder="Last hour to win the Golf R!"
                                />
                            </Field>
                            <Field label="Message" htmlFor="push-body" error={form.errors.body}>
                                <textarea
                                    id="push-body"
                                    rows={2}
                                    className="field"
                                    maxLength={160}
                                    value={form.data.body}
                                    onChange={(e) => form.setData('body', e.target.value)}
                                    placeholder="Tickets from 49p. The draw is live on Facebook at 8pm."
                                />
                            </Field>
                            <Field label="Opens" htmlFor="push-path" error={form.errors.path} hint={`${siteUrl}${form.data.path}`}>
                                <input
                                    id="push-path"
                                    className="field font-mono"
                                    value={form.data.path}
                                    onChange={(e) => form.setData('path', e.target.value)}
                                />
                            </Field>
                            <div className="flex items-center gap-4">
                                <button className="btn btn-primary" disabled={form.processing || subscribers === 0}>
                                    Send now
                                </button>
                                <div className="border-border flex max-w-xs items-start gap-3 rounded-xl border p-3 text-[12px]">
                                    <div className="bg-primary/20 size-8 flex-none rounded-lg" />
                                    <div>
                                        <div className="font-semibold">{form.data.title || 'Title'}</div>
                                        <div className="text-muted-foreground">{form.data.body || 'Your message'}</div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </Panel>
                )}
                <p className="text-muted-foreground text-xs">
                    Nobody on a break, with a closed account or with entries paused gets your notifications. Customers can turn them off any time from
                    their phone or their account.
                </p>
            </Page>
        </AppLayout>
    );
}
