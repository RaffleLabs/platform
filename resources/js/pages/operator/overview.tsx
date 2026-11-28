import { CompetitionStatusBadge } from '@/components/competition-status';
import { Flash } from '@/components/flash';
import { SoldProgress } from '@/components/progress-bar';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { formatPence } from '@/lib/money';
import { type CompetitionRow, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';

interface Props {
    counts: { live: number; drafts: number; awaiting_draw: number; unclaimed: number };
    closingSoon: CompetitionRow[];
    siteUrl: string;
    sales: { today_pence: number; week_pence: number; orders_week: number; customers: number };
    testMode: boolean;
}

export default function Overview({ counts, closingSoon, siteUrl, sales, testMode }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const tiles = [
        { label: 'On sale', value: counts.live, href: `${base}/competitions?status=live` },
        { label: 'Drafts', value: counts.drafts, href: `${base}/competitions?status=draft` },
        { label: 'Awaiting draw', value: counts.awaiting_draw, href: `${base}/competitions?status=closed` },
        { label: 'Prizes to sort', value: counts.unclaimed, href: `${base}/winners?claim_status=unclaimed` },
    ];
    return (
        <AppLayout breadcrumbs={[{ title: site.name, href: base }]}>
            <Head title={site.name} />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">{site.name}</h1>
                        <a
                            href={siteUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="text-muted-foreground text-sm underline-offset-4 hover:underline"
                        >
                            {siteUrl.replace('https://', '')}
                        </a>
                    </div>
                    <Button asChild>
                        <Link href={`${base}/competitions/create`}>
                            <Plus /> New competition
                        </Link>
                    </Button>
                </div>
                <Flash />
                {testMode && site.canPublish && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm">
                        <span>Your site is using the test checkout, so no money is taken.</span>
                        <Link href={`${base}/settings/payments`} className="font-medium underline-offset-4 hover:underline">
                            Set up payments
                        </Link>
                    </div>
                )}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    {[
                        ['Sales today', formatPence(sales.today_pence)],
                        ['Sales, last 7 days', formatPence(sales.week_pence)],
                        ['Orders, last 7 days', String(sales.orders_week)],
                        ['Customers', String(sales.customers)],
                    ].map(([label, value]) => (
                        <div key={label} className="bg-card rounded-xl border p-4">
                            <div className="text-muted-foreground text-sm">{label}</div>
                            <div className="mt-1 text-3xl font-semibold tabular-nums">{value}</div>
                        </div>
                    ))}
                </div>
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    {tiles.map((t) => (
                        <Link key={t.label} href={t.href} className="bg-card hover:border-foreground/20 rounded-xl border p-4 transition-colors">
                            <div className="text-muted-foreground text-sm">{t.label}</div>
                            <div className="mt-1 text-3xl font-semibold tabular-nums">{t.value}</div>
                        </Link>
                    ))}
                </div>
                <section className="bg-card rounded-xl border">
                    <h2 className="border-b p-4 font-semibold">Closing soonest</h2>
                    {closingSoon.length === 0 ? (
                        <p className="text-muted-foreground p-4 text-sm">Nothing on sale right now.</p>
                    ) : (
                        <ul>
                            {closingSoon.map((c) => (
                                <li key={c.id} className="grid grid-cols-[1fr_10rem_auto] items-center gap-4 border-t p-4 first:border-t-0">
                                    <div className="min-w-0">
                                        <Link href={`${base}/competitions/${c.id}`} className="block truncate font-medium hover:underline">
                                            {c.title}
                                        </Link>
                                        <div className="text-muted-foreground text-xs">Closes {formatDateTime(c.closes_at)}</div>
                                    </div>
                                    <SoldProgress sold={c.sold} max={c.max_tickets} compact />
                                    <CompetitionStatusBadge status={c.status} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
