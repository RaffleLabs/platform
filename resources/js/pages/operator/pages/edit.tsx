import { Page } from '@/components/dash/page';
import { Flash } from '@/components/flash';
import InputError from '@/components/input-error';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Bold, ExternalLink, Heading2, Link2, List, Loader2, RotateCcw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    page: { slug: string; title: string; about: string; body: string | null; standard: string; url: string };
}

const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

export default function PageEdit({ page }: Props) {
    const site = usePage<SharedData>().props.site!;
    const base = `/sites/${site.slug}`;
    const [mode, setMode] = useState<'standard' | 'own'>(page.body ? 'own' : 'standard');
    const form = useForm({ body: page.body ?? '' });
    const [tab, setTab] = useState<'write' | 'preview'>('write');
    const [html, setHtml] = useState('');
    const area = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (tab !== 'preview') return;
        const body = mode === 'own' ? form.data.body : page.standard;
        fetch(`${base}/pages/preview`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
            body: JSON.stringify({ body }),
        })
            .then((r) => r.json())
            .then((d) => setHtml(d.html ?? ''))
            .catch(() => setHtml('<p>Couldn’t load the preview.</p>'));
    }, [tab, mode, form.data.body, page.standard, base]);

    // Wraps the selection (or inserts at the cursor) with simple Markdown.
    const wrap = (before: string, after = '', line = false) => {
        const el = area.current;
        if (!el) return;
        const { selectionStart: a, selectionEnd: b, value } = el;
        const start = line ? value.lastIndexOf('\n', a - 1) + 1 : a;
        const picked = value.slice(start, b) || (after === '](https://)' ? 'link text' : '');
        const next = value.slice(0, start) + before + picked + after + value.slice(b);
        form.setData('body', next);
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(start + before.length, start + before.length + picked.length);
        });
    };

    const save = () => {
        form.transform((d) => ({ body: mode === 'own' ? d.body : '' }));
        form.put(`${base}/pages/${page.slug}`, { preserveScroll: true, onSuccess: () => router.reload({ only: ['page'] }) });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: site.name, href: base },
                { title: 'Pages', href: `${base}/pages` },
                { title: page.title, href: `${base}/pages/${page.slug}` },
            ]}
        >
            <Head title={page.title} />
            <Page>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="font-display text-[26px] leading-8 font-bold">{page.title}</h1>
                        <p className="text-muted-foreground text-sm">{page.about}</p>
                    </div>
                    <div className="flex gap-2">
                        <a href={page.url} target="_blank" rel="noreferrer" className="btn btn-sm">
                            <ExternalLink className="size-3.5" /> View page
                        </a>
                        <button type="button" className="btn btn-sm btn-primary" disabled={form.processing} onClick={save}>
                            {form.processing && <Loader2 className="size-3.5 animate-spin" />} Save
                        </button>
                    </div>
                </div>
                <Flash />

                <div className="grid gap-2 sm:grid-cols-2">
                    {(
                        [
                            ['standard', 'Standard wording', 'Written by RaffleLabs and filled in with your details. Kept up to date for you.'],
                            ['own', 'My own wording', 'Write the page yourself. Start from the standard wording if you like.'],
                        ] as const
                    ).map(([v, l, d]) => (
                        <button
                            key={v}
                            type="button"
                            onClick={() => {
                                setMode(v);
                                if (v === 'own' && !form.data.body.trim()) form.setData('body', page.standard);
                            }}
                            className={cn(
                                'rounded-xl border p-3.5 text-left transition-colors',
                                mode === v ? 'border-primary/60 bg-primary/5' : 'border-border hover:border-foreground/20',
                            )}
                        >
                            <span className="block text-sm font-semibold">{l}</span>
                            <span className="text-subtle block text-xs">{d}</span>
                        </button>
                    ))}
                </div>

                <section className="panel overflow-hidden">
                    <div className="border-border flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2">
                        <div className="seg">
                            <button type="button" className={cn(tab === 'write' && 'on')} onClick={() => setTab('write')}>
                                {mode === 'own' ? 'Write' : 'Standard wording'}
                            </button>
                            <button type="button" className={cn(tab === 'preview' && 'on')} onClick={() => setTab('preview')}>
                                Preview
                            </button>
                        </div>
                        {mode === 'own' && tab === 'write' && (
                            <div className="flex items-center gap-1">
                                <button
                                    type="button"
                                    className="btn btn-sm btn-ghost"
                                    title="Heading"
                                    aria-label="Heading"
                                    onClick={() => wrap('## ', '', true)}
                                >
                                    <Heading2 className="size-4" />
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-ghost"
                                    title="Bold"
                                    aria-label="Bold"
                                    onClick={() => wrap('**', '**')}
                                >
                                    <Bold className="size-4" />
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-ghost"
                                    title="List"
                                    aria-label="List"
                                    onClick={() => wrap('- ', '', true)}
                                >
                                    <List className="size-4" />
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-ghost"
                                    title="Link"
                                    aria-label="Link"
                                    onClick={() => wrap('[', '](https://)')}
                                >
                                    <Link2 className="size-4" />
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-ghost"
                                    title="Start again from the standard wording"
                                    onClick={() => form.setData('body', page.standard)}
                                >
                                    <RotateCcw className="size-4" /> Reset
                                </button>
                            </div>
                        )}
                    </div>
                    {tab === 'write' ? (
                        mode === 'own' ? (
                            <textarea
                                ref={area}
                                aria-label={`${page.title} wording`}
                                className="bg-sunken block min-h-[480px] w-full resize-y p-4 font-mono text-[13px] leading-6 outline-none"
                                value={form.data.body}
                                onChange={(e) => form.setData('body', e.target.value)}
                            />
                        ) : (
                            <pre className="text-muted-foreground max-h-[480px] overflow-auto p-4 font-mono text-[12.5px] leading-6 whitespace-pre-wrap">
                                {page.standard}
                            </pre>
                        )
                    ) : (
                        <div className="prose-preview max-h-[560px] overflow-auto p-5" dangerouslySetInnerHTML={{ __html: html }} />
                    )}
                </section>
                <InputError message={form.errors.body} />
                {mode === 'own' && (
                    <p className="text-subtle text-xs">
                        Formatting: <code>## Heading</code> · <code>**bold**</code> · <code>- list item</code> · <code>[link text](https://…)</code>.
                        Leave a blank line between paragraphs.{' '}
                        {page.slug === 'postal-entry' && 'Your postal address is always added at the end, so the free entry route can’t go missing.'}
                        {page.slug === 'privacy' && 'Any tracking you’ve set up in Settings → Tracking is always listed at the end.'}
                    </p>
                )}
            </Page>
        </AppLayout>
    );
}
