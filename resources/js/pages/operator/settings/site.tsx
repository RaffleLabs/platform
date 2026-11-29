import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';

type Details = {
    name: string;
    legal_name: string;
    company_number: string;
    postal_address: string;
    contact_email: string;
    support_phone: string;
    tagline: string;
    announcement: string;
    socials: Record<string, string>;
    terms: string;
    privacy: string;
};

function Field({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string; children: ReactNode }) {
    return (
        <div className="grid content-start gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

const area = 'border-input bg-background rounded-md border px-3 py-2 text-sm';

export default function SiteSettings({ details }: { details: Details }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm<Details>(details);
    const err = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/settings/site`, { preserveScroll: true });
    };
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Site details', href: `${base}/settings/site` },
            ]}
        >
            <Head title="Site details" />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div className="flex items-center justify-between">
                    <h1 className="font-display text-[26px] leading-8 font-bold">Site details</h1>
                    <Button disabled={form.processing || !form.isDirty}>Save</Button>
                </div>
                <SettingsTabs />
                <Flash />
                <section className="panel grid gap-4 p-5 sm:grid-cols-2">
                    <h2 className="font-semibold sm:col-span-2">Your business</h2>
                    <Field id="name" label="Site name" error={err.name}>
                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field id="legal_name" label="Registered company name" error={err.legal_name}>
                        <Input
                            id="legal_name"
                            value={form.data.legal_name}
                            onChange={(e) => form.setData('legal_name', e.target.value)}
                            placeholder="Northstar Prizes Ltd"
                        />
                    </Field>
                    <Field id="company_number" label="Company number" error={err.company_number}>
                        <Input
                            id="company_number"
                            value={form.data.company_number}
                            onChange={(e) => form.setData('company_number', e.target.value)}
                        />
                    </Field>
                    <Field
                        id="contact_email"
                        label="Contact email"
                        hint="Shown to customers; replies to your emails go here."
                        error={err.contact_email}
                    >
                        <Input
                            id="contact_email"
                            type="email"
                            value={form.data.contact_email}
                            onChange={(e) => form.setData('contact_email', e.target.value)}
                        />
                    </Field>
                    <Field id="support_phone" label="Phone (optional)" error={err.support_phone}>
                        <Input id="support_phone" value={form.data.support_phone} onChange={(e) => form.setData('support_phone', e.target.value)} />
                    </Field>
                    <div className="sm:col-span-2">
                        <Field
                            id="postal_address"
                            label="Postal address"
                            hint="Where free postal entries are sent. Shown on your free entry page and in your terms."
                            error={err.postal_address}
                        >
                            <textarea
                                id="postal_address"
                                rows={4}
                                className={area}
                                value={form.data.postal_address}
                                onChange={(e) => form.setData('postal_address', e.target.value)}
                            />
                        </Field>
                    </div>
                </section>
                <section className="panel grid gap-4 p-5">
                    <h2 className="font-semibold">Words on your site</h2>
                    <Field id="tagline" label="Tagline" hint="Under your name in the footer and in search results." error={err.tagline}>
                        <Input id="tagline" value={form.data.tagline} onChange={(e) => form.setData('tagline', e.target.value)} />
                    </Field>
                    <Field
                        id="announcement"
                        label="Announcement bar"
                        hint="The strip across the top of every page. Leave blank to hide it."
                        error={err.announcement}
                    >
                        <Input id="announcement" value={form.data.announcement} onChange={(e) => form.setData('announcement', e.target.value)} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-3">
                        {(['facebook', 'instagram', 'tiktok'] as const).map((n) => (
                            <Field
                                key={n}
                                id={`social-${n}`}
                                label={n === 'tiktok' ? 'TikTok' : n.charAt(0).toUpperCase() + n.slice(1)}
                                error={err[`socials.${n}`]}
                            >
                                <Input
                                    id={`social-${n}`}
                                    placeholder="https://"
                                    value={form.data.socials[n] ?? ''}
                                    onChange={(e) => form.setData('socials', { ...form.data.socials, [n]: e.target.value })}
                                />
                            </Field>
                        ))}
                    </div>
                </section>
                <section className="panel grid gap-4 p-5">
                    <h2 className="font-semibold">Legal pages</h2>
                    <p className="text-muted-foreground text-sm">
                        Leave these blank to use RaffleLabs’ standard wording, filled in with your details. Have your own checked by a solicitor.
                    </p>
                    <Field id="terms" label="Terms and conditions" error={err.terms}>
                        <textarea
                            id="terms"
                            rows={8}
                            className={area}
                            value={form.data.terms}
                            onChange={(e) => form.setData('terms', e.target.value)}
                        />
                    </Field>
                    <Field id="privacy" label="Privacy policy" error={err.privacy}>
                        <textarea
                            id="privacy"
                            rows={8}
                            className={area}
                            value={form.data.privacy}
                            onChange={(e) => form.setData('privacy', e.target.value)}
                        />
                    </Field>
                </section>
            </form>
        </AppLayout>
    );
}
