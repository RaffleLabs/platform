import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    kinds: { key: string; name: string; description: string }[];
    settings: Record<string, boolean>;
    trustpilot: { bcc: string; when: string };
    trustpilotWhen: Record<string, string>;
}

export default function EmailSettings({ kinds, settings, trustpilot, trustpilotWhen }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm<Record<string, boolean | string>>({ ...settings, trustpilot_bcc: trustpilot.bcc, trustpilot_when: trustpilot.when });
    const errors = form.errors as Record<string, string>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/settings/emails`, { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Emails', href: `${base}/settings/emails` },
            ]}
        >
            <Head title="Emails" />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Emails</h1>
                    <p className="text-muted-foreground text-sm">
                        Emails we send your customers for you, from your site’s name. Order confirmations, wins and refunds are always sent.
                    </p>
                </div>
                <SettingsTabs />
                <Flash />
                <section className="panel grid gap-1 p-2">
                    {kinds.map((k) => (
                        <label key={k.key} className="hover:bg-foreground/[.03] flex cursor-pointer items-start gap-3 rounded-lg p-3">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={Boolean(form.data[k.key])}
                                onChange={(e) => form.setData(k.key, e.target.checked)}
                            />
                            <span>
                                <span className="block font-medium">{k.name}</span>
                                <span className="text-muted-foreground block text-sm">{k.description}</span>
                            </span>
                        </label>
                    ))}
                </section>
                <section className="panel grid gap-3 p-5">
                    <div>
                        <h2 className="font-semibold">Trustpilot reviews</h2>
                        <p className="text-muted-foreground text-sm">
                            Trustpilot invites customers to review you when it gets a copy of their email. In Trustpilot, go to Get reviews →
                            Invitation methods → Automatic Feedback Service and copy your unique address here.
                        </p>
                    </div>
                    <div className="grid gap-3 md:grid-cols-[2fr_1fr]">
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Your Trustpilot invitation address</span>
                            <input
                                className="field"
                                type="email"
                                placeholder="yoursite+abc123@invite.trustpilot.com"
                                value={String(form.data.trustpilot_bcc ?? '')}
                                onChange={(e) => form.setData('trustpilot_bcc', e.target.value)}
                            />
                            {errors.trustpilot_bcc && <span className="text-xs text-[#f87171]">{errors.trustpilot_bcc}</span>}
                        </label>
                        <label className="grid gap-1.5 text-sm">
                            <span className="font-medium">Invite</span>
                            <select
                                className="field"
                                value={String(form.data.trustpilot_when)}
                                onChange={(e) => form.setData('trustpilot_when', e.target.value)}
                            >
                                {Object.entries(trustpilotWhen).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                </section>
                <p className="text-muted-foreground text-xs">
                    Marketing emails (closing soon, basket reminders) only go to customers who opted in, never to anyone on a break or with a closed
                    account, and each has a one-click unsubscribe link.
                </p>
                <Button className="self-start" disabled={form.processing}>
                    Save
                </Button>
            </form>
        </AppLayout>
    );
}
