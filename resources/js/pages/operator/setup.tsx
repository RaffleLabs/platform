import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronRight } from 'lucide-react';

interface Step {
    key: string;
    title: string;
    body: string;
    done: boolean;
    required: boolean;
    href: string;
}

export default function Setup({ steps, status, siteUrl }: { steps: Step[]; status: string; siteUrl: string }) {
    const { site, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const base = `/sites/${site!.slug}`;
    const ready = steps.filter((s) => s.required).every((s) => s.done);
    const done = steps.filter((s) => s.done).length;
    return (
        <AppLayout
            breadcrumbs={[
                { title: site!.name, href: base },
                { title: 'Set up', href: `${base}/setup` },
            ]}
        >
            <Head title="Set up your site" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 pt-7 pb-16 md:px-7">
                <div>
                    <h1 className="font-display text-[26px] leading-8 font-bold">{status === 'live' ? 'Your site is live' : 'Set up your site'}</h1>
                    <p className="text-muted-foreground text-sm">
                        {done} of {steps.length} done.{' '}
                        <a href={siteUrl} target="_blank" rel="noreferrer" className="text-primary underline-offset-4 hover:underline">
                            Preview your site
                        </a>
                    </p>
                </div>
                <Flash />
                <ol className="panel">
                    {steps.map((s, i) => (
                        <li key={s.key} className="border-t first:border-t-0">
                            <Link href={s.href} className="hover:bg-muted/40 flex items-center gap-4 p-4">
                                <span
                                    className={cn(
                                        'flex size-8 shrink-0 items-center justify-center rounded-full border text-sm font-semibold',
                                        s.done && 'border-emerald-500 bg-emerald-500 text-white',
                                    )}
                                >
                                    {s.done ? <Check className="size-4" /> : i + 1}
                                </span>
                                <span className="flex-1">
                                    <span className="font-medium">
                                        {s.title}
                                        {!s.required && <span className="text-muted-foreground font-normal"> (optional)</span>}
                                    </span>
                                    <span className="text-muted-foreground block text-sm">{s.body}</span>
                                </span>
                                <ChevronRight className="text-muted-foreground size-4" />
                            </Link>
                        </li>
                    ))}
                </ol>
                {status !== 'live' && site!.canPublish && (
                    <div className="grid gap-2">
                        <Button
                            size="lg"
                            className="justify-self-start"
                            disabled={!ready}
                            onClick={() => {
                                if (confirm('Open your site to the public?')) router.post(`${base}/setup/go-live`);
                            }}
                        >
                            Go live
                        </Button>
                        {!ready && <p className="text-muted-foreground text-sm">Finish the required steps to go live.</p>}
                        <InputError message={errors?.go_live} />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
