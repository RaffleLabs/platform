import { Page, PageHeader } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight, ExternalLink, FileText } from 'lucide-react';

interface PageRow {
    slug: string;
    title: string;
    about: string;
    custom: boolean;
    updated_at: string | null;
    url: string;
}

export default function PagesIndex({ pages }: { pages: PageRow[] }) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Pages', href: `${base}/pages` },
            ]}
        >
            <Head title="Pages" />
            <Page>
                <PageHeader
                    title="Pages"
                    sub="The information pages linked from your footer. Each uses our standard wording, filled in with your details, until you write your own."
                />
                <Flash />
                <div className="panel divide-border divide-y">
                    {pages.map((p) => (
                        <div key={p.slug} className="group flex items-center gap-3 px-[18px] py-3.5">
                            <span className="bg-primary/10 text-primary grid size-9 flex-none place-items-center rounded-lg">
                                <FileText className="size-4" />
                            </span>
                            <Link href={`${base}/pages/${p.slug}`} className="min-w-0 flex-1">
                                <span className="flex items-center gap-2">
                                    <span className="text-sm font-semibold group-hover:underline">{p.title}</span>
                                    <span className={p.custom ? 'pill text-accent-ink' : 'pill pill-grey'}>
                                        {p.custom ? 'Your wording' : 'Standard'}
                                    </span>
                                </span>
                                <span className="text-subtle block truncate text-xs">{p.about}</span>
                            </Link>
                            <a
                                href={p.url}
                                target="_blank"
                                rel="noreferrer"
                                className="text-subtle hover:text-foreground hidden p-2 sm:block"
                                aria-label={`View ${p.title}`}
                            >
                                <ExternalLink className="size-4" />
                            </a>
                            <Link href={`${base}/pages/${p.slug}`} aria-label={`Edit ${p.title}`}>
                                <ChevronRight className="text-subtle size-4 transition-transform group-hover:translate-x-0.5" />
                            </Link>
                        </div>
                    ))}
                </div>
                <p className="text-subtle text-xs">
                    Prize competitions have legal requirements. Have your own terms and privacy policy checked by a solicitor.
                </p>
            </Page>
        </AppLayout>
    );
}
