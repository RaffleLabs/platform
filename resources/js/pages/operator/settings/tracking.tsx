import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { type FormEvent } from 'react';

interface Props {
    tracking: Record<string, string>;
    services: { key: string; name: string; example: string }[];
}

const where: Record<string, string> = {
    meta_pixel: 'Meta Events Manager → Data sources → your pixel. The number under its name.',
    ga4: 'Google Analytics → Admin → Data streams → your website. The “Measurement ID”.',
    gtm: 'Google Tag Manager → the ID next to your container name at the top.',
    tiktok: 'TikTok Ads Manager → Assets → Events → Web events → your pixel’s ID.',
};

export default function TrackingSettings({ tracking, services }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm<Record<string, string>>(Object.fromEntries(services.map((s) => [s.key, tracking[s.key] ?? ''])));
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`${base}/settings/tracking`, { preserveScroll: true });
    };
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Tracking', href: `${base}/settings/tracking` },
            ]}
        >
            <Head title="Tracking" />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Tracking</h1>
                    <p className="text-muted-foreground text-sm">Measure your ads and visitors. Paste just the ID for each service you use.</p>
                </div>
                <SettingsTabs />
                <Flash />
                <section className="panel grid gap-5 p-5">
                    {services.map((s) => (
                        <div key={s.key} className="grid content-start gap-1.5">
                            <Label htmlFor={s.key}>{s.name}</Label>
                            <Input
                                id={s.key}
                                value={form.data[s.key]}
                                placeholder={s.example}
                                onChange={(e) => form.setData(s.key, e.target.value)}
                            />
                            <p className="text-subtle text-xs">{where[s.key]}</p>
                            <InputError message={form.errors[s.key]} />
                        </div>
                    ))}
                </section>
                <div className="bg-muted flex gap-3 rounded-lg p-4 text-sm">
                    <ShieldCheck className="text-primary mt-0.5 size-5 flex-none" />
                    <div className="grid gap-1">
                        <p className="font-medium">Cookie consent is handled for you</p>
                        <p className="text-muted-foreground">
                            When any of these are set, your site asks visitors to accept or reject cookies, and only loads them after they accept, as
                            UK law requires. Page views, competitions viewed, tickets added to the basket and purchases (with their value) are sent
                            automatically. Mention the services you use in your privacy policy.
                        </p>
                    </div>
                </div>
                <Button className="self-start" disabled={form.processing}>
                    Save
                </Button>
            </form>
        </AppLayout>
    );
}
