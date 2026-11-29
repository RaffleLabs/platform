import { SettingsTabs } from '@/components/dash/settings-tabs';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Domain {
    id: number;
    host: string;
    is_primary: boolean;
    verified: boolean;
    check_error: string | null;
    last_checked_at: string | null;
    records: { type: string; name: string; value: string }[];
}

export default function Domains({ freeHost, domains }: { freeHost: string; domains: Domain[] }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const form = useForm({ host: '' });
    const add = (e: FormEvent) => {
        e.preventDefault();
        form.post(`${base}/settings/domains`, { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Domains', href: `${base}/settings/domains` },
            ]}
        >
            <Head title="Domains" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Domains</h1>
                    <p className="text-muted-foreground text-sm">
                        Your site is always at <span className="font-medium">{freeHost}</span>. Add your own domain to use that instead. Secure
                        (https) certificates are set up for you.
                    </p>
                </div>
                <SettingsTabs />
                <Flash />
                {domains.map((d) => (
                    <section key={d.id} className="panel grid gap-3 p-5">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-semibold">{d.host}</span>
                            {d.verified ? <Badge>Connected</Badge> : <Badge variant="secondary">Waiting for DNS</Badge>}
                            {d.is_primary && <Badge variant="outline">Main address</Badge>}
                            <span className="ml-auto flex gap-1">
                                {!d.verified && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`${base}/settings/domains/${d.id}/verify`, {}, { preserveScroll: true })}
                                    >
                                        Check again
                                    </Button>
                                )}
                                {d.verified && !d.is_primary && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.post(`${base}/settings/domains/${d.id}/primary`, {}, { preserveScroll: true })}
                                    >
                                        Make main address
                                    </Button>
                                )}
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => {
                                        if (confirm(`Remove ${d.host}?`)) router.delete(`${base}/settings/domains/${d.id}`, { preserveScroll: true });
                                    }}
                                >
                                    Remove
                                </Button>
                            </span>
                        </div>
                        {!d.verified && (
                            <>
                                {d.check_error && <p className="text-sm text-amber-700 dark:text-amber-400">{d.check_error}</p>}
                                <p className="text-muted-foreground text-sm">Add this at your domain provider (GoDaddy, 123 Reg, Cloudflare…):</p>
                                <table className="tbl w-full">
                                    <thead>
                                        <tr>
                                            <th className="py-1 font-medium">Type</th>
                                            <th className="py-1 font-medium">Name</th>
                                            <th className="py-1 font-medium">Value</th>
                                        </tr>
                                    </thead>
                                    <tbody className="font-mono">
                                        {d.records.map((r, i) => (
                                            <tr key={i} className="border-t">
                                                <td className="py-2">{r.type}</td>
                                                <td className="py-2">{r.name}</td>
                                                <td className="py-2 break-all">{r.value}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                {d.last_checked_at && (
                                    <p className="text-muted-foreground text-xs">Last checked {formatDateTime(d.last_checked_at)}</p>
                                )}
                            </>
                        )}
                    </section>
                ))}
                <form onSubmit={add} className="grid gap-2">
                    <div className="flex gap-2">
                        <Input
                            aria-label="Domain"
                            placeholder="www.yourprizes.co.uk"
                            value={form.data.host}
                            onChange={(e) => form.setData('host', e.target.value)}
                        />
                        <Button disabled={form.processing}>Add domain</Button>
                    </div>
                    <InputError message={form.errors.host} />
                </form>
            </div>
        </AppLayout>
    );
}
