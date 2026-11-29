import { StatusBadge } from '@/components/status-badge';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Operator } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowUpRight, ChevronRight, Globe } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Your sites', href: '/dashboard' }];

type SiteCard = Pick<Operator, 'id' | 'name' | 'slug' | 'status'> & { role: string; url: string; colour: string };

export default function Dashboard({ operators = [] }: { operators?: SiteCard[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Your sites" />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">Your sites</h1>
                    <p className="text-muted-foreground mt-1 text-sm">Pick a site to run its competitions, orders and winners.</p>
                </div>
                {operators.length === 0 ? (
                    <div className="panel grid place-items-center gap-3 p-12 text-center">
                        <span className="bg-primary/10 text-primary grid size-12 place-items-center rounded-2xl">
                            <Globe className="size-5" />
                        </span>
                        <p className="font-semibold">No competition site yet</p>
                        <p className="text-muted-foreground max-w-sm text-sm">We’ll let you know as soon as yours is ready.</p>
                    </div>
                ) : (
                    <div className="stagger grid gap-4 md:grid-cols-2">
                        {operators.map((o) => (
                            <div key={o.id} className="panel panel-hover group relative overflow-hidden">
                                <div
                                    className="pointer-events-none absolute -top-16 -right-16 size-48 rounded-full opacity-25 blur-3xl transition-opacity duration-500 group-hover:opacity-50"
                                    style={{ background: o.colour }}
                                />
                                <Link href={`/sites/${o.slug}`} className="relative flex items-center gap-4 p-5">
                                    <span
                                        className="grid size-12 flex-none place-items-center rounded-xl text-lg font-bold text-white shadow-lg"
                                        style={{ background: o.colour }}
                                    >
                                        {o.name.charAt(0)}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2">
                                            <span className="truncate font-semibold">{o.name}</span>
                                            <StatusBadge status={o.status} />
                                        </div>
                                        <div className="text-muted-foreground mt-0.5 text-xs capitalize">{o.role}</div>
                                    </div>
                                    <ChevronRight className="text-muted-foreground size-4 transition-transform group-hover:translate-x-1" />
                                </Link>
                                <div className="relative flex items-center justify-between border-t px-5 py-3 text-xs">
                                    <span className="text-muted-foreground truncate font-mono">{o.url.replace(/^https?:\/\//, '')}</span>
                                    <a
                                        href={o.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1"
                                    >
                                        View site <ArrowUpRight className="size-3.5" />
                                    </a>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
