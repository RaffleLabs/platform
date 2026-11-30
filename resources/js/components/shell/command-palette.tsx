import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ArrowRight, Globe, Plus, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { sectionsFor } from './nav';

type Item = { label: string; hint: string; url: string; icon: typeof Search; external?: boolean };

/** ⌘K: jump to any page, site or common action. */
export function CommandPalette({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const props = usePage<SharedData>().props;
    const [query, setQuery] = useState('');
    const [index, setIndex] = useState(0);
    const list = useRef<HTMLDivElement>(null);

    const items = useMemo<Item[]>(() => {
        const pages = sectionsFor(props).flatMap((s) =>
            s.links.map((l) => ({ label: l.title, hint: s.label ?? props.site?.name ?? 'Go to', url: l.url, icon: l.icon })),
        );
        const actions: Item[] = props.site?.canPublish
            ? [{ label: 'New competition', hint: 'Create', url: `/sites/${props.site.slug}/competitions/create`, icon: Plus }]
            : [];
        const sites: Item[] = props.sites
            .filter((s) => s.id !== props.site?.id)
            .map((s) => ({ label: s.name, hint: 'Switch site', url: `/sites/${s.slug}`, icon: Globe }));

        return [...actions, ...pages, ...sites];
    }, [props]);

    const results = useMemo(() => {
        const q = query.trim().toLowerCase();

        return q ? items.filter((i) => `${i.label} ${i.hint}`.toLowerCase().includes(q)) : items;
    }, [items, query]);

    useEffect(() => {
        if (open) {
            setQuery('');
            setIndex(0);
        }
    }, [open]);
    useEffect(() => setIndex(0), [query]);
    useEffect(() => {
        list.current?.querySelector<HTMLElement>(`[data-i="${index}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [index]);

    const go = (item: Item | undefined) => {
        if (!item) {
            return;
        }
        onOpenChange(false);
        router.visit(item.url);
    };

    return (
        <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 fixed inset-0 z-50 bg-black/60 backdrop-blur-sm" />
                <DialogPrimitive.Content
                    className="data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-[0.97] data-[state=open]:slide-in-from-top-2 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 border-foreground/10 bg-popover fixed top-[14vh] left-1/2 z-50 w-[min(560px,calc(100vw-32px))] -translate-x-1/2 overflow-hidden rounded-2xl border shadow-[0_30px_80px_rgba(0,0,0,.6)] duration-200"
                    aria-describedby={undefined}
                >
                    <DialogPrimitive.Title className="sr-only">Search</DialogPrimitive.Title>
                    <div className="border-border flex items-center gap-3 border-b px-4">
                        <Search className="text-subtle size-4" />
                        <input
                            autoFocus
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'ArrowDown') {
                                    e.preventDefault();
                                    setIndex((i) => Math.min(i + 1, results.length - 1));
                                } else if (e.key === 'ArrowUp') {
                                    e.preventDefault();
                                    setIndex((i) => Math.max(i - 1, 0));
                                } else if (e.key === 'Enter') {
                                    e.preventDefault();
                                    go(results[index]);
                                }
                            }}
                            placeholder="Search pages, sites and actions…"
                            className="placeholder:text-subtle h-12 flex-1 bg-transparent text-[14px] outline-none"
                            aria-label="Search"
                        />
                        <kbd className="kbd">esc</kbd>
                    </div>
                    <div ref={list} className="max-h-[360px] overflow-y-auto p-1.5" role="listbox">
                        {results.length === 0 && <p className="text-muted-foreground px-3 py-8 text-center text-sm">Nothing matches “{query}”.</p>}
                        {results.map((item, i) => {
                            const Icon = item.icon;

                            return (
                                <button
                                    key={item.url + item.label}
                                    type="button"
                                    data-i={i}
                                    role="option"
                                    aria-selected={i === index}
                                    onMouseMove={() => setIndex(i)}
                                    onClick={() => go(item)}
                                    className={cn(
                                        'flex w-full items-center gap-3 rounded-[10px] px-3 py-2.5 text-left text-[13px] transition-colors',
                                        i === index ? 'bg-foreground/[.06]' : 'hover:bg-foreground/[.03]',
                                    )}
                                >
                                    <Icon className={cn('size-4 flex-none', i === index ? 'text-primary' : 'text-subtle')} />
                                    <span className="flex-1 font-medium">{item.label}</span>
                                    <span className="text-subtle text-xs">{item.hint}</span>
                                    {i === index && <ArrowRight className="text-subtle size-3.5" />}
                                </button>
                            );
                        })}
                    </div>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
